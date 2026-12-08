<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Services\DeclaracionSat;
use App\Support\Contable\PapelTrabajo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Papel de trabajo de ISR e IVA por contribuyente del despacho. */
class DespachoImpuestosTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8'; // persona física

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
        $this->actingAs($user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Persona física']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
    }

    private function subir(Contribuyente $c, array $xmls): void
    {
        $this->post("/despacho/{$c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))]);
    }

    private function actividadEmpresarial(): void
    {
        $this->post("/despacho/{$this->c->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '612'])->assertSessionHasNoErrors();
        $this->subir($this->c, [
            DespachoContableTest::cfdi(['subtotal' => 1000, 'iva' => 160, 'fecha' => '2026-10-10T10:00:00']),                         // gasto de octubre
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 50000, 'iva' => 8000]),  // venta cobrada
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 5000, 'iva' => 800, 'metodo' => 'PPD']),
            DespachoContableTest::cfdi(['subtotal' => 2000, 'iva' => 320]),                                                          // gasto G03
            DespachoContableTest::cfdi(['subtotal' => 500, 'iva' => 80, 'uso' => 'S01']),                                            // sin efectos fiscales
            DespachoContableTest::cfdi(['subtotal' => 3000, 'iva' => 480, 'uso' => 'I04']),                                          // equipo de cómputo
            DespachoContableTest::cfdi(['emisor' => 'HOPE800101AB1', 'subtotal' => 1000, 'iva' => 160, 'ivaRet' => 106.67, 'isrRet' => 100]),
        ]);
    }

    public function test_tarifa_2026_del_anexo_8(): void
    {
        // 844.60 × 11 = 9,290.60: cuota 16.22 × 11 + 6.40% del excedente
        $this->assertSame(2527.82, DeclaracionSat::isrTarifa(46000, 2026, 11));
        $this->assertSame(1011.68, DeclaracionSat::isrTarifa(12598.03, 2026, 1));
        $this->assertSame(2026, DeclaracionSat::añoTarifa(2027));
        $this->assertSame(2023, DeclaracionSat::añoTarifa(2025));
    }

    public function test_actividad_empresarial_acumula_y_arrastra_el_iva_a_favor(): void
    {
        $this->actividadEmpresarial();
        $papel = new PapelTrabajo($this->c->fresh());
        $hojas = $papel->hojas(2026, 11);

        // Octubre: sólo un gasto → IVA a favor 160, sin ISR
        $this->assertEquals([0, 160], [$hojas[10]['isr']['a_cargo'], $hojas[10]['iva']['a_favor']]);

        // Noviembre: 50,000 cobrados − (1,000 + 2,000 + 1,000) deducciones; sin la PPD, el S01 ni la inversión
        $n = $hojas[11];
        $this->assertSame([50000.0, 4000.0, 46000.0, 2528.0, 2528.0], [$n['isr']['ingresos'], $n['isr']['deducciones'], $n['isr']['base'], $n['isr']['causado'], $n['isr']['a_cargo']]);
        // IVA: 8,000 − (320 + 480 + 160) = 7,040, menos el saldo a favor de octubre
        $this->assertSame([50000.0, 8000.0, 960.0, 7040.0, 160.0, 6880.0], [$n['iva']['actos16'], $n['iva']['cobrado'], $n['iva']['acreditable'], $n['iva']['neto'], $n['iva']['acredita_saldo'], $n['iva']['a_cargo']]);
        $this->assertSame(['isr' => 100.0, 'iva' => 107.0, 'isr_salarios' => 0.0], $n['retenciones']);
        $this->assertSame([3000.0, 500.0], [$n['inversiones'], $n['no_deducibles']]);
        $this->assertNotEmpty(array_filter($papel->avisos, fn ($a) => str_contains($a, 'I01')));

        $this->get("/despacho/{$this->c->id}?ver=impuestos&mes=2026-11")->assertOk()->assertSee('$2,528')->assertSee('$6,880');
        $csv = $this->get("/despacho/{$this->c->id}/impuestos/exportar?mes=2026-11")->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-11,50000,,4000,0,46000,2528', $csv);
    }

    public function test_resico_tasa_sobre_lo_cobrado_del_mes(): void
    {
        $this->actividadEmpresarial();
        $this->post("/despacho/{$this->c->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '626']);

        $isr = (new PapelTrabajo($this->c->fresh()))->hojas(2026, 11)[11]['isr'];
        $this->assertSame([50000.0, 1.10, 550.0, 550.0], [$isr['ingresos'], $isr['tasa'], $isr['causado'], $isr['a_cargo']]); // hasta 50,000: 1.10%
    }

    public function test_persona_moral_con_coeficiente_sobre_lo_facturado(): void
    {
        $this->post('/despacho', ['rfc' => 'EMP010101AB1', 'razon_social' => 'Empresa SA']);
        $pm = Contribuyente::where('organization_id', $this->c->organization_id)->where('rfc', 'EMP010101AB1')->firstOrFail();
        $this->post("/despacho/{$pm->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '601']);

        // Sin coeficiente no se calcula el ISR
        $papel = new PapelTrabajo($pm->fresh());
        $this->assertNull($papel->hojas(2026, 11)[11]['isr']['a_cargo']);
        $this->assertNotEmpty(array_filter($papel->avisos, fn ($a) => str_contains($a, 'coeficiente')));

        $this->post("/despacho/{$pm->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '601', 'coeficiente' => 0.2]);
        $this->subir($pm, [DespachoContableTest::cfdi(['emisor' => 'EMP010101AB1', 'receptor' => 'BBB010101BBB', 'subtotal' => 10000, 'iva' => 1600, 'metodo' => 'PPD'])]);

        $h = (new PapelTrabajo($pm->fresh()))->hojas(2026, 11)[11];
        // Facturado aunque no cobrado: 10,000 × 0.2 × 30%; el IVA no se paga hasta cobrar
        $this->assertSame([10000.0, 2000.0, 600.0, 600.0], [$h['isr']['ingresos'], $h['isr']['utilidad'], $h['isr']['causado'], $h['isr']['a_cargo']]);
        $this->assertSame(0.0, $h['iva']['cobrado'] + 0.0);
    }
}
