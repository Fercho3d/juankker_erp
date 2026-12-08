<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\Lista69B;
use App\Support\Contable\PapelTrabajo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Lista 69-B del SAT: se baja, se reemplaza y avisa de los proveedores en riesgo. */
class DespachoLista69BTest extends TestCase
{
    use DatabaseTransactions;

    /** CSV como el del SAT (Windows-1252, dos renglones de encabezado) con relleno para pasar la validación. */
    public static function csv(array $filas, int $relleno = 1000): string
    {
        $texto = "\"Información actualizada al 31 de octubre de 2026; los listados a que se hace mención, son de carácter público\",,,\r\n"
            ."Listado completo de contribuyentes (Artículo 69-B del CFF),,,,,,,,,,,,,,,,,,,\r\n"
            .'No,RFC,Nombre del Contribuyente,Situación del contribuyente,Número y fecha de oficio global de presunción SAT,Publicación página SAT presuntos,'
            .'x,x,x,Publicación página SAT desvirtuados,x,x,x,Publicación página SAT definitivos,x,x,x,Publicación página SAT sentencia favorable,x,x'."\r\n";
        $n = 0;
        foreach ($filas as [$rfc, $nombre, $situacion, $presunto, $definitivo]) {
            $texto .= ++$n.",$rfc,\"$nombre\",$situacion,oficio,$presunto,,,,,,,,$definitivo,,,,,,\r\n";
        }
        for ($i = 0; $i < $relleno; $i++) {
            $texto .= ++$n.','.sprintf('ZZZ%06dA01', $i).",\"RELLENO $i, S.A.\",Desvirtuado,oficio,01/01/2020,,,,02/02/2021,,,,,,,,,,\r\n";
        }

        return mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');
    }

    public function test_reemplaza_la_lista_y_rechaza_una_descarga_incompleta(): void
    {
        Http::fake([Lista69B::URL => Http::response(self::csv([['EFO010101AB1', 'FACTURERA, S.A. DE C.V.', 'Definitivo', '01/03/2025', '15/08/2025']]))]);
        $this->artisan('sat:lista-69b')->assertSuccessful();

        $efo = DB::table('sat_lista_69b')->where('rfc', 'EFO010101AB1')->first();
        $this->assertSame(['FACTURERA, S.A. DE C.V.', 'Definitivo', '2025-03-01', '2025-08-15'], [$efo->nombre, $efo->situacion, $efo->presunto_at, $efo->definitivo_at]);
        $this->assertSame(1001, DB::table('sat_lista_69b')->count());
        $this->assertSame(['31 de octubre de 2026', 1001], [Lista69B::estado()->actualizada_al, (int) Lista69B::estado()->registros]);

        // Una página de error o un archivo cortado no vacía la lista
        $this->expectException(RuntimeException::class);
        try {
            Lista69B::actualizar(self::csv([], 10));
        } finally {
            $this->assertSame(1001, DB::table('sat_lista_69b')->count());
        }
    }

    public function test_avisa_de_proveedores_presuntos_y_definitivos(): void
    {
        Storage::fake('local');
        Lista69B::actualizar(self::csv([
            ['EFO010101AB1', 'FACTURERA, S.A. DE C.V.', 'Definitivo', '01/03/2025', '15/08/2025'],
            ['PRE020202CD2', 'DUDOSA, S.A. DE C.V.', 'Presunto', '10/10/2026', ''],
        ]));
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => 'CACX7605101P8', 'razon_social' => 'Cliente']);
        $c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
        $c->update(['regimen_fiscal' => '612']);
        $xmls = [
            DespachoContableTest::cfdi(['emisor' => 'EFO010101AB1', 'nombreEmisor' => 'FACTURERA', 'fecha' => now()->year.'-11-10T10:00:00']),
            DespachoContableTest::cfdi(['emisor' => 'EFO010101AB1', 'nombreEmisor' => 'FACTURERA', 'fecha' => now()->year.'-11-12T10:00:00']),
            DespachoContableTest::cfdi(['emisor' => 'PRE020202CD2', 'nombreEmisor' => 'DUDOSA', 'subtotal' => 500, 'iva' => 80, 'fecha' => now()->year.'-11-20T10:00:00']),
            DespachoContableTest::cfdi(['fecha' => now()->year.'-11-21T10:00:00']),
        ];
        $this->post("/despacho/{$c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();

        $proveedores = Lista69B::proveedores($c, now()->year);
        $this->assertSame([['EFO010101AB1', 2, 2320.0], ['PRE020202CD2', 1, 580.0]], $proveedores->map(fn ($p) => [$p->rfc, (int) $p->cfdis, (float) $p->total])->all());

        $this->get("/despacho/{$c->id}?mes=".now()->year.'-11')->assertOk()
            ->assertSee('2 proveedores de '.now()->year.' están en la lista 69-B del SAT')->assertSee('69-B · Definitivo')->assertSee('69-B · Presunto')
            ->assertSee('Lista del SAT actualizada al 31 de octubre de 2026.');
        $this->get('/despacho')->assertSee('2 proveedores del año en la lista 69-B');

        // El papel de trabajo avisa lo que no tiene efectos fiscales
        $papel = new PapelTrabajo($c->fresh());
        $papel->hojas(now()->year, 11);
        $this->assertTrue(collect($papel->avisos)->contains(fn ($a) => str_contains($a, '$2,320 en facturas de proveedores definitivos')));
    }
}
