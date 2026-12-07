<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\Poliza;
use App\Models\User;
use App\Support\Contable\PapelTrabajo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Pólizas de nómina desde los recibos (CFDI tipo N) que emitió el patrón. */
class DespachoNominaTest extends TestCase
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
        $this->actingAs($user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Patrón']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
    }

    /**
     * Recibo de nómina 1.2 (CFDI 4.0).
     *
     * @param  array<string, array{0: float, 1: float}>  $percepciones  tipo => [gravado, exento]
     * @param  array<string, float>  $deducciones  tipo => importe
     * @param  array<string, float>  $otros  tipo => importe
     */
    public static function recibo(array $percepciones, array $deducciones, array $otros = [], array $o = []): string
    {
        $o += ['emisor' => self::RFC, 'receptor' => 'PEPJ800101AB1', 'nombre' => 'JUAN PEREZ', 'pago' => '2026-11-15', 'del' => '2026-11-01',
            'al' => '2026-11-15', 'regimen' => '02', 'tipo' => 'O', 'dias' => 15, 'contrato' => '01'];
        $tp = array_sum(array_map(fn ($p) => $p[0] + $p[1], $percepciones));
        $td = array_sum($deducciones);
        $to = array_sum($otros);
        $p = implode('', array_map(fn ($t, $v) => '<nomina12:Percepcion TipoPercepcion="'.$t.'" Clave="'.$t.'" Concepto="P'.$t.'" ImporteGravado="'.$v[0].'" ImporteExento="'.$v[1].'"/>', array_keys($percepciones), $percepciones));
        $d = implode('', array_map(fn ($t, $v) => '<nomina12:Deduccion TipoDeduccion="'.$t.'" Clave="'.$t.'" Concepto="D'.$t.'" Importe="'.$v.'"/>', array_keys($deducciones), $deducciones));
        $x = implode('', array_map(fn ($t, $v) => '<nomina12:OtroPago TipoOtroPago="'.$t.'" Clave="'.$t.'" Concepto="O'.$t.'" Importe="'.$v.'">'
            .($t === '002' ? '<nomina12:SubsidioAlEmpleo SubsidioCausado="'.$v.'"/>' : '').'</nomina12:OtroPago>', array_keys($otros), $otros));

        return '<?xml version="1.0" encoding="UTF-8"?><cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" xmlns:nomina12="http://www.sat.gob.mx/nomina12" Version="4.0" Fecha="'.$o['pago'].'T10:00:00"'
            .' SubTotal="'.($tp + $to).'" Descuento="'.$td.'" Total="'.($tp + $to - $td).'" Moneda="MXN" TipoDeComprobante="N" MetodoPago="PUE">'
            .'<cfdi:Emisor Rfc="'.$o['emisor'].'" Nombre="PATRON" RegimenFiscal="612"/><cfdi:Receptor Rfc="'.$o['receptor'].'" Nombre="'.$o['nombre'].'" UsoCFDI="CN01"/>'
            .'<cfdi:Conceptos><cfdi:Concepto Importe="'.($tp + $to).'" Descuento="'.$td.'"/></cfdi:Conceptos><cfdi:Complemento>'
            .'<nomina12:Nomina Version="1.2" TipoNomina="'.$o['tipo'].'" FechaPago="'.$o['pago'].'" FechaInicialPago="'.$o['del'].'" FechaFinalPago="'.$o['al'].'" NumDiasPagados="'.$o['dias'].'"'
            .' TotalPercepciones="'.$tp.'" TotalDeducciones="'.$td.'" TotalOtrosPagos="'.$to.'"><nomina12:Receptor Curp="XEXX010101HNEXXXA4" TipoContrato="'.$o['contrato'].'" TipoRegimen="'.$o['regimen'].'" NumEmpleado="1" PeriodicidadPago="04" ClaveEntFed="AGU"/>'
            .($p ? '<nomina12:Percepciones>'.$p.'</nomina12:Percepciones>' : '').($d ? '<nomina12:Deducciones>'.$d.'</nomina12:Deducciones>' : '')
            .($x ? '<nomina12:OtrosPagos>'.$x.'</nomina12:OtrosPagos>' : '').'</nomina12:Nomina>'
            .'<tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" UUID="'.strtoupper((string) Str::uuid()).'"/></cfdi:Complemento></cfdi:Comprobante>';
    }

    private function subir(array $xmls)
    {
        return $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("n$i.xml", $x), $xmls, array_keys($xmls))]);
    }

    private function lineas(Poliza $p): array
    {
        return $p->movimientos()->with('cuenta')->orderBy('orden')->get()->map(fn ($m) => [$m->cuenta->codigo, (float) $m->cargo, (float) $m->abono])->all();
    }

    public function test_una_poliza_por_periodo_con_cada_recibo(): void
    {
        $this->subir([
            // Sueldo 7,000, prima vacacional 200 gravada + 300 exenta, subsidio 50; IMSS 175, ISR 600, INFONAVIT 400
            self::recibo(['001' => [7000, 0], '021' => [200, 300]], ['001' => 175, '002' => 600, '010' => 400], ['002' => 50]),
            self::recibo(['001' => [5000, 0]], ['001' => 125, '002' => 300], [], ['receptor' => 'LOMA850202CD2', 'nombre' => 'ANA LOPEZ']),
            self::recibo(['046' => [3000, 0]], ['002' => 150], [], ['receptor' => 'GOMR900303EF3', 'pago' => '2026-11-30', 'del' => '2026-11-16', 'al' => '2026-11-30', 'regimen' => '09']),
            // Recibo que le pagaron a este RFC (es el trabajador): no lleva póliza
            self::recibo(['001' => [1000, 0]], [], [], ['emisor' => 'EMP010101AB1', 'receptor' => self::RFC]),
        ])->assertSessionHasNoErrors();

        $polizas = $this->c->polizas()->where('origen', 'nomina')->orderBy('fecha')->get();
        $this->assertCount(2, $polizas);
        $quincena = $polizas[0];
        $this->assertSame(['E', '2026-11-15'], [$quincena->tipo, $quincena->fecha->toDateString()]);
        $this->assertStringContainsString('01/11/2026', $quincena->concepto);
        $this->assertSame([
            ['601-01', 7000.0, 0.0], ['601-07', 500.0, 0.0], ['113-06', 50.0, 0.0], ['216-11', 0.0, 175.0], ['216-01', 0.0, 600.0], ['211-03', 0.0, 400.0], ['102-01', 0.0, 6375.0],
            ['601-01', 5000.0, 0.0], ['216-11', 0.0, 125.0], ['216-01', 0.0, 300.0], ['102-01', 0.0, 4575.0],
        ], $this->lineas($quincena));
        $this->assertSame(2, $quincena->cfdis()->count());
        $this->assertSame(['Prima vacacional', '211'], [$this->c->cuentas()->where('codigo', '601-07')->value('nombre'), $this->c->cuentas()->where('codigo', '211-03')->first()->padre->codigo]);

        // Asimilados: el ISR va a 216.02
        $this->assertContains(['216-02', 0.0, 150.0], $this->lineas($polizas[1]));
        $this->assertSame('ignorado', $this->c->cfdis()->where('direccion', 'recibida')->value('estado'));

        // Papel de trabajo: deducible lo gravado y el 47% de lo exento; el ISR retenido por sueldos aparte
        $t = (new PapelTrabajo($this->c->fresh()))->totales(2026)[11];
        $this->assertEquals([15341.0, 159.0, 1050.0], [round($t['gastos_pagados'], 2), round($t['no_deducibles'], 2), $t['isr_retenido_salarios']]);
    }

    public function test_recibos_apartados_se_contabilizan_con_el_boton_y_borrar_la_poliza_los_regresa(): void
    {
        $this->subir([self::recibo(['001' => [4000, 0]], ['002' => 200])]);
        $this->c->cfdis()->update(['estado' => 'ignorado', 'poliza_id' => null]);
        Poliza::where('contribuyente_id', $this->c->id)->where('origen', 'nomina')->delete();

        $this->get("/despacho/{$this->c->id}?mes=2026-11")->assertSee(__('Contabilizar 1 recibo de nómina'));
        $this->post("/despacho/{$this->c->id}/nomina")->assertSessionHasNoErrors();
        $poliza = $this->c->polizas()->where('origen', 'nomina')->sole();
        $this->assertSame('contabilizado', $this->c->cfdis()->value('estado'));

        $this->delete("/despacho/{$this->c->id}/polizas/{$poliza->id}");
        $this->assertSame('pendiente', $this->c->cfdis()->value('estado'));
    }

    public function test_recibo_que_no_cuadra_queda_pendiente(): void
    {
        $xml = str_replace('Total="3800"', 'Total="3900"', self::recibo(['001' => [4000, 0]], ['002' => 200]));
        $this->subir([$xml]);
        $cfdi = $this->c->cfdis()->sole();
        $this->assertSame('pendiente', $cfdi->estado);
        $this->assertStringContainsString('no dan el total', $cfdi->motivo);
    }
}
