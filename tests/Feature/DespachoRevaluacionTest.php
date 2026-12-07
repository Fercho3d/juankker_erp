<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\CuentaContable;
use App\Models\Organization;
use App\Models\Poliza;
use App\Models\User;
use App\Support\Contable\RevaluacionCambiaria;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Moneda extranjera: diferencia cambiaria al cobrar y pagar, y revaluación al cierre del mes. */
class DespachoRevaluacionTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private const CLIENTE = 'BBB010101BBB';

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
        Http::preventStrayRequests();
        DB::table('tipos_cambio')->whereBetween('fecha', ['2026-11-01', '2026-12-31'])->delete();
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Exportadora']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
    }

    private function subir(array $xmls): void
    {
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $this->c->cfdis()->where('estado', 'pendiente')->count(), (string) $this->c->cfdis()->where('estado', 'pendiente')->value('motivo'));
    }

    /** Factura en dólares. */
    private function enDolares(array $o, float $tc): string
    {
        return str_replace('Moneda="MXN"', 'Moneda="USD" TipoCambio="'.$tc.'"', DespachoContableTest::cfdi($o + ['metodo' => 'PPD']));
    }

    /** Cobro en pesos de una factura en dólares. */
    private function cobro(string $factura, float $usd, float $tc, float $ivaMxn, string $fecha): string
    {
        $mxn = round($usd * $tc, 2);
        $xml = DespachoContableTest::cfdi(['tipo' => 'P', 'emisor' => self::RFC, 'receptor' => self::CLIENTE, 'nombreReceptor' => 'CLIENTE SA', 'pago' => [$mxn, $ivaMxn, $fecha]]);

        return str_replace('Monto="'.$mxn.'"/>', 'Monto="'.$mxn.'"><pago20:DoctoRelacionado IdDocumento="'.$factura.'" MonedaDR="USD" EquivalenciaDR="'.round(1 / $tc, 10)
            .'" NumParcialidad="1" ImpSaldoAnt="'.$usd.'" ImpPagado="'.$usd.'" ImpSaldoInsoluto="0" ObjetoImpDR="02"/></pago20:Pago>', $xml);
    }

    private function saldo(?CuentaContable $cuenta): float
    {
        return round((float) $cuenta->movimientos()->sum(DB::raw('cargo - abono')), 2);
    }

    private function agrupador(string $codigo): ?CuentaContable
    {
        return $this->c->cuentas()->where('codigo_agrupador', $codigo)->where('afectable', true)->first();
    }

    public function test_el_cobro_salda_al_tipo_de_cambio_de_la_factura_y_registra_la_perdida_cambiaria(): void
    {
        $factura = strtoupper((string) Str::uuid());
        // 1,160 USD a 20 = 23,200 (IVA 3,200); se cobra a 18 = 20,880 (IVA 2,880)
        $this->subir([
            $this->enDolares(['emisor' => self::RFC, 'receptor' => self::CLIENTE, 'nombreReceptor' => 'CLIENTE SA', 'subtotal' => 1000, 'iva' => 160, 'uuid' => $factura], 20),
            $this->cobro($factura, 1160, 18, 2880, '2026-12-10'),
        ]);
        $cliente = $this->c->cuentas()->where('rfc_tercero', self::CLIENTE)->sole();
        $this->assertEquals(0, $this->saldo($cliente), 'El cliente queda saldado');
        $this->assertEquals(0, $this->saldo($this->c->cuentas()->where('rol', 'iva_trasladado_no_cobrado')->first()));
        $this->assertEquals(-2880, $this->saldo($this->c->cuentas()->where('rol', 'iva_trasladado_cobrado')->first()), 'El IVA cobrado es al tipo de cambio del pago');
        $this->assertEquals(2000, $this->saldo($this->agrupador('701.01')), 'Pérdida: 1,000 USD de base × (20 − 18)');
        $this->assertNull($this->agrupador('702.01'));

        // Un cobro en pesos de una factura en pesos no abre las cuentas cambiarias
        $mxn = strtoupper((string) Str::uuid());
        $this->subir([
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => self::CLIENTE, 'nombreReceptor' => 'CLIENTE SA', 'subtotal' => 100, 'iva' => 16, 'uuid' => $mxn, 'metodo' => 'PPD']),
            DespachoCarteraTest::pago($mxn, 116, 16, '2026-12-11', 1, 116),
        ]);
        $this->assertEquals(2000, $this->saldo($this->agrupador('701.01')));
        $this->assertNull($this->agrupador('702.01'));
    }

    public function test_revaluacion_al_cierre_con_reversa_y_tipo_de_cambio_del_dof(): void
    {
        Http::fake(['sidof.segob.gob.mx/*' => Http::response(['messageCode' => 200, 'ListaIndicadores' => [
            ['codTipoIndicador' => 158, 'fecha' => '27-11-2026', 'valor' => '20.1000'],
            ['codTipoIndicador' => 158, 'fecha' => '30-11-2026', 'valor' => '20.4321'],
            ['codTipoIndicador' => 159, 'fecha' => '30-11-2026', 'valor' => '8.97'],
        ]])]);
        // Cliente: 1,160 USD a 20; proveedor: 580 USD a 19
        $this->subir([
            $this->enDolares(['emisor' => self::RFC, 'receptor' => self::CLIENTE, 'nombreReceptor' => 'CLIENTE SA', 'subtotal' => 1000, 'iva' => 160], 20),
            $this->enDolares(['subtotal' => 500, 'iva' => 80], 19),
        ]);

        // Sugiere el dólar del DOF del último día del mes
        $this->get("/despacho/{$this->c->id}?ver=apertura&mes=2026-11")->assertOk()->assertSee('Revaluación de moneda extranjera al 30/11/2026')->assertSee('20.4321');
        $calculo = (new RevaluacionCambiaria($this->c))->calcular(2026, 11, ['USD' => 20.5]);
        $this->assertEquals([580.0, 870.0], [$calculo['utilidad'], $calculo['perdida']]);

        $this->post("/despacho/{$this->c->id}/revaluacion", ['mes' => '2026-11', 'tc' => ['USD' => 20.5]])->assertSessionHasNoErrors();
        $this->post("/despacho/{$this->c->id}/revaluacion", ['mes' => '2026-11', 'tc' => ['USD' => 20.5]])->assertSessionHasNoErrors(); // se rehace, no se duplica
        $polizas = Poliza::where('contribuyente_id', $this->c->id)->where('origen', RevaluacionCambiaria::ORIGEN)->orderBy('fecha')->get();
        $this->assertSame(['2026-11-30', '2026-12-01'], $polizas->map(fn ($p) => $p->fecha->toDateString())->all());
        $cliente = $this->c->cuentas()->where('rfc_tercero', self::CLIENTE)->sole();
        $proveedor = $this->c->cuentas()->where('rfc_tercero', 'AAA010101AAA')->sole();
        $lineas = fn (Poliza $p) => $p->movimientos()->get()->mapWithKeys(fn ($m) => [$m->cuenta_contable_id => [(float) $m->cargo, (float) $m->abono]])->all();
        $this->assertEquals([$cliente->id => [580, 0], $proveedor->id => [0, 870], $this->agrupador('702.01')->id => [0, 580], $this->agrupador('701.01')->id => [870, 0]], $lineas($polizas[0]));
        $this->assertEquals([$cliente->id => [0, 580], $proveedor->id => [870, 0], $this->agrupador('702.01')->id => [580, 0], $this->agrupador('701.01')->id => [0, 870]], $lineas($polizas[1]));
        $this->get("/despacho/{$this->c->id}?ver=apertura&mes=2026-11")->assertSee('Volver a registrar')->assertSee('20.5');

        // Sin tipo de cambio no se registra; borrar quita las dos pólizas
        $this->post("/despacho/{$this->c->id}/revaluacion", ['mes' => '2026-11', 'tc' => []])->assertSessionHasErrors('tc');
        $this->delete("/despacho/{$this->c->id}/revaluacion", ['mes' => '2026-11'])->assertSessionHasNoErrors();
        $this->assertSame(0, Poliza::where('contribuyente_id', $this->c->id)->where('origen', RevaluacionCambiaria::ORIGEN)->count());
    }
}
