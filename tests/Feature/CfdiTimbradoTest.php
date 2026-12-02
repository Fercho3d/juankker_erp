<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Factura;
use App\Models\Organization;
use App\Models\PacCuenta;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Support\Pac\ComprobanteCfdi;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CfdiTimbradoTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Organization $org;

    private Client $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.pac.driver' => 'fake']);
        $this->user = User::find(1);
        $this->org = $this->user->organization;
        $this->org->forceFill(['plan' => 'profesional', 'subscription_status' => 'active', 'subscription_ends_at' => null])->save();
        PacCuenta::where('organization_id', $this->org->id)->delete();
        $this->cliente = Client::create(['organization_id' => $this->org->id, 'tipo_persona' => 'moral', 'razon_social' => 'REFACCIONARIA DEL CENTRO',
            'rfc' => 'RCE010101AB1', 'regimen_fiscal' => '601', 'uso_cfdi' => 'G03', 'codigo_postal' => '20000', 'activo' => true,
            'email' => 'compras@refaccionaria.test', 'calle' => 'Madero', 'num_exterior' => '100', 'colonia' => 'Centro', 'ciudad' => 'Aguascalientes', 'estado' => 'Aguascalientes']);
    }

    private function cuenta(array $datos = []): PacCuenta
    {
        return PacCuenta::create($datos + ['organization_id' => $this->org->id, 'proveedor' => 'dinvbox', 'ambiente' => 'pruebas', 'modo' => 'txt',
            'rfc' => 'JUA010101AB1', 'razon_social' => 'JUANCKER PRUEBA', 'regimen_fiscal' => '612', 'codigo_postal' => '20256',
            'serie' => 'A', 'folio_siguiente' => 1, 'timbres_contratados' => 10, 'timbres_usados' => 0, 'vigencia_hasta' => now()->addYear(), 'activo' => true]);
    }

    private function datosFactura(array $extra = []): array
    {
        return $extra + ['client_id' => $this->cliente->id, 'uso_cfdi' => 'G03', 'forma_pago' => '03', 'metodo_pago' => 'PUE', 'conceptos' => [
            ['clave_prod_serv' => '15121501', 'cantidad' => 2, 'clave_unidad' => 'LTR', 'unidad' => 'litro', 'descripcion' => 'Aceite 5W30',
                'valor_unitario' => 100, 'objeto_imp' => '02', 'tasa_iva' => 0.16],
        ]];
    }

    private function venta(): Sale
    {
        $producto = Product::create(['organization_id' => $this->org->id, 'nombre' => 'Aceite 5W30', 'codigo' => uniqid(), 'unidad_medida' => 'litro',
            'tipo_producto' => 'simple', 'precio_venta' => 100, 'codigo_sat' => '15121501', 'activo' => true]);
        $variante = ProductVariant::create(['product_id' => $producto->id, 'sku' => uniqid(), 'precio_venta' => 100, 'stock_actual' => 10, 'activo' => true]);
        $venta = Sale::create(['organization_id' => $this->org->id, 'user_id' => $this->user->id, 'client_id' => $this->cliente->id, 'folio' => 'V-'.uniqid(),
            'estatus' => 'completada', 'subtotal' => 200, 'impuesto' => 32, 'total' => 232, 'metodo_pago' => 'efectivo']);
        SaleItem::create(['sale_id' => $venta->id, 'product_variant_id' => $variante->id, 'cantidad' => 2, 'precio_unitario' => 100,
            'importe' => 200, 'producto_nombre_snapshot' => 'Aceite 5W30']);

        return $venta;
    }

    public function test_sin_cuenta_con_el_pac_no_se_timbra(): void
    {
        $this->actingAs($this->user)->get(route('cfdi.index'))->assertOk()->assertSee(__('Activa tu facturación'))->assertSee(route('cfdi.activar'));
        $this->actingAs($this->user)->post(route('cfdi.store'), $this->datosFactura())->assertSessionHasErrors('pac');

        $this->assertSame(0, Factura::emitidasDe($this->org->id)->count());
    }

    public function test_con_la_cuenta_apagada_tampoco(): void
    {
        $this->cuenta(['activo' => false]);

        $this->actingAs($this->user)->post(route('cfdi.store'), $this->datosFactura())->assertSessionHasErrors('pac');
        $this->assertSame(0, Factura::emitidasDe($this->org->id)->count());
    }

    public function test_timbra_desde_una_venta_y_guarda_xml_pdf_y_consumo(): void
    {
        $cuenta = $this->cuenta();
        $venta = $this->venta();

        $this->actingAs($this->user)->get(route('sales.show', $venta))->assertSee(route('cfdi.create', ['venta' => $venta->id]));
        $this->actingAs($this->user)->get(route('cfdi.create', ['venta' => $venta->id]))->assertOk()->assertSee('Aceite 5W30')->assertSee('15121501')->assertSee('LTR');

        $this->actingAs($this->user)->post(route('cfdi.store'), $this->datosFactura(['sale_id' => $venta->id]))->assertRedirect();

        $factura = Factura::emitidasDe($this->org->id)->firstOrFail();
        $this->assertSame('timbrada', $factura->estatus_cfdi);
        $this->assertSame('A', $factura->serie);
        $this->assertSame('1', $factura->folio);
        $this->assertSame($venta->id, $factura->sale_id);
        $this->assertEquals(232.00, (float) $factura->total);
        Storage::disk('local')->assertExists($factura->xml_path);
        Storage::disk('local')->assertExists($factura->pdf_path);
        $xml = Storage::disk('local')->get($factura->xml_path);
        $this->assertStringContainsString('TimbreFiscalDigital', $xml);
        $this->assertStringContainsString('UUID="'.$factura->uuid.'"', $xml);
        $this->assertStringContainsString('Rfc="RCE010101AB1"', $xml);
        $this->assertSame(1, $cuenta->refresh()->timbres_usados);
        $this->assertSame(2, $cuenta->folio_siguiente);

        $this->actingAs($this->user)->get(route('sales.show', $venta))->assertSee(route('cfdi.show', $factura));
        $this->actingAs($this->user)->get(route('cfdi.descargar', [$factura, 'xml']))->assertOk();
    }

    public function test_avisa_al_80_y_al_95_por_ciento_una_sola_vez(): void
    {
        $cuenta = $this->cuenta(['timbres_contratados' => 20, 'timbres_usados' => 15]);

        $this->actingAs($this->user)->post(route('cfdi.store'), $this->datosFactura());
        $this->assertNotNull($cuenta->refresh()->alerta_80_at);  // 16/20 = 80%
        $this->assertNull($cuenta->alerta_95_at);

        $cuenta->update(['timbres_usados' => 18]);
        $this->actingAs($this->user)->post(route('cfdi.store'), $this->datosFactura());
        $this->assertNotNull($cuenta->refresh()->alerta_95_at); // 19/20 = 95%
    }

    public function test_paquete_agotado_o_vencido_bloquea(): void
    {
        $cuenta = $this->cuenta(['timbres_contratados' => 3, 'timbres_usados' => 3]);
        $this->actingAs($this->user)->post(route('cfdi.store'), $this->datosFactura())
            ->assertSessionHasErrors(['pac' => __('Se agotaron tus timbres. Contacta a soporte para contratar más.')]);

        $cuenta->update(['timbres_usados' => 0, 'vigencia_hasta' => now()->subDay()]);
        $this->actingAs($this->user)->post(route('cfdi.store'), $this->datosFactura())->assertSessionHasErrors('pac');
        $this->assertSame(0, Factura::emitidasDe($this->org->id)->count());
    }

    public function test_cancela_con_motivo_y_el_01_exige_folio_sustituto(): void
    {
        $this->cuenta();
        $this->actingAs($this->user)->post(route('cfdi.store'), $this->datosFactura());
        $factura = Factura::emitidasDe($this->org->id)->firstOrFail();

        $this->actingAs($this->user)->post(route('cfdi.cancelar', $factura), ['motivo' => '01'])->assertSessionHasErrors('folio_sustitucion');
        $this->actingAs($this->user)->post(route('cfdi.cancelar', $factura), ['motivo' => '02'])->assertSessionHasNoErrors();

        $factura->refresh();
        $this->assertSame('cancelada', $factura->estatus_cfdi);
        $this->assertSame('02', $factura->motivo_cancelacion);
        $this->assertNotNull($factura->cancelada_at);
        Storage::disk('local')->assertExists("cfdi/{$this->org->id}/{$factura->uuid}-acuse.xml");
    }

    public function test_otra_empresa_no_ve_ni_cancela_mis_facturas(): void
    {
        $this->cuenta();
        $this->actingAs($this->user)->post(route('cfdi.store'), $this->datosFactura());
        $factura = Factura::emitidasDe($this->org->id)->firstOrFail();
        $otra = Organization::create(['name' => 'Otra '.uniqid(), 'plan' => 'profesional', 'subscription_status' => 'active']);
        $ajeno = User::create(['name' => 'Ajeno', 'email' => uniqid().'@otra.test', 'password' => bcrypt('Secreta123'), 'organization_id' => $otra->id]);

        $this->actingAs($ajeno)->get(route('cfdi.show', $factura))->assertNotFound();
        $this->actingAs($ajeno)->get(route('cfdi.descargar', [$factura, 'xml']))->assertNotFound();
        $this->actingAs($ajeno)->get(route('cfdi.index'))->assertDontSee($factura->uuid);
        $this->actingAs($ajeno)->post(route('cfdi.store'), $this->datosFactura())->assertSessionHasErrors(); // cliente ajeno
    }

    public function test_el_comprobante_cuadra_totales_y_rechaza_datos_que_el_sat_no_aceptaria(): void
    {
        $cuenta = $this->cuenta();
        $receptor = ['rfc' => 'RCE010101AB1', 'nombre' => 'REFACCIONARIA DEL CENTRO', 'regimen' => '601', 'cp' => '20000', 'uso' => 'G03'];
        $cfdi = new ComprobanteCfdi($cuenta, $receptor, $this->datosFactura()['conceptos'], '03', 'PUE', 'A', '1');

        $this->assertEquals([200.00, 32.00, 232.00], [$cfdi->subtotal(), $cfdi->iva(), $cfdi->total()]);
        $this->assertStringContainsString('TotalImpuestosTrasladados="32.00"', $cfdi->xml());

        // Dos tasas: un traslado por cada una, no juntas en la de 0%
        $mixto = new ComprobanteCfdi($cuenta, $receptor, array_merge($this->datosFactura()['conceptos'], [['clave_prod_serv' => '81111500', 'cantidad' => 1,
            'clave_unidad' => 'E48', 'descripcion' => 'Servicio', 'valor_unitario' => 50, 'objeto_imp' => '02', 'tasa_iva' => 0.08]]), '03', 'PUE', 'A', '3');
        $this->assertStringContainsString('Base="200.00" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.160000" Importe="32.00"', $mixto->xml());
        $this->assertStringContainsString('Base="50.00" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.080000" Importe="4.00"', $mixto->xml());

        $this->expectException(ValidationException::class);
        new ComprobanteCfdi($cuenta, ['rfc' => 'NOVALIDO'] + $receptor, $this->datosFactura()['conceptos'], '03', 'PUE', 'A', '2');
    }

    public function test_superadmin_habilita_el_timbrado_sin_mostrar_las_llaves(): void
    {
        $admin = User::create(['name' => 'Super '.uniqid(), 'email' => uniqid().'@super.test', 'password' => bcrypt('Secreta123'),
            'organization_id' => $this->org->id, 'is_superadmin' => true]);
        $datos = ['proveedor' => 'dinvbox', 'ambiente' => 'pruebas', 'modo' => 'txt', 'rfc' => 'JUA010101AB1', 'razon_social' => 'JUANCKER PRUEBA',
            'regimen_fiscal' => '612', 'codigo_postal' => '20256', 'serie' => 'A', 'folio_siguiente' => 1, 'usuario' => 'usuario-pac',
            'secreto' => 'secreto-pac', 'timbres_contratados' => 3001, 'vigencia_hasta' => now()->addYear()->toDateString(), 'activo' => 1];

        $this->actingAs($admin)->put(route('superadmin.timbrado.update', $this->org), $datos)->assertSessionHasNoErrors();
        $cuenta = PacCuenta::where('organization_id', $this->org->id)->firstOrFail();
        $this->assertTrue($cuenta->activo);
        $this->assertSame('secreto-pac', $cuenta->secreto);
        $this->assertStringNotContainsString('secreto-pac', (string) \DB::table('pac_cuentas')->where('id', $cuenta->id)->value('secreto'));

        $this->actingAs($admin)->get(route('superadmin.timbrado', $this->org))->assertOk()->assertDontSee('secreto-pac')->assertDontSee('usuario-pac');
        $this->actingAs($admin)->post(route('superadmin.timbrado.probar', $this->org))->assertSessionHas('status');

        // Vacío deja el secreto que estaba; desmarcar apaga el timbrado
        $this->actingAs($admin)->put(route('superadmin.timbrado.update', $this->org), ['secreto' => '', 'activo' => null] + $datos)->assertSessionHasNoErrors();
        $this->assertSame('secreto-pac', $cuenta->refresh()->secreto);
        $this->assertFalse($cuenta->activo);
    }

    public function test_un_usuario_normal_no_entra_a_la_pantalla_de_superadmin(): void
    {
        $this->actingAs($this->user)->get(route('superadmin.timbrado', $this->org))->assertForbidden();
    }
}
