<?php

namespace Tests\Feature;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\Poliza;
use App\Models\User;
use App\Support\Contable\Contabilizador;
use App\Support\Contable\PapelTrabajo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** IEPS trasladado e impuestos locales (complemento implocal) en las pólizas automáticas. */
class DespachoOtrosImpuestosTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'REST010101AB1';

    private User $user;

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($this->user);
        $this->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Restaurante', 'giro' => 'restaurante'])->assertSessionHasNoErrors();
        $this->c = Contribuyente::where('organization_id', $org->id)->where('rfc', self::RFC)->firstOrFail();
        $this->c->update(['regimen_fiscal' => '601']);
    }

    /** Factura con IEPS (base del IVA = importe + IEPS) y, opcional, implocal. */
    private function factura(array $o = []): string
    {
        $o += ['emisor' => self::RFC, 'receptor' => 'XAXX010101000', 'metodo' => 'PUE', 'ieps' => 0, 'locTras' => 0, 'locRet' => 0, 'uuid' => strtoupper((string) Str::uuid()), 'uso' => 'G03'];
        $sub = 1000;
        $iva = round(($sub + $o['ieps']) * 0.16, 2);
        $total = $sub + $o['ieps'] + $iva + $o['locTras'] - $o['locRet'];
        $tras = '<cfdi:Traslado Base="'.($sub + $o['ieps']).'" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.160000" Importe="'.$iva.'"/>'
            .($o['ieps'] ? '<cfdi:Traslado Base="1000" Impuesto="003" TipoFactor="Tasa" TasaOCuota="0.265000" Importe="'.$o['ieps'].'"/>' : '');
        $local = $o['locTras'] || $o['locRet'] ? '<implocal:ImpuestosLocales xmlns:implocal="http://www.sat.gob.mx/implocal" version="1.0" TotaldeRetenciones="'.$o['locRet'].'" TotaldeTraslados="'.$o['locTras'].'"/>' : '';

        return '<?xml version="1.0" encoding="UTF-8"?><cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" Version="4.0" Fecha="2026-11-15T10:00:00" SubTotal="'.$sub
            .'" Total="'.$total.'" Moneda="MXN" TipoDeComprobante="I" MetodoPago="'.$o['metodo'].'" FormaPago="03">'
            .'<cfdi:Emisor Rfc="'.$o['emisor'].'" Nombre="EMISOR" RegimenFiscal="601"/><cfdi:Receptor Rfc="'.$o['receptor'].'" Nombre="RECEPTOR" UsoCFDI="'.$o['uso'].'"/>'
            .'<cfdi:Conceptos><cfdi:Concepto Importe="1000"/></cfdi:Conceptos><cfdi:Impuestos><cfdi:Traslados>'.$tras.'</cfdi:Traslados></cfdi:Impuestos>'
            .'<cfdi:Complemento>'.$local.'<tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" UUID="'.$o['uuid'].'"/></cfdi:Complemento></cfdi:Comprobante>';
    }

    private function subir(string $xml): CfdiContable
    {
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => [UploadedFile::fake()->createWithContent('f.xml', $xml)]])->assertSessionHasNoErrors();

        return $this->c->cfdis()->latest('id')->firstOrFail();
    }

    /** @return array<string, array{0: float, 1: float}> agrupador => [cargo, abono] */
    private function porAgrupador(?Poliza $p): array
    {
        $this->assertNotNull($p);
        $r = [];
        foreach ($p->movimientos()->with('cuenta')->get() as $m) {
            $k = $m->cuenta->codigo_agrupador;
            $r[$k] = [($r[$k][0] ?? 0) + (float) $m->cargo, ($r[$k][1] ?? 0) + (float) $m->abono];
        }

        return $r;
    }

    public function test_factura_emitida_con_ieps_lo_manda_a_ieps_trasladado_y_no_cuenta_como_ingreso(): void
    {
        $cfdi = $this->subir($this->factura(['ieps' => 265]));

        $this->assertSame('contabilizado', $cfdi->estado, (string) $cfdi->motivo);
        $a = $this->porAgrupador($cfdi->poliza);
        $this->assertEquals([0, 265.0], $a['208.02']);
        $this->assertEquals([0, 202.4], $a['208.01']);
        $this->assertEquals([1467.4, 0], $a['102.01']);

        $mes = (new PapelTrabajo($this->c))->totales(2026)[11];
        $this->assertEqualsWithDelta(1000, $mes['ingresos_cobrados'], 0.01);
        $this->assertEqualsWithDelta(202.4, $mes['iva_cobrado'], 0.01);
    }

    public function test_el_cobro_de_una_ppd_con_ieps_lo_pasa_de_no_cobrado_a_cobrado(): void
    {
        $uuid = strtoupper((string) Str::uuid());
        $factura = $this->subir($this->factura(['ieps' => 265, 'metodo' => 'PPD', 'uuid' => $uuid]));
        $this->assertEquals([0, 265.0], $this->porAgrupador($factura->poliza)['209.02']);

        $pago = '<?xml version="1.0" encoding="UTF-8"?><cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" Version="4.0" Fecha="2026-11-20T10:00:00" SubTotal="0" Total="0" Moneda="XXX" TipoDeComprobante="P">'
            .'<cfdi:Emisor Rfc="'.self::RFC.'" Nombre="EMISOR" RegimenFiscal="601"/><cfdi:Receptor Rfc="XAXX010101000" Nombre="RECEPTOR" UsoCFDI="CP01"/>'
            .'<cfdi:Conceptos><cfdi:Concepto Importe="0"/></cfdi:Conceptos><cfdi:Complemento>'
            .'<pago20:Pagos xmlns:pago20="http://www.sat.gob.mx/Pagos20" Version="2.0"><pago20:Totales MontoTotalPagos="1467.40" TotalTrasladosBaseIVA16="1265" TotalTrasladosImpuestoIVA16="202.40"/>'
            .'<pago20:Pago FechaPago="2026-11-20T12:00:00" MonedaP="MXN" TipoCambioP="1" Monto="1467.40">'
            .'<pago20:DoctoRelacionado IdDocumento="'.$uuid.'" MonedaDR="MXN" EquivalenciaDR="1" NumParcialidad="1" ImpSaldoAnt="1467.40" ImpPagado="1467.40" ImpSaldoInsoluto="0" ObjetoImpDR="02"/>'
            .'<pago20:ImpuestosP><pago20:TrasladosP><pago20:TrasladoP BaseP="1265" ImpuestoP="002" TipoFactorP="Tasa" TasaOCuotaP="0.160000" ImporteP="202.40"/>'
            .'<pago20:TrasladoP BaseP="1000" ImpuestoP="003" TipoFactorP="Tasa" TasaOCuotaP="0.265000" ImporteP="265"/></pago20:TrasladosP></pago20:ImpuestosP>'
            .'</pago20:Pago></pago20:Pagos><tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" UUID="'.strtoupper((string) Str::uuid()).'"/></cfdi:Complemento></cfdi:Comprobante>';
        $cobro = $this->subir($pago);

        $this->assertSame('contabilizado', $cobro->estado, (string) $cobro->motivo);
        $a = $this->porAgrupador($cobro->poliza);
        $this->assertEquals([265.0, 0], $a['209.02']);
        $this->assertEquals([0, 265.0], $a['208.02']);
        $this->assertEqualsWithDelta(1000, (new PapelTrabajo($this->c))->totales(2026)[11]['ingresos_cobrados'], 0.01);
    }

    public function test_impuestos_locales_trasladados_y_retenidos(): void
    {
        // Hospedaje con 3% local y 5 al millar retenido por el cliente
        $cfdi = $this->subir($this->factura(['locTras' => 30, 'locRet' => 5]));

        $this->assertSame('contabilizado', $cfdi->estado, (string) $cfdi->motivo);
        $a = $this->porAgrupador($cfdi->poliza);
        $this->assertEquals([0, 30.0], $a['213.05']);
        $this->assertEquals([5.0, 0], $a['601.58']);
        $this->assertEquals([1185.0, 0], $a['102.01']);

        // Recibida en la que el contribuyente retuvo un impuesto local: lo debe enterar
        $gasto = $this->subir($this->factura(['emisor' => 'AAA010101AAA', 'receptor' => self::RFC, 'locRet' => 5]));
        $this->assertSame('contabilizado', $gasto->estado, (string) $gasto->motivo);
        $b = $this->porAgrupador($gasto->poliza);
        $this->assertEquals([0, 5.0], $b['213.05']);
        $this->assertEquals([0, 1155.0], $b['102.01']);
    }

    public function test_los_cfdi_subidos_antes_se_releen_del_xml(): void
    {
        $cfdi = $this->subir($this->factura(['ieps' => 265]));
        $cfdi->poliza->movimientos()->delete();
        $cfdi->poliza->delete();
        $viejo = array_diff_key($cfdi->impuestos, array_flip(['ieps', 'locales_trasladados', 'locales_retenidos']));
        $cfdi->update(['estado' => 'pendiente', 'poliza_id' => null, 'impuestos' => $viejo]);

        (new Contabilizador($this->c))->pendientes();

        $cfdi->refresh();
        $this->assertSame('contabilizado', $cfdi->estado);
        $this->assertEquals(265.0, $cfdi->impuestos['ieps']);
        $this->assertEquals([0, 265.0], $this->porAgrupador($cfdi->poliza)['208.02']);
    }
}
