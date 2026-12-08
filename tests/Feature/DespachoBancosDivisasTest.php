<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\CuentaContable;
use App\Models\Organization;
use App\Models\Poliza;
use App\Models\User;
use App\Support\Contable\BancosDivisas;
use App\Support\Contable\ConciliacionBancaria;
use App\Support\Contable\FlujoEfectivo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Bancos en moneda extranjera: saldo en divisas, cobro a la cuenta en dólares, conciliación en dólares y revaluación. */
class DespachoBancosDivisasTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private const CLIENTE = 'BBB010101BBB';

    private Contribuyente $c;

    private CuentaContable $usd;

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
        $padre = $this->c->cuentas()->where('codigo', '102')->firstOrFail();
        $this->usd = $this->c->cuentas()->create(['organization_id' => $org->id, 'padre_id' => $padre->id, 'codigo' => '102-02', 'nombre' => 'Banco en dólares',
            'codigo_agrupador' => '102.02', 'naturaleza' => 'D', 'nivel' => 2, 'afectable' => true]);
        $this->post("/despacho/{$this->c->id}/bancos/moneda", ['cuenta' => $this->usd->id, 'moneda' => 'USD'])->assertSessionHasNoErrors();
        $this->assertSame('USD', $this->usd->fresh()->moneda);
    }

    private function subir(array $xmls): void
    {
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $this->c->cfdis()->where('estado', 'pendiente')->count(), (string) $this->c->cfdis()->where('estado', 'pendiente')->value('motivo'));
    }

    /** Factura PPD de 1,000 USD + IVA a 20 y su cobro en dólares a 18, depositado en la cuenta en dólares. */
    private function facturaYCobro(): void
    {
        $uuid = strtoupper((string) Str::uuid());
        $factura = str_replace('Moneda="MXN"', 'Moneda="USD" TipoCambio="20"', DespachoContableTest::cfdi([
            'uuid' => $uuid, 'emisor' => self::RFC, 'receptor' => self::CLIENTE, 'nombreReceptor' => 'CLIENTE SA', 'metodo' => 'PPD', 'fecha' => '2026-11-05T10:00:00']));
        $cobro = str_replace('MonedaP="MXN" Monto="20880"/>', 'MonedaP="USD" TipoCambioP="18" Monto="1160"><pago20:DoctoRelacionado IdDocumento="'.$uuid
            .'" MonedaDR="USD" EquivalenciaDR="1" NumParcialidad="1" ImpSaldoAnt="1160" ImpPagado="1160" ImpSaldoInsoluto="0" ObjetoImpDR="02"/></pago20:Pago>',
            DespachoContableTest::cfdi(['tipo' => 'P', 'emisor' => self::RFC, 'receptor' => self::CLIENTE, 'nombreReceptor' => 'CLIENTE SA',
                'pago' => [20880, 2880, '2026-11-20'], 'fecha' => '2026-11-20T12:00:00']));
        $this->assertStringContainsString('TipoCambioP="18"', $cobro);
        $this->subir([$factura, $cobro]);
    }

    private function banco(): array
    {
        return (new ConciliacionBancaria($this->c))->reporte($this->usd->fresh(), 2026, 11);
    }

    public function test_el_cobro_en_dolares_entra_a_la_cuenta_en_dolares_con_su_importe_en_divisas(): void
    {
        $this->facturaYCobro();
        $m = $this->usd->movimientos()->firstOrFail();
        $this->assertEquals(20880, (float) $m->cargo);
        $this->assertSame('USD', $m->moneda);
        $this->assertEquals(1160, (float) $m->importe_me);
        $this->assertEquals(18, $m->tipo_cambio);
        $this->assertSame(0, $this->c->cuentas()->where('codigo', '102-01')->first()->movimientos()->count(), 'Nada a la cuenta en pesos');

        $s = (new BancosDivisas($this->c))->saldos($this->usd, 2026, 11);
        $this->assertSame(['divisas' => 1160.0, 'pesos' => 20880.0, 'sin_divisas' => 0], $s);
    }

    public function test_concilia_en_dolares_y_registra_la_comision_al_tipo_de_cambio_del_dia(): void
    {
        $this->facturaYCobro();
        $this->post("/despacho/{$this->c->id}/bancos", ['cuenta' => $this->usd->id,
            'texto' => "Fecha,Descripción,Retiros,Depósitos,Saldo\n20/11/2026,DEPOSITO CLIENTE,,1160.00,1160.00\n25/11/2026,COMISION,10.00,,1150.00"])
            ->assertSessionHas('status', fn ($s) => str_contains($s, '1 se conciliaron') || str_contains($s, '1 se concili'));
        $comision = \App\Models\MovimientoBancario::where('cuenta_contable_id', $this->usd->id)->whereNull('conciliacion')->firstOrFail();
        $gasto = $this->c->cuentas()->where('afectable', true)->where('codigo_agrupador', 'like', '601%')->firstOrFail();

        $this->post("/despacho/{$this->c->id}/bancos/{$comision->id}/registrar", ['contra' => $gasto->id])->assertSessionHasErrors('conciliacion');
        $this->post("/despacho/{$this->c->id}/bancos/{$comision->id}/registrar", ['contra' => $gasto->id, 'tipo_cambio' => 18.5])->assertSessionHasNoErrors();
        $linea = $this->usd->movimientos()->where('abono', '>', 0)->firstOrFail();
        $this->assertEquals(185, (float) $linea->abono);
        $this->assertEquals(10, (float) $linea->importe_me);

        $k = $this->banco();
        $this->assertSame('USD', $k['moneda']);
        $this->assertEquals(1150, $k['libros']);
        $this->assertEquals(20695, $k['librosPesos']);
        $this->assertEquals(0, $k['diferencia']);
        $this->get("/despacho/{$this->c->id}?ver=bancos&mes=2026-11&cuenta={$this->usd->id}")->assertOk()->assertSee(__('Moneda: :m', ['m' => 'USD']));
    }

    public function test_la_revaluacion_lleva_el_saldo_en_pesos_al_tipo_de_cambio_de_cierre(): void
    {
        $this->facturaYCobro();
        // 1,160 USD que en libros valen 20,880 (a 18)
        $this->post("/despacho/{$this->c->id}/revaluacion", ['mes' => '2026-11', 'tc' => ['USD' => 20]])->assertSessionHasNoErrors();
        $p = Poliza::where('contribuyente_id', $this->c->id)->where('origen', 'revaluar')->where('periodo', 11)->firstOrFail();
        $this->assertEquals(2320, (float) $p->movimientos()->where('cuenta_contable_id', $this->usd->id)->value('cargo'), '1,160 × 20 − 20,880');

        // Volver a registrar no cuenta la revaluación anterior
        $this->post("/despacho/{$this->c->id}/revaluacion", ['mes' => '2026-11', 'tc' => ['USD' => 19]])->assertSessionHasNoErrors();
        $p = Poliza::where('contribuyente_id', $this->c->id)->where('origen', 'revaluar')->where('periodo', 11)->firstOrFail();
        $this->assertEquals(1160, (float) $p->movimientos()->where('cuenta_contable_id', $this->usd->id)->value('cargo'), '1,160 × 19 − 20,880');
        $this->assertEquals(1160, (float) $p->movimientos()->whereHas('cuenta', fn ($q) => $q->where('codigo_agrupador', 'like', '702%'))->value('abono'));

        // El saldo en divisas y la conciliación no cambian; el flujo lo separa como efecto cambiario
        $this->assertEquals(1160, (new BancosDivisas($this->c))->saldos($this->usd, 2026, 11)['divisas']);
        $this->assertSame(0, $this->banco()['sinDivisas']);
        $f = (new FlujoEfectivo($this->c))->delEjercicio(2026, 11);
        $this->assertEquals(1160, $f['meses'][11]['rubros']['cambiario']);
        $this->assertEquals(22040, $f['meses'][11]['final'], 'Saldo en pesos de la cuenta revaluada');
    }

    public function test_un_movimiento_sin_importe_en_divisas_se_avisa_y_se_captura(): void
    {
        $p = Poliza::create(['organization_id' => $this->c->organization_id, 'contribuyente_id' => $this->c->id, 'tipo' => 'D', 'numero' => 1,
            'fecha' => '2026-11-10', 'ejercicio' => 2026, 'periodo' => 11, 'concepto' => 'Aportación en dólares', 'origen' => 'manual']);
        $capital = $this->c->cuentas()->where('afectable', true)->where('codigo_agrupador', 'like', '301%')->firstOrFail();
        $m = $p->movimientos()->create(['cuenta_contable_id' => $this->usd->id, 'orden' => 1, 'cargo' => 1000, 'abono' => 0]);
        $p->movimientos()->create(['cuenta_contable_id' => $capital->id, 'orden' => 2, 'cargo' => 0, 'abono' => 1000]);

        $this->assertSame(1, $this->banco()['sinDivisas']);
        $this->post("/despacho/{$this->c->id}/revaluacion", ['mes' => '2026-11', 'tc' => ['USD' => 20]]);
        $this->get("/despacho/{$this->c->id}?ver=bancos&mes=2026-11&cuenta={$this->usd->id}")->assertSee(__('Movimientos sin importe en divisas'));

        $this->post("/despacho/{$this->c->id}/bancos/divisas/{$m->id}", ['importe' => 50])->assertSessionHasNoErrors();
        $this->assertEquals(20, $m->fresh()->tipo_cambio);
        $this->assertSame(0, $this->banco()['sinDivisas']);
        $this->assertEquals(50, $this->banco()['libros']);
    }

    public function test_con_saldo_de_apertura_pide_el_saldo_inicial_en_divisas(): void
    {
        $cuenta = $this->c->cuentas()->where('codigo', '102-01')->firstOrFail();
        $p = Poliza::create(['organization_id' => $this->c->organization_id, 'contribuyente_id' => $this->c->id, 'tipo' => 'D', 'numero' => 1,
            'fecha' => '2026-01-01', 'ejercicio' => 2026, 'periodo' => 1, 'concepto' => 'Saldos iniciales', 'origen' => 'apertura']);
        $p->movimientos()->create(['cuenta_contable_id' => $cuenta->id, 'orden' => 1, 'cargo' => 2000, 'abono' => 0]);

        $this->post("/despacho/{$this->c->id}/bancos/moneda", ['cuenta' => $cuenta->id, 'moneda' => 'USD'])->assertSessionHasErrors('moneda');
        $this->post("/despacho/{$this->c->id}/bancos/moneda", ['cuenta' => $cuenta->id, 'moneda' => 'USD', 'saldo_inicial' => 100])->assertSessionHasNoErrors();
        $this->assertEquals(20, $p->movimientos()->first()->tipo_cambio);
        $this->assertEquals(100, (new BancosDivisas($this->c))->saldos($cuenta->fresh(), 2026, 11)['divisas']);

        // De regreso a pesos se olvida el importe en divisas
        $this->post("/despacho/{$this->c->id}/bancos/moneda", ['cuenta' => $cuenta->id, 'moneda' => 'MXN'])->assertSessionHasNoErrors();
        $this->assertNull($cuenta->fresh()->moneda);
        $this->assertNull($p->movimientos()->first()->importe_me);
    }
}
