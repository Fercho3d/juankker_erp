<?php

namespace Tests\Feature;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Cuenta por omisión según el uso del CFDI: inversiones I01–I08, deducciones personales D y ventas con tasa 0 y exento. */
class DespachoUsosCfdiTest extends TestCase
{
    use DatabaseTransactions;

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => DespachoContableTest::RFC, 'razon_social' => 'Cliente'])->assertSessionHasNoErrors();
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
    }

    private function subir(string $xml): CfdiContable
    {
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => [UploadedFile::fake()->createWithContent('f.xml', $xml)]])->assertSessionHasNoErrors();

        return $this->c->cfdis()->latest('id')->firstOrFail();
    }

    /** @return array<string, array{0: float, 1: float}> agrupador => [cargo, abono] */
    private function asiento(CfdiContable $cfdi): array
    {
        $this->assertSame('contabilizado', $cfdi->estado, (string) $cfdi->motivo);

        return $cfdi->poliza->movimientos()->with('cuenta')->get()
            ->mapWithKeys(fn ($m) => [$m->cuenta->codigo_agrupador => [(float) $m->cargo, (float) $m->abono]])->all();
    }

    public function test_inversiones_van_a_la_cuenta_oficial_del_activo(): void
    {
        $auto = $this->subir(DespachoContableTest::cfdi(['uso' => 'I03', 'subtotal' => 300000, 'iva' => 48000]));
        $this->assertEquals([300000.0, 0], $this->asiento($auto)['154.01']);

        $tel = $this->subir(DespachoContableTest::cfdi(['uso' => 'I06']));
        $this->assertEquals([1000.0, 0], $this->asiento($tel)['165.01']);
    }

    public function test_deduccion_personal_se_aparta_y_se_puede_registrar_si_hace_falta(): void
    {
        $medico = $this->subir(DespachoContableTest::cfdi(['uso' => 'D01', 'iva' => 0]));
        $this->assertSame('ignorado', $medico->estado);
        $this->assertStringContainsString('D01', $medico->motivo);

        // Reactivada no se vuelve a apartar: queda para que el contador elija la cuenta
        $this->post("/despacho/{$this->c->id}/cfdi/{$medico->id}/reactivar")->assertSessionHasNoErrors();
        $this->post("/despacho/{$this->c->id}/contabilizar");
        $this->assertSame('pendiente', $medico->fresh()->estado);

        $cuenta = $this->c->cuentas()->where('rol', 'gastos_no_deducibles')->firstOrFail();
        $this->post("/despacho/{$this->c->id}/cfdi/{$medico->id}/cuenta", ['cuenta_id' => $cuenta->id])->assertSessionHasNoErrors();
        $this->assertSame('contabilizado', $medico->fresh()->estado);
    }

    public function test_venta_con_tasa_cero_y_exenta_se_reparte(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" Version="4.0" Fecha="2026-11-15T10:00:00" SubTotal="1000" Total="1000" Moneda="MXN" TipoDeComprobante="I" MetodoPago="PUE" FormaPago="01">'
            .'<cfdi:Emisor Rfc="'.DespachoContableTest::RFC.'" Nombre="EMISOR" RegimenFiscal="601"/><cfdi:Receptor Rfc="XAXX010101000" Nombre="PUBLICO" UsoCFDI="S01"/>'
            .'<cfdi:Conceptos><cfdi:Concepto Importe="700"/><cfdi:Concepto Importe="300"/></cfdi:Conceptos><cfdi:Impuestos TotalImpuestosTrasladados="0"><cfdi:Traslados>'
            .'<cfdi:Traslado Base="700" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.000000" Importe="0"/><cfdi:Traslado Base="300" Impuesto="002" TipoFactor="Exento"/>'
            .'</cfdi:Traslados></cfdi:Impuestos><cfdi:Complemento><tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" UUID="'.strtoupper((string) Str::uuid()).'"/></cfdi:Complemento></cfdi:Comprobante>';

        $a = $this->asiento($this->subir($xml));
        $this->assertEquals([0, 700.0], $a['401.04']);
        $this->assertEquals([0, 300.0], $a['401.07']);
    }
}
