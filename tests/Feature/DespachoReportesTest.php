<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\Estados;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Estado de resultados, balance general, auxiliar de cuentas, libro diario y mayor del despacho. */
class DespachoReportesTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'],
            'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'),
            'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Cliente del despacho']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();

        // Arranca en octubre con capital 100,000 en el banco; vende 5,000 en octubre y 3,000 en noviembre; gasta 1,000 en noviembre
        $this->post("/despacho/{$this->c->id}/saldos-iniciales", ['mes' => '2026-10', 'texto' => "102-01,100000\n301-01,100000"]);
        $xmls = [
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 5000, 'iva' => 800, 'fecha' => '2026-10-10T10:00:00']),
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 3000, 'iva' => 480]),
            DespachoContableTest::cfdi(['subtotal' => 1000, 'iva' => 160]),
        ];
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))]);
    }

    public function test_estado_de_resultados_del_mes_y_acumulado(): void
    {
        $e = new Estados($this->c);
        $acumulado = $e->resultados(2026, 1, 11);
        $this->assertSame(8000.0, $acumulado['secciones']['4']['total']);
        $this->assertSame(1000.0, $acumulado['secciones']['6']['total']);
        $this->assertSame(7000.0, $acumulado['neta']);

        $mes = $e->resultados(2026, 11, 11);
        $this->assertSame([3000.0, 2000.0], [$mes['secciones']['4']['total'], $mes['neta']]);

        $this->get("/despacho/{$this->c->id}?ver=reportes&mes=2026-11")->assertOk()->assertSee('7,000.00');
        $this->get("/despacho/{$this->c->id}?ver=reportes&mes=2026-11&acumulado=0")->assertOk()->assertSee('2,000.00');
    }

    public function test_balance_general_cuadra_con_el_resultado_sin_cerrar(): void
    {
        $b = (new Estados($this->c))->balance(2026, 11);
        // Banco 100,000 + 5,800 + 3,480 − 1,160; IVA acreditable 160; IVA cobrado 1,280
        $this->assertSame(108280.0, $b['secciones']['1']['total']);
        $this->assertSame(1280.0, $b['secciones']['2']['total']);
        $this->assertSame([7000.0, 107000.0], [$b['resultado'], $b['capital']]);
        $this->assertTrue($b['cuadra']);

        // Tras el cierre, el resultado pasa a 305 y sigue cuadrando
        $this->post("/despacho/{$this->c->id}/cierre", ['ejercicio' => 2026]);
        $cierre = (new Estados($this->c))->balance(2026, 13);
        $this->assertSame(0.0, $cierre['resultado']);
        $this->assertSame(107000.0, $cierre['capital']);
        $this->assertTrue($cierre['cuadra']);

        $csv = $this->get("/despacho/{$this->c->id}/exportar/reporte?reporte=balance&mes=2026-11")->assertOk()->streamedContent();
        $this->assertStringContainsString('108280', $csv);
    }

    public function test_auxiliar_con_saldo_corrido_y_subcuentas(): void
    {
        $banco = $this->c->cuentas()->where('codigo', '102')->firstOrFail(); // mayor: incluye 102-01
        $a = (new Estados($this->c))->auxiliar($banco, 2026, 11, 11);
        $this->assertSame(105800.0, $a['inicial']);
        $this->assertSame([3480.0, 1160.0, 108120.0], [$a['cargos'], $a['abonos'], $a['final']]);
        $this->assertSame(108120.0, $a['movimientos']->last()->saldo);

        // Desde octubre, la apertura ya es saldo inicial y no se repite como movimiento
        $oct = (new Estados($this->c))->auxiliar($banco, 2026, 10, 11);
        $this->assertSame([100000.0, 3], [$oct['inicial'], $oct['movimientos']->count()]);

        $this->get("/despacho/{$this->c->id}?ver=reportes&reporte=auxiliar&cuenta={$banco->id}&desde=11&mes=2026-11")->assertOk()->assertSee('108,120.00');
        $this->get("/despacho/{$this->c->id}/exportar/reporte?reporte=auxiliar&cuenta={$banco->id}&desde=11&mes=2026-11")->assertOk();

        // Cuenta de otra empresa: no aparece
        $ajena = \App\Models\CuentaContable::where('contribuyente_id', '!=', $this->c->id)->value('id');
        if ($ajena) {
            $this->get("/despacho/{$this->c->id}/exportar/reporte?reporte=auxiliar&cuenta=$ajena&mes=2026-11")->assertNotFound();
        }
    }

    public function test_libro_diario_con_todas_las_polizas_del_rango(): void
    {
        $d = (new Estados($this->c))->diario(2026, 10, 11);
        $this->assertSame($this->c->polizas()->where('ejercicio', 2026)->whereBetween('periodo', [10, 11])->count(), $d['total']);
        $this->assertGreaterThanOrEqual(4, $d['total']); // apertura, venta de octubre, venta y gasto de noviembre
        $this->assertSame($d['cargos'], $d['abonos']);
        $this->assertSame('apertura', $d['polizas']->first()->origen);

        // Sólo noviembre: sin la apertura ni la venta de octubre
        $this->assertSame($d['total'] - 2, (new Estados($this->c))->diario(2026, 11, 11)['total']);

        $this->get("/despacho/{$this->c->id}?ver=reportes&reporte=diario&mes=2026-11&desde=10")->assertOk()
            ->assertSee(__('Libro diario'))->assertSee(number_format($d['cargos'], 2));
        $csv = $this->get("/despacho/{$this->c->id}/exportar/reporte?reporte=diario&mes=2026-11&desde=10")->assertOk()->streamedContent();
        $this->assertStringContainsString('102-01', $csv);
    }

    public function test_libro_mayor_mes_por_mes(): void
    {
        $bancos = (new Estados($this->c))->mayor(2026, 10, 11)->first(fn ($r) => $r['cuenta']->codigo === '102');
        $this->assertSame([10, 11], $bancos['meses']->pluck('periodo')->all());
        $this->assertSame([100000.0, 5800.0, 0.0, 105800.0], [$bancos['meses'][0]['inicial'], $bancos['meses'][0]['cargos'], $bancos['meses'][0]['abonos'], $bancos['meses'][0]['final']]);
        $this->assertSame([105800.0, 3480.0, 1160.0, 108120.0], [$bancos['meses'][1]['inicial'], $bancos['meses'][1]['cargos'], $bancos['meses'][1]['abonos'], $bancos['meses'][1]['final']]);
        $this->assertSame([100000.0, 9280.0, 1160.0, 108120.0], [$bancos['inicial'], $bancos['cargos'], $bancos['abonos'], $bancos['final']]);

        $this->get("/despacho/{$this->c->id}?ver=reportes&reporte=mayor&mes=2026-11&desde=10")->assertOk()->assertSee('108,120.00');
        $csv = $this->get("/despacho/{$this->c->id}/exportar/reporte?reporte=mayor&mes=2026-11&desde=10")->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-10', $csv);
    }
}
