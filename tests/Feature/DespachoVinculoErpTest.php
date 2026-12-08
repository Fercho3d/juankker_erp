<?php

namespace Tests\Feature;

use App\Mail\VinculoErpMail;
use App\Models\Contribuyente;
use App\Models\Factura;
use App\Models\Organization;
use App\Models\PacCuenta;
use App\Models\Plan;
use App\Models\Poliza;
use App\Models\Sale;
use App\Models\User;
use App\Models\VinculoErp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** El despacho recibe el ERP de un cliente (otra cuenta) sólo si el cliente lo acepta. */
class DespachoVinculoErpTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private User $contador;

    private User $cliente;

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->contador = $this->usuario(['despacho']);
        $this->cliente = $this->usuario(['pos', 'ventas', 'cfdi']);
        $this->actingAs($this->contador)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Ferretería del cliente']);
        $this->c = Contribuyente::where('organization_id', $this->contador->organization_id)->firstOrFail();
    }

    private function usuario(array $modulos): User
    {
        $plan = Plan::create(['key' => 'p-'.uniqid(), 'name' => 'Plan prueba', 'modules' => $modulos, 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Empresa '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $u = User::create(['name' => 'Usuario '.uniqid(), 'email' => uniqid().'@empresa.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $org->update(['owner_id' => $u->id]);

        return $u;
    }

    /** Invita al cliente y regresa el token del enlace del correo. */
    private function invitar(?string $correo = null): string
    {
        $this->actingAs($this->contador)->post("/despacho/{$this->c->id}/erp/invitar", ['correo' => $correo ?? $this->cliente->email])->assertSessionHasNoErrors();
        $token = null;
        Mail::assertSent(VinculoErpMail::class, function (VinculoErpMail $m) use (&$token) {
            preg_match('#mi-contador/conectar/([A-Za-z0-9]{64})#', $m->texto, $x);

            return $token = $x[1] ?? null;
        });

        return $token;
    }

    private function ventaYFactura(): Sale
    {
        $this->actingAs($this->cliente);
        $org = $this->cliente->organization_id;
        $producto = DB::table('products')->insertGetId(['organization_id' => $org, 'codigo' => 'P1', 'nombre' => 'Producto', 'precio_venta' => 50, 'precio_compra' => 30]);
        $variante = DB::table('product_variants')->insertGetId(['organization_id' => $org, 'product_id' => $producto, 'sku' => 'P1', 'precio_venta' => 50, 'precio_compra' => 20]);
        $venta = Sale::create(['folio' => 'V-'.uniqid(), 'estatus' => 'completada', 'subtotal' => 100, 'impuesto' => 16, 'total' => 116,
            'metodo_pago' => 'efectivo', 'completada_at' => '2026-11-10 12:00:00']);
        $venta->items()->create(['product_variant_id' => $variante, 'cantidad' => 1, 'precio_unitario' => 100, 'importe' => 100]);

        $uuid = strtoupper((string) Str::uuid());
        Storage::disk('local')->put("cfdi/$org/$uuid.xml", DespachoContableTest::cfdi([
            'emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 500, 'iva' => 80, 'uuid' => $uuid, 'fecha' => '2026-11-12T10:00:00',
        ]));
        Factura::create(['uuid' => $uuid, 'tipo_factura' => 'emitida', 'tipo_comprobante' => 'I', 'fecha_emision' => '2026-11-12', 'año' => 2026, 'mes' => 11,
            'rfc_emisor' => self::RFC, 'nombre_emisor' => 'Ferretería', 'rfc_receptor' => 'BBB010101BBB', 'nombre_receptor' => 'Cliente',
            'subtotal' => 500, 'iva_trasladado' => 80, 'total' => 580, 'user_id' => $this->cliente->id, 'organization_id' => $org,
            'origen' => 'erp', 'estatus_cfdi' => 'timbrada', 'xml_path' => "cfdi/$org/$uuid.xml"]);

        return $venta;
    }

    public function test_el_cliente_acepta_y_el_despacho_trae_sus_facturas_y_ventas(): void
    {
        $venta = $this->ventaYFactura();
        $this->actingAs($this->contador)->post("/despacho/{$this->c->id}/erp/sincronizar", ['mes' => '2026-11'])->assertSessionHasErrors('erp');

        $token = $this->invitar();
        $this->actingAs($this->cliente)->get("/mi-contador/conectar/$token")
            ->assertOk()->assertSee($this->contador->organization->name)->assertSee(self::RFC)->assertDontSee('bg-amber-50');
        $this->post("/mi-contador/conectar/$token", ['decision' => 'aceptar'])->assertRedirect('/mi-contador');
        $v = VinculoErp::firstWhere('contribuyente_id', $this->c->id);
        $this->assertSame(['activo', $this->cliente->organization_id, null], [$v->estado, $v->cliente_organization_id, $v->token_hash]);
        $this->get('/mi-contador')->assertSee($this->contador->organization->name);
        $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->cliente->organization_id, 'action' => 'vinculo_erp_aceptado']);

        // El enlace ya no sirve
        $this->post("/mi-contador/conectar/$token", ['decision' => 'aceptar'])->assertNotFound();

        $this->actingAs($this->contador)->post("/despacho/{$this->c->id}/erp/sincronizar", ['mes' => '2026-11'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->c->cfdis()->where('direccion', 'emitida')->count());
        $poliza = Poliza::where('contribuyente_id', $this->c->id)->where('origen', 'erp')->firstOrFail();
        $this->assertSame($poliza->id, Sale::withoutGlobalScopes()->find($venta->id)->poliza_id);
        $this->assertSame($this->contador->organization_id, $poliza->organization_id);
    }

    public function test_solo_acepta_el_correo_invitado_y_con_el_rfc_de_su_empresa(): void
    {
        $token = $this->invitar();
        $intruso = $this->usuario(['pos']);
        $this->actingAs($intruso)->get("/mi-contador/conectar/$token")->assertSee(__('Esta invitación es para otro correo: entra con la cuenta de ese correo para aceptarla.'));
        $this->post("/mi-contador/conectar/$token", ['decision' => 'aceptar'])->assertNotFound();

        PacCuenta::create(['organization_id' => $this->cliente->organization_id, 'rfc' => 'OTR010101AB1', 'razon_social' => 'Otra',
            'regimen_fiscal' => '601', 'codigo_postal' => '20000']);
        $this->actingAs($this->cliente)->get("/mi-contador/conectar/$token")->assertSee('OTR010101AB1');
        $this->post("/mi-contador/conectar/$token", ['decision' => 'aceptar'])->assertForbidden();
        $this->assertSame('pendiente', VinculoErp::firstWhere('contribuyente_id', $this->c->id)->estado);

        $this->post("/mi-contador/conectar/$token", ['decision' => 'rechazar'])->assertRedirect('/mi-contador');
        $this->assertSame('rechazado', VinculoErp::firstWhere('contribuyente_id', $this->c->id)->estado);
        $this->get("/mi-contador/conectar/$token")->assertSee(__('Esta invitación ya no es válida'));
    }

    public function test_el_cliente_desconecta_y_ya_no_llega_nada(): void
    {
        $token = $this->invitar();
        $this->actingAs($this->cliente)->post("/mi-contador/conectar/$token", ['decision' => 'aceptar']);
        $v = VinculoErp::firstWhere('contribuyente_id', $this->c->id);

        // Otra empresa no puede desconectarlo
        $this->actingAs($this->usuario(['pos']))->delete("/mi-contador/{$v->id}")->assertNotFound();
        // Un segundo despacho no puede conectarse mientras siga conectado
        $this->assertTrue(\App\Support\Contable\OperacionErp::yaConectada($this->cliente->organization_id));

        $this->actingAs($this->cliente)->delete("/mi-contador/{$v->id}")->assertRedirect();
        $this->assertSame('terminado', $v->fresh()->estado);
        $this->actingAs($this->contador)->post("/despacho/{$this->c->id}/erp/sincronizar", ['mes' => '2026-11'])->assertSessionHasErrors('erp');
    }

    public function test_el_despacho_cancela_la_invitacion_y_el_enlace_deja_de_servir(): void
    {
        $token = $this->invitar();
        $this->actingAs($this->contador)->get("/despacho/{$this->c->id}?tab=cfdi")->assertSee($this->cliente->email);
        $this->delete("/despacho/{$this->c->id}/erp/invitar")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bitacora_contable', ['contribuyente_id' => $this->c->id, 'accion' => 'despacho.erp.desligar']);
        $this->actingAs($this->cliente)->post("/mi-contador/conectar/$token", ['decision' => 'aceptar'])->assertNotFound();
    }
}
