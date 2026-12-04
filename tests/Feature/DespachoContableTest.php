<?php

namespace Tests\Feature;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\Poliza;
use App\Models\User;
use App\Support\Contable\Balanza;
use App\Support\Contable\CodigoAgrupador;
use App\Support\Contable\ExportadorContpaqi;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Contabilidad para despachos: de los XML a las pólizas, la balanza y el
 * archivo para CONTPAQi.
 */
class DespachoContableTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['clientes', 'despacho'],
            'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'),
            'organization_id' => $org->id, 'activo' => true]);
    }

    /** CFDI 4.0 mínimo con lo que lee el parser. */
    public static function cfdi(array $o = []): string
    {
        $o += ['tipo' => 'I', 'emisor' => 'AAA010101AAA', 'nombreEmisor' => 'PROVEEDOR SA', 'receptor' => self::RFC,
            'nombreReceptor' => 'CONTRIBUYENTE', 'subtotal' => 1000, 'iva' => 160, 'ivaRet' => 0, 'isrRet' => 0,
            'metodo' => 'PUE', 'uso' => 'G03', 'fecha' => '2026-11-15T10:00:00', 'uuid' => strtoupper((string) Str::uuid()), 'pago' => null];
        $total = $o['subtotal'] + $o['iva'] - $o['ivaRet'] - $o['isrRet'];
        $ret = $o['ivaRet'] || $o['isrRet'] ? '<cfdi:Retenciones>'
            .($o['isrRet'] ? '<cfdi:Retencion Impuesto="001" Importe="'.$o['isrRet'].'"/>' : '')
            .($o['ivaRet'] ? '<cfdi:Retencion Impuesto="002" Importe="'.$o['ivaRet'].'"/>' : '').'</cfdi:Retenciones>' : '';
        $tras = $o['iva'] ? '<cfdi:Traslados><cfdi:Traslado Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.160000" Importe="'.$o['iva'].'"/></cfdi:Traslados>' : '';
        $imp = $o['tipo'] === 'P' ? '' : '<cfdi:Impuestos>'.$ret.$tras.'</cfdi:Impuestos>';
        $pago = $o['pago'] ? '<pago20:Pagos xmlns:pago20="http://www.sat.gob.mx/Pagos20" Version="2.0"><pago20:Totales MontoTotalPagos="'.$o['pago'][0]
            .'" TotalTrasladosImpuestoIVA16="'.$o['pago'][1].'"/><pago20:Pago FechaPago="'.$o['pago'][2].'T12:00:00" MonedaP="MXN" Monto="'.$o['pago'][0].'"/></pago20:Pagos>' : '';

        return '<?xml version="1.0" encoding="UTF-8"?><cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" Version="4.0" Fecha="'.$o['fecha']
            .'" SubTotal="'.($o['tipo'] === 'P' ? 0 : $o['subtotal']).'" Total="'.($o['tipo'] === 'P' ? 0 : $total).'" Moneda="'.($o['tipo'] === 'P' ? 'XXX' : 'MXN')
            .'" TipoDeComprobante="'.$o['tipo'].'"'.($o['tipo'] === 'P' ? '' : ' MetodoPago="'.$o['metodo'].'" FormaPago="03"').'>'
            .'<cfdi:Emisor Rfc="'.$o['emisor'].'" Nombre="'.$o['nombreEmisor'].'" RegimenFiscal="601"/>'
            .'<cfdi:Receptor Rfc="'.$o['receptor'].'" Nombre="'.$o['nombreReceptor'].'" UsoCFDI="'.($o['tipo'] === 'P' ? 'CP01' : $o['uso']).'"/>'
            .'<cfdi:Conceptos><cfdi:Concepto Importe="'.$o['subtotal'].'"/></cfdi:Conceptos>'.$imp
            .'<cfdi:Complemento>'.$pago.'<tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" UUID="'.$o['uuid'].'"/></cfdi:Complemento>'
            .'</cfdi:Comprobante>';
    }

    private function alta(): Contribuyente
    {
        $this->actingAs($this->user)->post('/despacho', ['rfc' => strtolower(self::RFC), 'razon_social' => 'Cliente del despacho'])
            ->assertRedirect();

        return Contribuyente::where('organization_id', $this->user->organization_id)->where('rfc', self::RFC)->firstOrFail();
    }

    private function subir(Contribuyente $c, array $xmls)
    {
        $archivos = array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("cfdi{$i}.xml", $x), $xmls, array_keys($xmls));

        return $this->actingAs($this->user)->post("/despacho/{$c->id}/importar", ['archivos' => $archivos]);
    }

    /** @return array<string, array{0: float, 1: float}> código => [cargo, abono] */
    private function asiento(Poliza $p): array
    {
        return $p->movimientos->mapWithKeys(fn ($m) => [$m->cuenta->codigo => [(float) $m->cargo, (float) $m->abono]])->all();
    }

    public function test_el_alta_arranca_con_catalogo_ligado_al_codigo_agrupador(): void
    {
        $c = $this->alta();

        $this->assertGreaterThan(60, $c->cuentas()->count());
        foreach ($c->cuentas as $cuenta) {
            $this->assertTrue(CodigoAgrupador::existe($cuenta->codigo_agrupador), $cuenta->codigo);
        }
        $this->assertSame('A', $c->cuentas()->where('codigo', '208-01')->value('naturaleza'));
        $this->assertSame('D', $c->cuentas()->where('codigo', '402-01')->value('naturaleza'));

        $this->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Otra vez'])->assertSessionHasErrors('rfc');
    }

    public function test_factura_emitida_de_contado_va_a_bancos_e_iva_cobrado(): void
    {
        $c = $this->alta();
        $this->subir($c, [self::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'nombreReceptor' => 'CLIENTE UNO'])]);

        $cfdi = $c->cfdis()->firstOrFail();
        $this->assertSame('contabilizado', $cfdi->estado);
        $this->assertSame('I', $cfdi->poliza->tipo);
        $this->assertSame(['102-01' => [1160.0, 0.0], '401-01' => [0.0, 1000.0], '208-01' => [0.0, 160.0]], $this->asiento($cfdi->poliza));
    }

    public function test_gasto_a_credito_con_retenciones_abre_subcuenta_del_proveedor(): void
    {
        $c = $this->alta();
        $this->subir($c, [self::cfdi(['metodo' => 'PPD', 'ivaRet' => 106.67, 'isrRet' => 100])]);

        $p = $c->cfdis()->firstOrFail()->poliza;
        $this->assertSame('D', $p->tipo);
        $this->assertSame([
            '601-84' => [1000.0, 0.0], '119-01' => [160.0, 0.0], '216-04' => [0.0, 100.0],
            '216-10' => [0.0, 106.67], '201-01-0001' => [0.0, 953.33],
        ], $this->asiento($p));
        $this->assertSame('AAA010101AAA', $c->cuentas()->where('codigo', '201-01-0001')->value('rfc_tercero'));
    }

    public function test_el_complemento_de_pago_pasa_el_iva_a_pagado(): void
    {
        $c = $this->alta();
        $this->subir($c, [
            self::cfdi(['metodo' => 'PPD']),
            self::cfdi(['tipo' => 'P', 'pago' => [1160, 160, '2026-12-05']]),
        ]);

        $pago = $c->cfdis()->where('tipo_comprobante', 'P')->firstOrFail()->poliza;
        $this->assertSame('E', $pago->tipo);
        $this->assertSame('2026-12-05', $pago->fecha->toDateString());
        $this->assertSame(['201-01-0001' => [1160.0, 0.0], '102-01' => [0.0, 1160.0], '118-01' => [160.0, 0.0], '119-01' => [0.0, 160.0]], $this->asiento($pago));

        // Mismo proveedor, misma subcuenta
        $this->assertSame(1, $c->cuentas()->where('rfc_tercero', 'AAA010101AAA')->count());
    }

    public function test_lo_que_no_se_puede_decidir_queda_pendiente_y_la_regla_se_aprende(): void
    {
        $c = $this->alta();
        $sinIva = fn () => self::cfdi(['emisor' => self::RFC, 'receptor' => 'CCC010101CCC', 'nombreReceptor' => 'ESCUELA', 'iva' => 0]);
        $this->subir($c, [$sinIva()]);

        $cfdi = $c->cfdis()->firstOrFail();
        $this->assertSame('pendiente', $cfdi->estado);
        $this->assertStringContainsString('tasa 0%', $cfdi->motivo);

        $exentos = $c->cuentas()->where('codigo', '401-07')->firstOrFail();
        $this->post("/despacho/{$c->id}/cfdi/{$cfdi->id}/cuenta", ['cuenta_id' => $exentos->id, 'recordar' => 'tercero'])->assertRedirect();
        $this->assertSame(['102-01' => [1000.0, 0.0], '401-07' => [0.0, 1000.0]], $this->asiento($cfdi->fresh()->poliza));

        // La siguiente factura al mismo cliente ya sale sola
        $this->subir($c, [$sinIva()]);
        $this->assertSame(0, $c->cfdis()->where('estado', 'pendiente')->count());
    }

    public function test_salta_los_ajenos_y_los_repetidos_y_no_acepta_cuentas_de_mayor(): void
    {
        $c = $this->alta();
        $xml = self::cfdi();
        $this->subir($c, [$xml, $xml, self::cfdi(['emisor' => 'ZZZ010101ZZZ', 'receptor' => 'YYY010101YYY'])])
            ->assertSessionHas('status', fn ($s) => str_contains($s, '1 ya estaban') && str_contains($s, '1 no son de este RFC'));
        $this->assertSame(1, $c->cfdis()->count());

        $pendiente = CfdiContable::create(['organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'uuid' => (string) Str::uuid(),
            'direccion' => 'recibida', 'tipo_comprobante' => 'I', 'fecha' => '2026-11-20', 'rfc_emisor' => 'AAA010101AAA', 'rfc_receptor' => self::RFC,
            'uso_cfdi' => 'D01', 'subtotal' => 100, 'total' => 100]);
        $mayor = $c->cuentas()->where('codigo', '601')->firstOrFail();
        $this->post("/despacho/{$c->id}/cfdi/{$pendiente->id}/cuenta", ['cuenta_id' => $mayor->id])->assertSessionHasErrors('cuenta_id');

        // Ni una cuenta de otro de sus clientes
        $otro = Contribuyente::create(['organization_id' => $c->organization_id, 'rfc' => 'OTR010101AAA', 'razon_social' => 'Otro']);
        \App\Support\Contable\Catalogo::crearPlantilla($otro);
        $ajena = $otro->cuentas()->where('codigo', '601-84')->firstOrFail();
        $this->post("/despacho/{$c->id}/cfdi/{$pendiente->id}/cuenta", ['cuenta_id' => $ajena->id])->assertSessionHasErrors('cuenta_id');
        $this->assertSame('pendiente', $pendiente->fresh()->estado);
    }

    public function test_balanza_cuadra_y_suma_las_subcuentas(): void
    {
        $c = $this->alta();
        $this->subir($c, [
            self::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 5000, 'iva' => 800]),
            self::cfdi(['metodo' => 'PPD']),
        ]);

        $b = Balanza::del($c, 2026, 11)->keyBy(fn ($r) => $r->cuenta->codigo);
        $mayores = $b->filter(fn ($r) => $r->cuenta->padre_id === null);
        $this->assertEqualsWithDelta($mayores->sum('cargos'), $mayores->sum('abonos'), 0.001);
        $this->assertSame(5800.0, $b['102']->final);
        $this->assertSame(1160.0, $b['201']->final);   // acreedora, en positivo
        $this->assertSame(1160.0, $b['201-01']->final); // suma de las subcuentas de proveedores

        // En diciembre lo de noviembre es saldo inicial
        $dic = Balanza::del($c, 2026, 12)->keyBy(fn ($r) => $r->cuenta->codigo);
        $this->assertSame(5800.0, $dic['102-01']->inicial);
        $this->assertSame(0.0, $dic['102-01']->cargos);
    }

    public function test_archivo_para_contpaqi_respeta_las_columnas(): void
    {
        $c = $this->alta();
        $this->subir($c, [self::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'nombreReceptor' => 'CAFÉ Ñ'])]);

        $r = $this->get("/despacho/{$c->id}/exportar/contpaqi?mes=2026-11")->assertOk();
        $lineas = explode("\r\n", rtrim($r->getContent(), "\r\n"));
        $uuid = $c->cfdis()->value('uuid');

        $this->assertStringStartsWith('P  20261115    1', $lineas[0]);
        $this->assertSame('1', $lineas[0][25]);             // folio
        $this->assertSame('1 0', substr($lineas[0], 27, 3));
        $this->assertSame(' 11 0 0 ', substr($lineas[0], 140));
        $this->assertSame(mb_convert_encoding('Factura a CAFÉ Ñ', 'Windows-1252', 'UTF-8'), rtrim(substr($lineas[0], 40, 100)));

        $this->assertSame('M1 10201', substr($lineas[1], 0, 8));
        $this->assertSame('BBB010101BBB', rtrim(substr($lineas[1], 34, 31)));
        $this->assertSame('0', $lineas[1][65]);              // cargo
        $this->assertSame('1160.00', rtrim(substr($lineas[1], 67, 21)));
        $this->assertSame('0.0', substr($lineas[1], 99, 3));
        $this->assertSame(226, strlen($lineas[1]));
        $this->assertSame('AD '.$uuid, $lineas[2]);
        $this->assertSame('1', $lineas[3][65]);              // abono a ingresos
        $this->assertCount(7, $lineas);                      // P + 3 × (M1 + AD)

        $this->get("/despacho/{$c->id}/exportar/contpaqi?mes=2026-01")->assertNotFound();
    }

    public function test_borrar_la_poliza_regresa_el_cfdi_a_pendientes(): void
    {
        $c = $this->alta();
        $this->subir($c, [self::cfdi()]);
        $cfdi = $c->cfdis()->firstOrFail();

        $this->delete("/despacho/{$c->id}/polizas/{$cfdi->poliza_id}")->assertRedirect();
        $this->assertSame('pendiente', $cfdi->fresh()->estado);
        $this->assertSame(0, $c->polizas()->count());
    }

    public function test_importa_un_catalogo_exportado(): void
    {
        $c = $this->alta();
        $this->post("/despacho/{$c->id}/catalogo", ['texto' => "Código,Nombre,Agrupador,Padre\n10201000,Bancos,102.01,\n10201001,Banamex 1234,102.01,10201000\n601-84,Otros gastos (renombrada),601.84,\n999,Mala,999.99,"])
            ->assertSessionHasErrors('catalogo');

        $banamex = $c->cuentas()->where('codigo', '10201001')->firstOrFail();
        $this->assertSame(2, $banamex->nivel);
        $this->assertFalse($c->cuentas()->where('codigo', '10201000')->value('afectable'));
        $this->assertSame('Otros gastos (renombrada)', $c->cuentas()->where('codigo', '601-84')->value('nombre'));
    }

    public function test_un_despacho_sin_crm_empieza_en_sus_clientes(): void
    {
        $this->assertSame(route('despacho.index'), $this->user->inicio());
    }

    public function test_sin_el_modulo_en_el_plan_no_entra(): void
    {
        $org = Organization::create(['name' => 'Sin despacho '.uniqid(), 'plan' => 'profesional', 'subscription_status' => 'active']);
        $u = User::create(['name' => 'X', 'email' => uniqid().'@x.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);

        $this->assertFalse($org->allowsModule('despacho'));
        $this->actingAs($u)->get('/despacho')->assertRedirect(route('pricing'));
    }

    public function test_texto_contpaqi_numera_folios_de_dos_digitos(): void
    {
        $c = $this->alta();
        $p = Poliza::create(['organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'tipo' => 'D', 'numero' => 12,
            'fecha' => '2026-11-30', 'ejercicio' => 2026, 'periodo' => 11, 'concepto' => 'Ajuste']);

        $linea = explode("\r\n", ExportadorContpaqi::texto(collect([$p->load('movimientos')])))[0];
        $this->assertSame('3        12 1 0', substr($linea, 15, 15));
    }
}
