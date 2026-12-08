<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\Poliza;
use App\Models\User;
use App\Support\Contable\Catalogo;
use App\Support\Contable\Estados;
use App\Support\Contable\FlujoEfectivo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Flujo de efectivo (método directo, de las pólizas) y márgenes por mes de un contribuyente. */
class DespachoFlujoMargenesTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Papelería']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
    }

    private function poliza(string $origen, int $periodo, array $lineas): void
    {
        $p = Poliza::create(['organization_id' => $this->c->organization_id, 'contribuyente_id' => $this->c->id, 'tipo' => 'D', 'numero' => random_int(900, 99999),
            'fecha' => sprintf('2026-%02d-01', $periodo), 'ejercicio' => 2026, 'periodo' => $periodo, 'concepto' => 'Prueba', 'origen' => $origen]);
        foreach ($lineas as [$cuenta, $cargo, $abono]) {
            $p->movimientos()->create(['cuenta_contable_id' => $cuenta->id, 'cargo' => $cargo, 'abono' => $abono, 'concepto' => 'x']);
        }
    }

    public function test_flujo_de_efectivo_y_margenes(): void
    {
        $cat = new Catalogo($this->c);
        $bancos = $cat->porAgrupador('102.01');
        $this->poliza('apertura', 1, [[$bancos, 10000, 0], [$cat->porAgrupador('301.01'), 0, 10000]]);
        $xmls = [
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 50000, 'iva' => 8000]),                    // venta cobrada
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 5000, 'iva' => 800, 'metodo' => 'PPD']),  // venta a crédito
            DespachoContableTest::cfdi(['subtotal' => 1000, 'iva' => 160]),                                                                          // gasto pagado
            DespachoContableTest::cfdi(['subtotal' => 3000, 'iva' => 480, 'uso' => 'I04']),                                                          // computadora
        ];
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
        $this->poliza('manual', 11, [[$bancos, 20000, 0], [$cat->porAgrupador('301.01'), 0, 20000]]);           // aportación de socios
        $otroBanco = $cat->agregar(['codigo' => '102-99', 'nombre' => 'Banco 2', 'codigo_agrupador' => '102.01']);
        $this->poliza('manual', 11, [[$otroBanco, 5000, 0], [$bancos, 0, 5000]]);                                // traspaso entre bancos

        $f = (new FlujoEfectivo($this->c))->delEjercicio(2026, 11);
        $nov = $f['meses'][11];
        $this->assertEquals(10000, $f['inicial']);
        $this->assertEquals(['cobros' => 58000, 'pagos' => -1160, 'inversion' => -3480, 'financiamiento' => 20000],
            array_intersect_key($nov['rubros'], array_flip(['cobros', 'pagos', 'inversion', 'financiamiento'])));
        $this->assertEquals([0, 0, 0], [$nov['rubros']['nomina'], $nov['rubros']['impuestos'], $nov['rubros']['otros']]);
        $this->assertEquals([10000, 73360, 83360], [$nov['inicial'], $nov['flujo'], $nov['final']]);
        $this->assertEquals(10000, $f['meses'][10]['final']);

        // El saldo final cuadra con caja y bancos en la contabilidad
        $libros = \App\Models\PolizaMovimiento::whereIn('cuenta_contable_id', $this->c->cuentas()->where('codigo_agrupador', 'like', '102%')->pluck('id'))
            ->get()->sum(fn ($m) => $m->cargo - $m->abono);
        $this->assertEquals($libros, $f['final']);

        $g = (new Estados($this->c))->margenes(2026, 11);
        $this->assertEquals([55000, 1000, 54000, 98.2], [$g['meses'][11]['ingresos'], $g['meses'][11]['gastos'], $g['meses'][11]['neta'], $g['meses'][11]['margen_operacion']]);
        $this->assertNull($g['meses'][10]['margen_bruto'], 'sin ingresos no hay margen');
        $this->assertEquals(54000, $g['acumulado']['neta']);

        $this->get("/despacho/{$this->c->id}?ver=reportes&reporte=flujo&mes=2026-11")->assertOk()
            ->assertSee(__('Cobros de clientes y ventas'))->assertSee('58,000.00')->assertSee('83,360.00')->assertDontSee(__('Nómina'));
        $this->get("/despacho/{$this->c->id}?ver=reportes&reporte=margenes&mes=2026-11")->assertOk()->assertSee(__('Margen de operación'))->assertSee('98.2%');

        $csv = $this->get("/despacho/{$this->c->id}/exportar/reporte?reporte=flujo&mes=2026-11")->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-11', $csv);
        $this->assertStringContainsString('83360', $csv);
        $csv = $this->get("/despacho/{$this->c->id}/exportar/reporte?reporte=margenes&mes=2026-11")->assertOk()->streamedContent();
        $this->assertStringContainsString('54000', $csv);
    }
}
