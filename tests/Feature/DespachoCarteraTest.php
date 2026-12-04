<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\DocumentoRelacionado;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\Cartera;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Cuentas por cobrar y por pagar factura por factura, con complementos de pago y notas de crédito. */
class DespachoCarteraTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private const CLIENTE = 'BBB010101BBB';

    private Contribuyente $c;

    private string $a;

    private string $b;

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

        [$this->a, $this->b] = [strtoupper((string) Str::uuid()), strtoupper((string) Str::uuid())];
        $venta = ['emisor' => self::RFC, 'receptor' => self::CLIENTE, 'nombreReceptor' => 'CLIENTE SA', 'metodo' => 'PPD'];
        $this->subir([
            DespachoContableTest::cfdi($venta + ['uuid' => $this->a, 'subtotal' => 10000, 'iva' => 1600, 'fecha' => '2026-08-15T10:00:00']),
            DespachoContableTest::cfdi($venta + ['uuid' => $this->b, 'subtotal' => 5000, 'iva' => 800, 'fecha' => '2026-11-10T10:00:00']),
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => self::CLIENTE, 'subtotal' => 1000, 'iva' => 160]), // PUE: pagada
            self::pago($this->a, 5800, 800, '2026-10-01', 1, 11600),
            self::pago(strtoupper((string) Str::uuid()), 116, 16, '2026-11-20', 1, 116),                                // factura que no está
            self::nota($this->b, 1000, 160),
            DespachoContableTest::cfdi(['subtotal' => 2000, 'iva' => 320, 'metodo' => 'PPD', 'fecha' => '2026-11-05T10:00:00']), // proveedor
        ]);
    }

    private function subir(array $xmls): void
    {
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
    }

    /** Complemento de pago 2.0 con un documento relacionado. */
    public static function pago(string $factura, float $monto, float $iva, string $fecha, int $parcialidad, float $saldoAnterior): string
    {
        $xml = DespachoContableTest::cfdi(['tipo' => 'P', 'emisor' => self::RFC, 'receptor' => self::CLIENTE, 'nombreReceptor' => 'CLIENTE SA', 'pago' => [$monto, $iva, $fecha]]);

        return str_replace('Monto="'.$monto.'"/>', 'Monto="'.$monto.'"><pago20:DoctoRelacionado IdDocumento="'.strtolower($factura).'" MonedaDR="MXN" EquivalenciaDR="1" NumParcialidad="'.$parcialidad
            .'" ImpSaldoAnt="'.$saldoAnterior.'" ImpPagado="'.$monto.'" ImpSaldoInsoluto="'.($saldoAnterior - $monto).'" ObjetoImpDR="02"/></pago20:Pago>', $xml);
    }

    /** Nota de crédito (tipo E, relación 01) por las facturas dadas. */
    public static function nota(string|array $facturas, float $subtotal, float $iva): string
    {
        $rel = implode('', array_map(fn ($u) => '<cfdi:CfdiRelacionado UUID="'.$u.'"/>', (array) $facturas));
        $xml = DespachoContableTest::cfdi(['tipo' => 'E', 'emisor' => self::RFC, 'receptor' => self::CLIENTE, 'nombreReceptor' => 'CLIENTE SA',
            'subtotal' => $subtotal, 'iva' => $iva, 'metodo' => 'PPD', 'fecha' => '2026-11-25T10:00:00']);

        return str_replace('<cfdi:Emisor', '<cfdi:CfdiRelacionados TipoRelacion="01">'.$rel.'</cfdi:CfdiRelacionados><cfdi:Emisor', $xml);
    }

    public function test_saldo_por_factura_y_antiguedad(): void
    {
        $cartera = new Cartera($this->c);
        $k = $cartera->al('clientes', 2026, 11);

        $docs = $k['terceros']->sole()['documentos']->keyBy(fn ($d) => $d['cfdi']->uuid);
        $this->assertSame([5800.0, 5800.0, 1, '90+'], [$docs[$this->a]['pagado'], $docs[$this->a]['saldo'], $docs[$this->a]['parcialidades'], $docs[$this->a]['tramo']]);
        $this->assertSame([1160.0, 4640.0, '0-30'], [$docs[$this->b]['notas'], $docs[$this->b]['saldo'], $docs[$this->b]['tramo']]);
        $this->assertSame(['0-30' => 4640.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 5800.0], $k['tramos']);
        // La contabilidad también trae el cobro de la factura que no está aquí
        $this->assertSame([10440.0, 10324.0], [$k['total'], $k['contable']]);
        $this->assertCount(1, $cartera->avisos);

        // Al cierre de septiembre: el pago de octubre todavía no cuenta y la B no existe
        $sep = $cartera->al('clientes', 2026, 9);
        $this->assertSame(['31-60' => 11600.0, 'total' => 11600.0], ['31-60' => $sep['tramos']['31-60'], 'total' => $sep['total']]);

        $this->assertSame(2320.0, $cartera->al('proveedores', 2026, 11)['total']);
    }

    public function test_pagos_que_entraron_antes_se_leen_y_la_pantalla_y_el_excel(): void
    {
        // Como si los CFDI se hubieran subido antes de existir la cartera
        DocumentoRelacionado::where('contribuyente_id', $this->c->id)->delete();
        $this->c->cfdis()->update(['relacionados_leidos' => false]);
        $this->assertSame(10440.0, (new Cartera($this->c))->al('clientes', 2026, 11)['total']);

        $this->get("/despacho/{$this->c->id}?ver=reportes&reporte=cartera&mes=2026-11")->assertOk()
            ->assertSee('CLIENTE SA')->assertSee('10,440.00')->assertSee(__('Saldo de clientes en la contabilidad'));
        $csv = $this->get("/despacho/{$this->c->id}/exportar/reporte?reporte=cartera&lado=clientes&mes=2026-11")->assertOk()->streamedContent();
        $this->assertStringContainsString($this->a, $csv);
        $this->assertStringContainsString('5800,5800,107,90+', $csv);
    }

    public function test_nota_con_varias_facturas_se_aplica_a_la_mas_antigua(): void
    {
        $this->subir([self::nota([$this->b, $this->a], 6000, 960)]); // 6,960 entre las dos
        $docs = (new Cartera($this->c))->al('clientes', 2026, 11)['terceros']->sole()['documentos']->keyBy(fn ($d) => $d['cfdi']->uuid);

        // A (agosto) tenía 5,800: se salda; el resto, 1,160, va a la B (que ya tenía otra nota de 1,160)
        $this->assertFalse($docs->has($this->a));
        $this->assertSame([2320.0, 3480.0], [$docs[$this->b]['notas'], $docs[$this->b]['saldo']]);
    }
}
