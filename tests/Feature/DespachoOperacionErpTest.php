<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Factura;
use App\Models\Organization;
use App\Models\Poliza;
use App\Models\Sale;
use App\Models\User;
use App\Support\Contable\PapelTrabajo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Pólizas desde la operación del ERP: facturas timbradas y ventas del punto de venta. */
class DespachoOperacionErpTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private Contribuyente $c;

    private Organization $org;

    private User $user;

    private int $variante;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'],
            'activo' => false, 'visible' => false]);
        $this->org = Organization::create(['name' => 'Empresa '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Dueño', 'email' => uniqid().'@empresa.test', 'password' => bcrypt('x'),
            'organization_id' => $this->org->id, 'activo' => true]);
        $this->actingAs($this->user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Mi empresa']);
        $this->c = Contribuyente::where('organization_id', $this->org->id)->firstOrFail();

        $producto = DB::table('products')->insertGetId(['organization_id' => $this->org->id, 'codigo' => 'P1', 'nombre' => 'Producto', 'precio_venta' => 50, 'precio_compra' => 30]);
        $this->variante = DB::table('product_variants')->insertGetId(['organization_id' => $this->org->id, 'product_id' => $producto, 'sku' => 'P1', 'precio_venta' => 50, 'precio_compra' => 20]);
    }

    private function venta(string $cuando, float $subtotal, ?string $metodo, int $piezas = 1, string $estatus = 'completada'): Sale
    {
        $v = Sale::create(['folio' => 'V-'.uniqid(), 'estatus' => $estatus, 'subtotal' => $subtotal, 'impuesto' => round($subtotal * 0.16, 2),
            'total' => round($subtotal * 1.16, 2), 'metodo_pago' => $metodo, 'completada_at' => $estatus === 'completada' ? $cuando : null]);
        $v->items()->create(['product_variant_id' => $this->variante, 'cantidad' => $piezas, 'precio_unitario' => $subtotal / $piezas, 'importe' => $subtotal]);

        return $v;
    }

    /** Factura timbrada desde el ERP (con su XML como lo deja `Timbrado`). */
    private function facturar(?Sale $venta, float $subtotal, string $estatus = 'timbrada'): Factura
    {
        $uuid = strtoupper((string) Str::uuid());
        Storage::disk('local')->put("cfdi/{$this->org->id}/$uuid.xml", DespachoContableTest::cfdi([
            'emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => $subtotal, 'iva' => $subtotal * 0.16, 'uuid' => $uuid, 'fecha' => '2026-11-12T10:00:00',
        ]));

        return Factura::create(['uuid' => $uuid, 'tipo_factura' => 'emitida', 'tipo_comprobante' => 'I', 'fecha_emision' => '2026-11-12', 'año' => 2026, 'mes' => 11,
            'rfc_emisor' => self::RFC, 'nombre_emisor' => 'Mi empresa', 'rfc_receptor' => 'BBB010101BBB', 'nombre_receptor' => 'Cliente',
            'subtotal' => $subtotal, 'iva_trasladado' => $subtotal * 0.16, 'total' => $subtotal * 1.16, 'user_id' => $this->user->id,
            'organization_id' => $this->org->id, 'origen' => 'erp', 'sale_id' => $venta?->id, 'estatus_cfdi' => $estatus, 'xml_path' => "cfdi/{$this->org->id}/$uuid.xml"]);
    }

    private function sincronizar()
    {
        return $this->post("/despacho/{$this->c->id}/erp/sincronizar", ['mes' => '2026-11']);
    }

    private function lineas(Poliza $p): array
    {
        return $p->movimientos()->with('cuenta')->orderBy('orden')->get()->map(fn ($m) => [$m->cuenta->codigo, (float) $m->cargo, (float) $m->abono])->all();
    }

    public function test_solo_un_rfc_por_empresa_y_hay_que_marcarlo(): void
    {
        $this->sincronizar()->assertSessionHasErrors('erp');
        $this->post('/despacho', ['rfc' => 'EMP010101AB1', 'razon_social' => 'Otra']);
        $otro = Contribuyente::where('organization_id', $this->org->id)->where('rfc', 'EMP010101AB1')->firstOrFail();

        $this->post("/despacho/{$this->c->id}/erp", ['activo' => 1])->assertSessionHasNoErrors();
        $this->post("/despacho/{$otro->id}/erp", ['activo' => 1]);
        $this->assertSame([false, true], [$this->c->fresh()->operacion_erp, $otro->fresh()->operacion_erp]);
        $this->get("/despacho/{$otro->id}")->assertOk()->assertSee(__('Dejar de traer la operación del ERP'));
    }

    public function test_el_alta_ofrece_el_negocio_del_erp_ya_ligado(): void
    {
        // Sin cuenta con el PAC no se sabe su RFC: casilla en el alta con el nombre de la empresa
        $this->get('/despacho')->assertOk()->assertSee(__('Es mi negocio del ERP'))->assertDontSee(__('Ligar con mi ERP'));
        $this->post("/despacho/{$this->c->id}/erp", ['activo' => 1]);
        $this->get('/despacho')->assertDontSee(__('Ligar con mi ERP'))->assertDontSee(__('Es mi negocio del ERP'));

        // Otra empresa que timbra: casilla con sus datos
        $org = Organization::create(['name' => 'Tienda '.uniqid(), 'plan' => $this->org->plan, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Dueña', 'email' => uniqid().'@empresa.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        \App\Models\PacCuenta::create(['organization_id' => $org->id, 'proveedor' => 'fake', 'ambiente' => 'pruebas', 'rfc' => 'TIE010101AB1', 'razon_social' => 'Tienda SA', 'regimen_fiscal' => '601', 'codigo_postal' => '20000']);
        $this->actingAs($user)->get('/despacho')->assertOk()->assertSee(__('Es mi negocio del ERP'))->assertSee('TIE010101AB1');

        // Con otro RFC no se liga (timbra con el suyo) y no se crea nada
        $this->post('/despacho', ['rfc' => 'OTR010101AB1', 'razon_social' => 'Otra', 'operacion_erp' => 1])->assertSessionHasErrors('erp');
        $this->assertFalse(Contribuyente::where('organization_id', $org->id)->exists());

        // Con la casilla queda ligado desde el alta
        $this->post('/despacho', ['rfc' => 'TIE010101AB1', 'razon_social' => 'Tienda SA', 'operacion_erp' => 1])->assertSessionHasNoErrors();
        $tienda = Contribuyente::where('organization_id', $org->id)->where('rfc', 'TIE010101AB1')->firstOrFail();
        $this->assertTrue($tienda->operacion_erp);

        // Ya en el despacho pero sin ligar: se ofrece ligarlo
        $this->post("/despacho/{$tienda->id}/erp", ['activo' => 0]);
        $this->get('/despacho')->assertSee(__('Ligar con mi ERP'))->assertDontSee(__('Es mi negocio del ERP'));
    }

    public function test_ventas_del_dia_y_facturas_del_erp(): void
    {
        $this->post("/despacho/{$this->c->id}/erp", ['activo' => 1]);
        $this->venta('2026-11-10 09:00', 100, 'efectivo');
        $this->venta('2026-11-10 18:00', 200, 'tarjeta', 2);
        $despues = $this->venta('2026-11-11 12:00', 50, 'transferencia');
        $facturada = $this->venta('2026-11-10 12:00', 300, 'efectivo');
        $this->facturar($facturada, 300);
        $this->facturar(null, 999, 'cancelada');                 // cancelada antes de registrarse: no entra
        $this->venta('2026-10-31 23:00', 70, 'efectivo');        // otro mes
        $this->venta('2026-11-10 10:00', 80, null, 1, 'pendiente'); // carrito sin cobrar

        $this->sincronizar()->assertSessionHasNoErrors()->assertSessionHas('status');

        $dia = $this->c->polizas()->where('origen', 'erp')->orderBy('fecha')->get();
        $this->assertSame(['2026-11-10', '2026-11-11'], $dia->map(fn ($p) => $p->fecha->toDateString())->all());
        $this->assertSame([['101-01', 116.0, 0.0], ['102-01', 232.0, 0.0], ['401-01', 0.0, 300.0], ['208-01', 0.0, 48.0]], $this->lineas($dia[0]));
        $this->assertStringContainsString('2 tickets', $dia[0]->concepto);

        // La venta facturada entra por su CFDI, en su propia póliza
        $cfdi = $this->c->cfdis()->where('direccion', 'emitida')->sole();
        $this->assertSame(['contabilizado', 'cfdi', 1], [$cfdi->estado, $cfdi->poliza->origen, $this->c->cfdis()->count()]);
        $this->assertNull($facturada->fresh()->poliza_id);

        // Otra vez: nada nuevo
        $this->sincronizar();
        $this->assertSame(2, $this->c->polizas()->where('origen', 'erp')->count());

        // Se factura una venta que ya estaba en la póliza del día: el CFDI se liga a esa póliza
        $this->facturar($despues, 50);
        $this->sincronizar();
        $ligado = $this->c->cfdis()->where('subtotal', 50)->sole();
        $this->assertSame(['contabilizado', $despues->fresh()->poliza_id], [$ligado->estado, $ligado->poliza_id]);
        $this->assertSame(3, $this->c->polizas()->count());

        // Papel de trabajo: ventas de mostrador más la factura, cobradas en noviembre
        $t = (new PapelTrabajo($this->c->fresh()))->totales(2026)[11];
        $this->assertEquals([650.0, 650.0, 104.0], [$t['ingresos_cobrados'], $t['actos16'], $t['iva_cobrado']]);
    }

    public function test_costo_de_lo_vendido_con_los_roles_y_al_borrar_se_rehace(): void
    {
        $this->post("/despacho/{$this->c->id}/erp", ['activo' => 1]);
        $this->venta('2026-11-10 09:00', 100, 'efectivo', 3);
        $this->sincronizar();
        $poliza = $this->c->polizas()->where('origen', 'erp')->sole();
        $this->assertCount(3, $this->lineas($poliza)); // sin roles de costo, sólo el ingreso

        $cuenta = fn ($codigo) => $this->c->cuentas()->where('codigo', $codigo)->value('id');
        $this->post("/despacho/{$this->c->id}/roles", ['roles' => ['inventario' => $cuenta('115-01'), 'costo_ventas' => $cuenta('501-01')]])->assertSessionHasNoErrors();
        $this->delete("/despacho/{$this->c->id}/polizas/{$poliza->id}");
        $this->sincronizar();

        // 3 piezas a 20 de la variante
        $nueva = $this->c->polizas()->where('origen', 'erp')->sole();
        $this->assertContains(['501-01', 60.0, 0.0], $this->lineas($nueva));
        $this->assertContains(['115-01', 0.0, 60.0], $this->lineas($nueva));
    }

    public function test_avisa_si_falta_la_cuenta_o_la_factura_se_cancelo(): void
    {
        $this->post("/despacho/{$this->c->id}/erp", ['activo' => 1]);
        $this->c->cuentas()->where('rol', 'caja')->update(['rol' => null]);
        $this->venta('2026-11-10 09:00', 100, 'efectivo');
        $factura = $this->facturar(null, 400);
        $this->sincronizar()->assertSessionHasErrors('erp');
        $this->assertSame(0, $this->c->polizas()->where('origen', 'erp')->count());

        $factura->update(['estatus_cfdi' => 'cancelada']);
        $this->sincronizar()->assertSessionHasErrors('erp');
        $this->assertStringContainsString('se canceló', session('errors')->first('erp'));
    }
}
