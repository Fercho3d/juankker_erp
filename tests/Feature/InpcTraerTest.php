<?php

namespace Tests\Feature;

use App\Support\Contable\Inpc;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** `inpc:traer`: el INPC del mes sale de la nota del INEGI en el DOF. */
class InpcTraerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('inpc')->delete();
        config(['inpc' => ['2026-09' => 146.075, '2026-10' => 147.026]]);
        Inpc::olvidar();
    }

    private function dof(string $textoNota, string $titulo = 'Índice nacional de precios al consumidor.'): void
    {
        Http::fake([
            'sidof.segob.gob.mx/dof/sidof/notas/10-12-2026' => Http::response(['NotasMatutinas' => [
                ['codNota' => 111, 'titulo' => 'Encadenamiento de productos del índice nacional de precios al consumidor, correspondiente al mes de noviembre de 2026.'],
                ['codNota' => 222, 'titulo' => $titulo],
            ], 'NotasVespertinas' => []]),
            'sidof.segob.gob.mx/dof/sidof/notas/nota/222' => Http::response(['Nota' => ['cadenaContenido' => "<p>Con base en la segunda quincena de julio de 2018=100 el &Iacute;ndice Nacional de Precios al Consumidor $textoNota</p>"]]),
            'sidof.segob.gob.mx/dof/sidof/notas/*' => Http::response(['NotasMatutinas' => [], 'NotasVespertinas' => []]),
        ]);
    }

    public function test_guarda_el_inpc_del_mes_que_sigue(): void
    {
        $this->dof('del mes de noviembre de 2026 es 147.950. Esta cifra representa una variación de 0.63 por ciento respecto del índice correspondiente al mes de octubre de 2026, que fue de 147.026.');

        // Antes del día 10 no está; ese día sí
        $this->assertSame([], Inpc::traer(Carbon::parse('2026-12-08')));
        $this->assertSame(['2026-11' => 147.95], Inpc::traer(Carbon::parse('2026-12-10')));
        $this->assertSame(147.95, Inpc::todos()['2026-11']);
        $this->assertSame('2026-11', Inpc::ultimo());
        $this->assertDatabaseHas('inpc', ['periodo' => '2026-11', 'nota_dof' => 222, 'publicado_el' => '2026-12-10']);

        // Los días ya revisados sin nota no se vuelven a consultar; con todo al día no consulta nada
        // Del 1 al 8 (sin fin de semana) = 6; luego el 8 otra vez (era "hoy"), el 9, el 10 y su nota
        Http::assertSentCount(10);
        $this->artisan('inpc:traer')->assertSuccessful();
        Http::assertSentCount(10);
    }

    public function test_no_guarda_si_el_mes_anterior_no_coincide_o_es_otra_nota(): void
    {
        $this->dof('del mes de noviembre de 2026 es 147.950. … respecto del índice correspondiente al mes de octubre de 2026, que fue de 146.999.');
        $this->expectExceptionMessage('fue 146.999');
        try {
            Inpc::traer(Carbon::parse('2026-12-10'));
        } finally {
            $this->assertDatabaseMissing('inpc', ['periodo' => '2026-11']);
        }
    }

    public function test_ignora_las_notas_quincenales_y_de_encadenamiento(): void
    {
        $this->dof('de la primera quincena de noviembre de 2026 es 147.5.', 'Índice nacional de precios al consumidor quincenal.');
        $this->assertSame([], Inpc::traer(Carbon::parse('2026-12-10')));
        $this->assertDatabaseMissing('inpc', ['periodo' => '2026-11']);
    }
}
