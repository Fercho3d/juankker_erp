<?php

namespace Tests\Feature;

use App\Models\Factura;
use App\Models\PacCuenta;
use App\Models\User;
use App\Support\Pac\ComprobanteCfdi;
use App\Support\Pac\ConsultaSat;
use App\Support\Pac\DinvboxPac;
use App\Support\Pac\LayoutDinvbox;
use App\Support\Pac\PacError;
use App\Support\Pac\Timbrado;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** El driver de Dinvbox sin salir a la red: se sustituye sólo la llamada SOAP. */
class DinvboxPacTest extends TestCase
{
    use DatabaseTransactions;

    private const UUID = 'ABCD1234-0000-4000-8000-0000000000AA';

    /** @var array<int, array{metodo:string,peticion:array,endpoint:string}> */
    public array $llamadas = [];

    private function pac(object $respuesta): DinvboxPac
    {
        $prueba = $this;

        return new class($respuesta, $prueba) extends DinvboxPac
        {
            public function __construct(private object $respuesta, private object $prueba)
            {
            }

            protected function soap(string $metodo, array $peticion, string $endpoint, array $opciones): object
            {
                $this->prueba->llamadas[] = compact('metodo', 'peticion', 'endpoint');
                if ($this->respuesta instanceof \Throwable) {
                    throw $this->respuesta;
                }

                return $this->respuesta;
            }
        };
    }

    private function cuenta(array $datos = []): PacCuenta
    {
        return new PacCuenta($datos + ['organization_id' => User::find(1)->organization_id, 'proveedor' => 'dinvbox', 'ambiente' => 'pruebas', 'modo' => 'txt',
            'rfc' => 'JUA010101AB1', 'razon_social' => 'JUANCKER PRUEBA', 'regimen_fiscal' => '612', 'codigo_postal' => '20256',
            'serie' => 'A', 'folio_siguiente' => 7, 'timbres_contratados' => 10, 'vigencia_hasta' => now()->addYear(), 'activo' => true]);
    }

    private function cfdi(PacCuenta $cuenta): ComprobanteCfdi
    {
        return new ComprobanteCfdi($cuenta, ['rfc' => 'RCE010101AB1', 'nombre' => 'REFACCIONARIA DEL CENTRO', 'regimen' => '601', 'cp' => '20000', 'uso' => 'G03'], [
            ['clave_prod_serv' => '15121501', 'cantidad' => 2, 'clave_unidad' => 'LTR', 'unidad' => 'litro', 'descripcion' => 'Aceite 5W30', 'valor_unitario' => 100, 'objeto_imp' => '02', 'tasa_iva' => 0.16],
            ['clave_prod_serv' => '81111500', 'cantidad' => 1, 'clave_unidad' => 'E48', 'descripcion' => 'Servicio', 'valor_unitario' => 50, 'objeto_imp' => '02', 'tasa_iva' => 0.08],
        ], '03', 'PUE', 'A', '7');
    }

    private function xmlTimbrado(): string
    {
        return '<?xml version="1.0"?><cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" Total="236.00"><cfdi:Complemento>'
            .'<tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" UUID="'.strtolower(self::UUID).'" FechaTimbrado="2026-12-01T10:00:00"'
            .' SelloSAT="SELLOSAT==" NoCertificadoSAT="30001000000500003456"/></cfdi:Complemento></cfdi:Comprobante>';
    }

    public function test_el_layout_trae_secciones_totales_y_un_traslado_por_tasa(): void
    {
        $layout = LayoutDinvbox::de($this->cfdi($this->cuenta()));

        foreach (["[ComprobanteFiscalDigital]\nVersion=4.0\nSerie=A\nFolio=7\n", "NoCertificado=\n", "SubTotal=250.00\n", "Total=286.00\n",
            "LugarExpedicion=20256\n", "[Emisor]\nRfc=JUA010101AB1\n", "RegimenFiscal=612\n", "[Receptor]\nRfc=RCE010101AB1\nUsoCFDI=G03\n",
            "DomicilioFiscalReceptor=20000\n", "[Concepto#1]\nClaveProdServ=15121501\nCantidad=2\nClaveUnidad=LTR\nUnidad=LITRO\n",
            "Impuestos.Traslados.TasaOCuota=[0.160000]\nImpuestos.Traslados.Importe=[32.00]\n", "[Concepto#2]\n",
            "[Traslados]\nBase=[200.00,50.00]\n", "TasaOCuota=[0.160000,0.080000]\nTotalImpuestosTrasladados=36.00\nImporte=[32.00,4.00]\n"] as $esperado) {
            $this->assertStringContainsString($esperado, $layout);
        }
    }

    public function test_timbra_en_pruebas_con_la_cuenta_demo_y_lee_el_timbre(): void
    {
        $r = $this->pac((object) ['xml' => base64_encode($this->xmlTimbrado())])->timbrar($this->cuenta(), $this->cfdi($this->cuenta()));

        $llamada = $this->llamadas[0];
        $this->assertSame('requestTimbrarCFDI', $llamada['metodo']);
        $this->assertSame(config('services.pac.dinvbox.pruebas'), $llamada['endpoint']);
        $this->assertSame(config('services.pac.dinvbox.demo.rfc'), $llamada['peticion']['emisorRFC']);
        $this->assertStringContainsString('[ComprobanteFiscalDigital]', base64_decode($llamada['peticion']['text2CFDI']));
        $this->assertSame([self::UUID, 'SELLOSAT==', '30001000000500003456'], [$r->uuid, $r->selloSat, $r->noCertificadoSat]);
    }

    public function test_en_produccion_usa_las_credenciales_de_la_empresa(): void
    {
        $cuenta = $this->cuenta(['ambiente' => 'produccion', 'usuario' => 'usuario-real', 'secreto' => 'clave-real']);
        $this->pac((object) ['xml' => base64_encode($this->xmlTimbrado())])->timbrar($cuenta, $this->cfdi($cuenta));

        $this->assertSame(config('services.pac.dinvbox.produccion'), $this->llamadas[0]['endpoint']);
        $this->assertSame(['JUA010101AB1', 'usuario-real', 'clave-real'],
            [$this->llamadas[0]['peticion']['emisorRFC'], $this->llamadas[0]['peticion']['UserID'], $this->llamadas[0]['peticion']['UserPass']]);
    }

    public function test_sin_credenciales_en_produccion_o_en_modo_xml_no_llama_al_pac(): void
    {
        foreach ([$this->cuenta(['ambiente' => 'produccion']), $this->cuenta(['modo' => 'xml'])] as $cuenta) {
            try {
                $this->pac((object) [])->timbrar($cuenta, $this->cfdi($cuenta));
                $this->fail('Debió rechazar');
            } catch (PacError) {
            }
        }
        $this->assertSame([], $this->llamadas);
    }

    public function test_cancelar_arma_la_peticion_y_queda_pendiente_del_receptor(): void
    {
        $r = $this->pac((object) ['Code' => 'GT11', 'Message' => 'El receptor debe autorizar la cancelación.'])
            ->cancelar($this->cuenta(), self::UUID, 'RCE010101AB1', 236.0, '02');

        $this->assertSame(['Motivo', 'uuid', 'emisorRFC', 'UserID', 'UserPass'], array_keys($this->llamadas[0]['peticion']));
        $this->assertSame(strtolower(self::UUID), $this->llamadas[0]['peticion']['uuid']);
        $this->assertSame('cancelacion_pendiente', $r->estatus);
        $this->assertStringContainsString('GT11', $r->acuse);

        $this->pac((object) [])->cancelar($this->cuenta(), self::UUID, 'RCE010101AB1', 236.0, '01', 'FFFF0000-0000-4000-8000-0000000000BB');
        $this->assertSame('ffff0000-0000-4000-8000-0000000000bb', $this->llamadas[1]['peticion']['FolioSustitucion']);
    }

    public function test_el_402_es_una_cancelacion_ya_en_curso_no_un_error(): void
    {
        $r = $this->pac(new PacError('El PAC respondió: [402] En cola', 402))->cancelar($this->cuenta(), self::UUID, 'RCE010101AB1', 236.0, '02');

        $this->assertSame('cancelacion_pendiente', $r->estatus);
    }

    public function test_la_cancelacion_pendiente_se_confirma_con_el_sat(): void
    {
        Storage::fake('local');
        config(['services.pac.driver' => null]);
        $cuenta = $this->cuenta();
        $cuenta->save();
        $this->app->instance(DinvboxPac::class, $this->pac((object) ['Code' => 'GT11', 'Message' => 'El receptor debe autorizar']));
        $this->app->instance(ConsultaSat::class, new class extends ConsultaSat
        {
            public function estado(string $rfcEmisor, string $rfcReceptor, float $total, string $uuid): string
            {
                return 'Cancelado';
            }
        });
        $factura = Factura::create(['organization_id' => $cuenta->organization_id, 'origen' => 'erp', 'uuid' => self::UUID, 'estatus_cfdi' => 'timbrada',
            'tipo_factura' => 'emitida', 'tipo_comprobante' => 'I', 'fecha_emision' => now(), 'año' => now()->year, 'mes' => now()->month, 'rfc_emisor' => 'JUA010101AB1',
            'nombre_emisor' => 'JUANCKER PRUEBA', 'nombre_receptor' => 'REFACCIONARIA DEL CENTRO',
            'rfc_receptor' => 'RCE010101AB1', 'total' => 236, 'subtotal' => 200, 'user_id' => 1]);

        app(Timbrado::class)->cancelar($factura, '02');
        $this->assertSame('cancelacion_pendiente', $factura->refresh()->estatus_cfdi);
        $this->assertNull($factura->cancelada_at);

        $this->artisan('cfdi:revisar-cancelaciones')->assertSuccessful();
        $this->assertSame('cancelada', $factura->refresh()->estatus_cfdi);
        $this->assertNotNull($factura->cancelada_at);
    }
}
