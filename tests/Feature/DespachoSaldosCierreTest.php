<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\Balanza;
use App\Support\Contable\SaldosIniciales;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Saldos iniciales, cierre del ejercicio y cuentas por rol del despacho. */
class DespachoSaldosCierreTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private User $user;

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'],
            'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'),
            'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($this->user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Cliente del despacho']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
    }

    private function subir(array $xmls): void
    {
        $archivos = array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("cfdi{$i}.xml", $x), $xmls, array_keys($xmls));
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => $archivos]);
    }

    private function balanza(int $a, int $m)
    {
        return Balanza::del($this->c, $a, $m)->keyBy(fn ($r) => $r->cuenta->codigo);
    }

    public function test_lee_saldos_de_una_cifra_dos_o_la_balanza_completa(): void
    {
        $texto = "Cuenta,Nombre,Saldo\n"
            ."102,Bancos,150000\n"                        // mayor: se salta
            ."102-01\t150,000.00\n"                       // una cifra, por naturaleza
            ."205-06;0;40000\n"                           // deudor y acreedor
            ."301-01,Capital fijo,0,0,0,0,0,110000\n";    // seis cifras: el final

        $this->post("/despacho/{$this->c->id}/saldos-iniciales", ['mes' => '2026-10', 'texto' => $texto])
            ->assertRedirect()->assertSessionHasNoErrors();

        $apertura = (new SaldosIniciales($this->c))->poliza();
        $this->assertSame(['102-01' => [150000.0, 0.0], '205-06' => [0.0, 40000.0], '301-01' => [0.0, 110000.0]],
            $apertura->movimientos->mapWithKeys(fn ($m) => [$m->cuenta->codigo => [(float) $m->cargo, (float) $m->abono]])->all());
        $this->assertSame('2026-10-01', $apertura->fecha->format('Y-m-d'));
        $this->assertStringContainsString('30/09/2026', $apertura->concepto);

        // La apertura es saldo inicial del mes, no movimiento
        $b = $this->balanza(2026, 10);
        $this->assertSame(150000.0, $b['102-01']->inicial);
        $this->assertSame(0.0, $b['102-01']->cargos);
        $this->assertSame(40000.0, $b['205']->final);

        // Volver a cargar reemplaza
        $this->post("/despacho/{$this->c->id}/saldos-iniciales", ['mes' => '2026-10', 'texto' => "102-01,5\n301-01,5"])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->c->polizas()->where('origen', 'apertura')->count());
        $this->assertSame(5.0, $this->balanza(2026, 10)['102-01']->inicial);
    }

    public function test_no_guarda_saldos_que_no_cuadran_o_con_cuentas_ajenas(): void
    {
        $this->post("/despacho/{$this->c->id}/saldos-iniciales", ['mes' => '2026-10', 'texto' => "102-01,100\n301-01,90"])
            ->assertSessionHasErrors('saldos');
        $this->post("/despacho/{$this->c->id}/saldos-iniciales", ['mes' => '2026-10', 'texto' => "999-99,100\n301-01,100"])
            ->assertSessionHasErrors('saldos');
        // Proveedores sin subcuentas: el saldo va por proveedor
        $this->post("/despacho/{$this->c->id}/saldos-iniciales", ['mes' => '2026-10', 'texto' => "102-01,100\n201-01,100"])
            ->assertSessionHasErrors('saldos');
        $this->assertSame(0, $this->c->polizas()->count());
    }

    public function test_la_apertura_tiene_que_ser_el_primer_mes(): void
    {
        $this->subir([DespachoContableTest::cfdi()]); // noviembre
        $this->post("/despacho/{$this->c->id}/saldos-iniciales", ['mes' => '2026-12', 'texto' => "102-01,100\n301-01,100"])
            ->assertSessionHasErrors('saldos');
        $this->post("/despacho/{$this->c->id}/saldos-iniciales", ['mes' => '2026-11', 'texto' => "102-01,100\n301-01,100"])
            ->assertSessionHasNoErrors();
    }

    public function test_el_cierre_lleva_resultados_al_ejercicio_y_luego_a_anteriores(): void
    {
        $this->subir([
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 3000, 'iva' => 480]),
            DespachoContableTest::cfdi(['subtotal' => 1000, 'iva' => 160]), // gasto PUE
        ]);

        $this->post("/despacho/{$this->c->id}/cierre", ['ejercicio' => 2026])->assertSessionHasNoErrors();
        $this->post("/despacho/{$this->c->id}/cierre", ['ejercicio' => 2026])->assertSessionHasNoErrors(); // se puede repetir
        $this->assertSame(1, $this->c->polizas()->where('origen', 'cierre')->count());
        $this->assertSame(1, $this->c->polizas()->where('origen', 'traspaso')->count());

        // Diciembre aún muestra los resultados; el periodo 13 ya los deja en cero
        $this->assertSame(3000.0, $this->balanza(2026, 12)['401-01']->final);
        $cierre = $this->balanza(2026, 13);
        $this->assertSame(0.0, $cierre['401-01']->final);
        $this->assertSame(0.0, $cierre['601-84']->final);
        $this->assertSame(2000.0, $cierre['305-01']->final);

        $enero = $this->balanza(2027, 1);
        $this->assertSame(0.0, $enero['305']->final);
        $this->assertSame(2000.0, $enero['304-01']->final);
        $this->assertFalse(isset($enero['401'])); // resultados en cero: no aparecen

        $this->get("/despacho/{$this->c->id}?ver=balanza&mes=2026-13")->assertOk()->assertSee('305-01');
        $this->get("/despacho/{$this->c->id}/exportar/balanza?mes=2026-13")->assertOk();
        $this->get("/despacho/{$this->c->id}?ver=apertura&mes=2026-12")->assertOk()->assertSee(__('Volver a generar el cierre de :a', ['a' => 2026]));
    }

    public function test_perdida_y_cierre_sin_cuentas_asignadas(): void
    {
        $this->subir([DespachoContableTest::cfdi(['subtotal' => 700, 'iva' => 112])]);
        $this->post("/despacho/{$this->c->id}/cierre", ['ejercicio' => 2026])->assertSessionHasNoErrors();
        $this->assertSame(-700.0, $this->balanza(2026, 13)['305-02']->final); // acreedora con saldo deudor: negativo
        $this->assertSame(-700.0, $this->balanza(2027, 1)['304-02']->final);

        // Sin la cuenta de utilidad asignada no hay cierre
        $this->post("/despacho/{$this->c->id}/roles", ['roles' => ['utilidad_ejercicio' => null]])->assertSessionHasNoErrors();
        $this->assertNull($this->c->cuentas()->where('rol', 'utilidad_ejercicio')->value('id'));
        $this->post("/despacho/{$this->c->id}/cierre", ['ejercicio' => 2026])->assertSessionHasErrors('cierre');
    }

    public function test_roles_se_reasignan_y_no_aceptan_cuentas_de_mayor(): void
    {
        $nueva = $this->c->cuentas()->where('codigo', '601-50')->value('id');
        $mayor = $this->c->cuentas()->where('codigo', '601')->value('id');
        $proveedores = $this->c->cuentas()->where('codigo', '201')->value('id');

        $this->post("/despacho/{$this->c->id}/roles", ['roles' => ['gastos' => $mayor]])->assertSessionHasErrors('roles.gastos');
        $this->post("/despacho/{$this->c->id}/roles", ['roles' => ['gastos' => $nueva, 'proveedores' => $proveedores]])->assertSessionHasNoErrors();

        $this->assertSame([$nueva], $this->c->cuentas()->where('rol', 'gastos')->pluck('id')->all());
        $this->subir([DespachoContableTest::cfdi(['metodo' => 'PPD'])]);
        $asiento = $this->c->polizas()->firstOrFail()->movimientos->map(fn ($m) => $m->cuenta->codigo)->all();
        $this->assertContains('601-50', $asiento);
        $this->assertContains('201-0001', $asiento);
    }
}
