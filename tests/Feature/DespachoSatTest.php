<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\ReglaContable;
use App\Models\User;
use App\Support\Contable\Diot;
use App\Support\Contable\ImportadorCfdi;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use SimpleXMLElement;
use App\Support\Contable\ContabilidadElectronica;
use Tests\TestCase;
use ZipArchive;

/** Contabilidad electrónica (catálogo, balanza y pólizas 1.3) y papel de trabajo de la DIOT. */
class DespachoSatTest extends TestCase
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
    }

    private function subir(array $xmls): void
    {
        $archivos = array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("cfdi{$i}.xml", $x), $xmls, array_keys($xmls));
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => $archivos]);
    }

    /** Baja el ZIP y regresa [nombre del XML, XML]. */
    private function zip(string $url): array
    {
        $r = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/zip');
        $ruta = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($ruta, $r->getContent());
        $zip = new ZipArchive;
        $zip->open($ruta);
        [$nombre, $xml] = [$zip->getNameIndex(0), $zip->getFromIndex(0)];
        $zip->close();
        unlink($ruta);

        return [$nombre, new SimpleXMLElement($xml)];
    }

    /** Atributos (sin espacio de nombres) de un nodo hijo con prefijo. */
    private static function a(SimpleXMLElement $n): array
    {
        return array_map('strval', iterator_to_array($n->attributes()));
    }

    public function test_catalogo_lleva_todas_las_cuentas_con_agrupador_y_padre(): void
    {
        [$nombre, $xml] = $this->zip("/despacho/{$this->c->id}/sat/catalogo?mes=2026-11");

        $this->assertSame(self::RFC.'202611CT.xml', $nombre);
        $this->assertSame('http://www.sat.gob.mx/esquemas/ContabilidadE/1_3/CatalogoCuentas', $xml->getNamespaces()['catalogocuentas']);
        $this->assertSame(['1.3', self::RFC, '11', '2026'], [(string) $xml['Version'], (string) $xml['RFC'], (string) $xml['Mes'], (string) $xml['Anio']]);
        $ctas = $xml->children('catalogocuentas', true)->Ctas;
        $this->assertSame($this->c->cuentas()->count(), count($ctas));
        $banco = collect(iterator_to_array($ctas, false))->first(fn ($c) => self::a($c)['NumCta'] === '102-01');
        $this->assertSame(['102.01', '102', '2', 'D'], [self::a($banco)['CodAgrup'], self::a($banco)['SubCtaDe'], self::a($banco)['Nivel'], self::a($banco)['Natur']]);
        $this->assertArrayNotHasKey('SubCtaDe', self::a(collect(iterator_to_array($ctas, false))->first(fn ($c) => self::a($c)['NumCta'] === '102')));

        // Sin agrupador no sale
        $this->c->cuentas()->where('codigo', '601-84')->update(['codigo_agrupador' => null]);
        $this->get("/despacho/{$this->c->id}/sat/catalogo?mes=2026-11")->assertSessionHasErrors('ce');
    }

    public function test_balanza_normal_complementaria_y_de_cierre(): void
    {
        $this->subir([DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 5000, 'iva' => 800])]);

        [$nombre, $xml] = $this->zip("/despacho/{$this->c->id}/sat/balanza?mes=2026-11&envio=N");
        $this->assertSame(self::RFC.'202611BN.xml', $nombre);
        $this->assertSame('N', (string) $xml['TipoEnvio']);
        $ctas = collect(iterator_to_array($xml->children('BCE', true)->Ctas, false))->keyBy(fn ($c) => self::a($c)['NumCta']);
        $this->assertSame(['0.00', '5800.00', '0.00', '5800.00'], [self::a($ctas['102-01'])['SaldoIni'], self::a($ctas['102-01'])['Debe'],
            self::a($ctas['102-01'])['Haber'], self::a($ctas['102-01'])['SaldoFin']]);

        $this->get("/despacho/{$this->c->id}/sat/balanza?mes=2026-11&envio=C")->assertSessionHasErrors('fecha_mod');
        [$nombre, $xml] = $this->zip("/despacho/{$this->c->id}/sat/balanza?mes=2026-11&envio=C&fecha_mod=2026-12-20");
        $this->assertSame(self::RFC.'202611BC.xml', $nombre);
        $this->assertSame('2026-12-20', (string) $xml['FechaModBal']);

        $this->post("/despacho/{$this->c->id}/cierre", ['ejercicio' => 2026]);
        [, $xml] = $this->zip("/despacho/{$this->c->id}/sat/balanza?mes=2026-13&envio=N");
        $this->assertSame('13', (string) $xml['Mes']);
        $ctas = collect(iterator_to_array($xml->children('BCE', true)->Ctas, false))->keyBy(fn ($c) => self::a($c)['NumCta']);
        $this->assertSame('0.00', self::a($ctas['401-01'])['SaldoFin']);
        $this->assertSame('5000.00', self::a($ctas['305-01'])['SaldoFin']);
    }

    public function test_polizas_con_comprobante_nacional_y_numero_de_orden(): void
    {
        $uuid = 'ABCDEF12-3456-7890-ABCD-EF1234567890';
        $this->subir([DespachoContableTest::cfdi(['uuid' => $uuid])]);

        $this->get("/despacho/{$this->c->id}/sat/polizas?mes=2026-11&solicitud=AF")->assertSessionHasErrors('orden');
        [$nombre, $xml] = $this->zip("/despacho/{$this->c->id}/sat/polizas?mes=2026-11&solicitud=AF&orden=abc6912345/24");

        $this->assertSame(self::RFC.'202611PL.xml', $nombre);
        $this->assertSame(['AF', 'ABC6912345/24'], [(string) $xml['TipoSolicitud'], (string) $xml['NumOrden']]);
        $this->assertNull($xml['NumTramite']);
        $poliza = $xml->children('PLZ', true)->Poliza;
        $this->assertCount(1, $poliza);
        $this->assertSame('E-1', self::a($poliza)['NumUnIdenPol']);
        $this->assertSame('2026-11-15', self::a($poliza)['Fecha']);
        $comp = collect(iterator_to_array($poliza->children('PLZ', true)->Transaccion, false))->map(fn ($t) => $t->children('PLZ', true)->CompNal)->filter(fn ($n) => count($n))->first();
        $this->assertSame([$uuid, 'AAA010101AAA', '1160.00'], [self::a($comp)['UUID_CFDI'], self::a($comp)['RFC'], self::a($comp)['MontoTotal']]);

        [, $xml] = $this->zip("/despacho/{$this->c->id}/sat/polizas?mes=2026-11&solicitud=DE&tramite=DE123456789012");
        $this->assertSame('DE123456789012', (string) $xml['NumTramite']);
        $this->assertNull($xml['NumOrden']);
    }

    public function test_auxiliares_de_folios_y_de_cuentas(): void
    {
        $uuid = 'ABCDEF12-3456-7890-ABCD-EF1234567890';
        $this->subir([DespachoContableTest::cfdi(['uuid' => $uuid])]);
        $url = "/despacho/{$this->c->id}/sat/polizas?mes=2026-11&solicitud=DE&tramite=DE123456789012&archivo=";

        [$nombre, $xml] = $this->zip($url.'XF');
        $this->assertSame(self::RFC.'202611XF.xml', $nombre);
        $this->assertSame('http://www.sat.gob.mx/esquemas/ContabilidadE/1_3/AuxiliarFolios', $xml->getNamespaces()['RepAux']);
        $det = $xml->children('RepAux', true)->DetAuxFol;
        $this->assertSame(['E-1', '2026-11-15'], [self::a($det)['NumUnIdenPol'], self::a($det)['Fecha']]);
        $comp = self::a($det->children('RepAux', true)->ComprNal);
        $this->assertSame([$uuid, '1160.00', 'AAA010101AAA', '03'], [$comp['UUID_CFDI'], $comp['MontoTotal'], $comp['RFC'], $comp['MetPagoAux']]);

        [$nombre, $xml] = $this->zip($url.'XC');
        $this->assertSame(self::RFC.'202611XC.xml', $nombre);
        $ctas = collect(iterator_to_array($xml->children('AuxiliarCtas', true)->Cuenta, false))->keyBy(fn ($c) => self::a($c)['NumCta']);
        $this->assertSame(['0.00', '-1160.00'], [self::a($ctas['102-01'])['SaldoIni'], self::a($ctas['102-01'])['SaldoFin']]); // salió del banco
        $this->assertSame(['0.00', '1160.00'], [self::a($ctas['102-01']->children('AuxiliarCtas', true)->DetalleAux)['Debe'],
            self::a($ctas['102-01']->children('AuxiliarCtas', true)->DetalleAux)['Haber']]);
    }

    public function test_los_xml_pasan_el_xsd_oficial_y_uno_alterado_no(): void
    {
        $this->subir([DespachoContableTest::cfdi(['uuid' => 'ABCDEF12-3456-7890-ABCD-EF1234567890']),
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 5000, 'iva' => 800])]);
        $ce = new ContabilidadElectronica($this->c);
        $xmls = [
            'CT' => $ce->catalogo(2026, 11), 'BN' => $ce->balanza(2026, 11), 'BC' => $ce->balanza(2026, 11, 'C', '2026-12-20'),
            'PL' => $ce->polizas(2026, 11, 'AF', 'ABC6912345/24'), 'XF' => $ce->auxiliarFolios(2026, 11, 'DE', null, 'DE123456789012'),
            'XC' => $ce->auxiliarCuentas(2026, 11, 'CO', null, 'CO123456789012'),
        ];
        foreach ($xmls as $tipo => $xml) {
            $this->assertSame([], ContabilidadElectronica::validar($xml), $tipo);
        }

        // Un mes 14 o un código agrupador inventado no pasan
        $this->assertNotEmpty(ContabilidadElectronica::validar(str_replace('Mes="11"', 'Mes="14"', $xmls['BN'])));
        $this->assertNotEmpty(ContabilidadElectronica::validar(str_replace('CodAgrup="102.01"', 'CodAgrup="999.99"', $xmls['CT'])));
        $this->assertNotEmpty(ContabilidadElectronica::validar('<a>'));
    }

    public function test_desglose_de_iva_por_tasa(): void
    {
        $xml = '<?xml version="1.0"?><cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" SubTotal="1500" Descuento="100"><cfdi:Impuestos>'
            .'<cfdi:Traslados><cfdi:Traslado Base="500" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.160000" Importe="80"/>'
            .'<cfdi:Traslado Base="300" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.000000" Importe="0"/>'
            .'<cfdi:Traslado Base="200" Impuesto="002" TipoFactor="Exento"/></cfdi:Traslados>'
            .'<cfdi:Retenciones><cfdi:Retencion Impuesto="002" Importe="53.33"/></cfdi:Retenciones></cfdi:Impuestos></cfdi:Comprobante>';
        $d = ImportadorCfdi::desglose($xml);

        $this->assertSame([500.0, 80.0, 300.0, 200.0, 400.0, 53.33], [$d['base16'], $d['iva16'], $d['base0'], $d['exento'], $d['no_objeto'], $d['iva_retenido']]);
    }

    public function test_diot_por_proveedor_con_lo_pagado_en_el_mes(): void
    {
        ReglaContable::create(['organization_id' => $this->c->organization_id, 'contribuyente_id' => $this->c->id, 'direccion' => 'recibida',
            'rfc_tercero' => 'HOPE800101AB1', 'cuenta_contable_id' => $this->c->cuentas()->where('codigo', '601-34')->value('id')]);
        $ocho = str_replace('0.160000', '0.080000', DespachoContableTest::cfdi(['emisor' => 'OCHO010101AAA', 'nombreEmisor' => 'FRONTERA SA', 'subtotal' => 1000, 'iva' => 80]));

        $this->subir([
            DespachoContableTest::cfdi(['emisor' => 'HOPE800101AB1', 'nombreEmisor' => 'HONORARIOS PF', 'ivaRet' => 106.67, 'isrRet' => 100]),
            DespachoContableTest::cfdi(['metodo' => 'PPD', 'subtotal' => 2000, 'iva' => 320]),         // no cuenta: se paga en diciembre
            DespachoContableTest::cfdi(['tipo' => 'P', 'pago' => [2320, 320, '2026-12-05']]),
            DespachoContableTest::cfdi(['emisor' => 'XAXX010101000', 'nombreEmisor' => 'PUBLICO', 'subtotal' => 99.6, 'iva' => 15.94]),
            $ocho,
        ]);

        $diot = new Diot($this->c);
        $nov = $diot->del(2026, 11)->keyBy('rfc');
        $this->assertSame(['HOPE800101AB1', 'OCHO010101AAA', 'XAXX010101000'], $nov->keys()->sort()->values()->all());
        $this->assertSame(['04', '03', 1000, 160, 107], [$nov['HOPE800101AB1']['tercero'], $nov['HOPE800101AB1']['operacion'],
            $nov['HOPE800101AB1']['base16'], $nov['HOPE800101AB1']['iva16'], $nov['HOPE800101AB1']['iva_retenido']]);
        $this->assertSame([1000, 80, 0], [$nov['OCHO010101AAA']['base8'], $nov['OCHO010101AAA']['iva8'], $nov['OCHO010101AAA']['base16']]);
        $this->assertSame(['15', '87', 100, 16], [$nov['XAXX010101000']['tercero'], $nov['XAXX010101000']['operacion'],
            $nov['XAXX010101000']['base16'], $nov['XAXX010101000']['iva16']]);

        $dic = $diot->del(2026, 12)->keyBy('rfc');
        $this->assertSame([2000, 320], [$dic['AAA010101AAA']['base16'], $dic['AAA010101AAA']['iva16']]);

        $this->get("/despacho/{$this->c->id}?ver=sat&mes=2026-11")->assertOk()->assertSee('HOPE800101AB1')->assertSee('04 / 03');
        $csv = $this->get("/despacho/{$this->c->id}/sat/diot?mes=2026-11")->assertOk()->streamedContent();
        $this->assertStringContainsString('04,03,HOPE800101AB1,"HONORARIOS PF",1000,160', $csv);

        // TXT de carga batch (layout 2025): 54 campos, ceros vacíos, CRLF
        $txt = $this->get("/despacho/{$this->c->id}/sat/diot?mes=2026-11&formato=txt")->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="DIOT_'.self::RFC.'_2026_11.txt"')->getContent();
        $lineas = collect(explode("\r\n", rtrim($txt, "\r\n")))->map(fn ($l) => explode('|', $l))->keyBy(fn ($c) => $c[2]);
        $this->assertCount(3, $lineas);
        $this->assertSame([54], $lineas->map(fn ($c) => count($c))->unique()->values()->all());
        $campo = fn (string $rfc, int $n) => $lineas[$rfc][$n - 1];
        $this->assertSame(['04', '03', '1000', '160', '107', '01'], [$campo('HOPE800101AB1', 1), $campo('HOPE800101AB1', 2),
            $campo('HOPE800101AB1', 12), $campo('HOPE800101AB1', 22), $campo('HOPE800101AB1', 48), $campo('HOPE800101AB1', 54)]);
        $this->assertSame('', $campo('HOPE800101AB1', 8));
        $this->assertSame(['1000', '80', ''], [$campo('OCHO010101AAA', 8), $campo('OCHO010101AAA', 18), $campo('OCHO010101AAA', 12)]);
        $this->assertSame(['15', '87', '100', '16'], [$campo('XAXX010101000', 1), $campo('XAXX010101000', 2), $campo('XAXX010101000', 12), $campo('XAXX010101000', 22)]);
        $diot->del(2026, 11);
        $this->assertContains(__('Hay pagos a la tasa del 8%: el TXT los declara en la región fronteriza norte; si son de la frontera sur, corrígelos en la DIOT.'), $diot->avisos);

        // Antes de 2025 el layout era otro
        $this->get("/despacho/{$this->c->id}/sat/diot?mes=2024-11&formato=txt")->assertSessionHasErrors('diot');
    }

    public function test_diot_txt_resta_devoluciones_del_iva_y_deja_fuera_a_extranjeros(): void
    {
        $r = ['tercero' => '04', 'operacion' => '85', 'rfc' => 'AAA010101AAA', 'nombre' => 'X', 'comprobantes' => 2,
            'base16' => 1000, 'iva16' => 160, 'base8' => 0, 'iva8' => 0, 'base0' => 50, 'exento' => 30, 'no_objeto' => 20,
            'dev_base' => 100, 'dev_iva' => 16, 'iva_retenido' => 0, 'dev_base16' => 100, 'dev_iva16' => 16, 'dev_base8' => 0, 'dev_iva8' => 0];
        $txt = Diot::txt(collect([$r, ['tercero' => '05', 'rfc' => 'XEXX010101000'] + $r]));
        $c = explode('|', rtrim($txt));

        $this->assertSame(1, substr_count($txt, "\r\n"));
        $this->assertSame(['1000', '100', '144', '30', '50', '20'], [$c[11], $c[12], $c[21], $c[49], $c[50], $c[51]]);
    }
}
