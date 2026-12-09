<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Support\TokenDelCrm;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** El MCP de /api/mcp ofrece los módulos del ERP según el plan y el perfil. */
class McpErpTest extends TestCase
{
    use DatabaseTransactions;

    private function cuenta(array $modulos, ?array $permisos = null, string $estado = 'active'): User
    {
        $plan = Plan::create(['key' => 'mcp-'.uniqid(), 'name' => 'MCP', 'modules' => $modulos, 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Tienda '.uniqid(), 'plan' => $plan->key, 'subscription_status' => $estado, 'is_active' => true]);
        $rol = $permisos === null ? null : Role::create(['organization_id' => $org->id, 'nombre' => 'Perfil', 'es_admin' => false, 'permisos' => $permisos]);
        $user = User::create(['name' => 'Ana', 'email' => uniqid().'@mcp.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'role_id' => $rol?->id]);
        if ($permisos === null) {
            $org->update(['owner_id' => $user->id]);
        }

        return $user;
    }

    private function token(User $u, bool $soloLectura = false): string
    {
        return $u->createToken('prueba', $soloLectura ? [TokenDelCrm::SOLO_LECTURA] : ['*'])->plainTextToken;
    }

    private function nombres(string $token): array
    {
        $this->app['auth']->forgetGuards(); // cada llamada con su propio token

        return collect($this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertOk()->json('result.tools'))->pluck('name')->all();
    }

    private function llamar(string $token, string $nombre, array $args = []): array
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $nombre, 'arguments' => $args]])->assertOk()->json('result');
    }

    private function venta(User $u, float $total, string $estatus = 'completada'): Sale
    {
        $v = Sale::create(['organization_id' => $u->organization_id, 'user_id' => $u->id, 'folio' => 'V-'.uniqid(), 'estatus' => $estatus,
            'subtotal' => $total, 'impuesto' => 0, 'total' => $total, 'metodo_pago' => 'efectivo', 'completada_at' => now()]);
        $producto = DB::table('products')->insertGetId(['organization_id' => $u->organization_id, 'codigo' => uniqid(), 'nombre' => 'Café de olla', 'precio_venta' => $total, 'unidad_medida' => 'pieza']);
        $variante = DB::table('product_variants')->insertGetId(['organization_id' => $u->organization_id, 'product_id' => $producto, 'sku' => uniqid(), 'precio_venta' => $total, 'stock_actual' => 10]);
        $v->items()->create(['product_variant_id' => $variante, 'cantidad' => 1, 'precio_unitario' => $total, 'importe' => $total, 'producto_nombre_snapshot' => 'Café de olla']);

        return $v;
    }

    public function test_cada_plan_ve_sus_modulos(): void
    {
        $tienda = $this->nombres($this->token($this->cuenta(['clientes', 'productos', 'proveedores', 'inventario', 'pos', 'ventas', 'cfdi'])));
        $this->assertContains('reporte_ventas', $tienda);
        $this->assertContains('existencias_bajas', $tienda);
        $this->assertContains('buscar_facturas', $tienda);
        $this->assertNotContains('buscar_prospectos', $tienda); // sin CRM en el plan

        $despacho = $this->nombres($this->token($this->cuenta(['despacho', 'crm', 'clientes', 'cfdi'])));
        $this->assertContains('buscar_prospectos', $despacho);
        $this->assertContains('buscar_clientes', $despacho);
        $this->assertNotContains('reporte_ventas', $despacho);
        $this->assertNotContains('buscar_productos', $despacho);
    }

    public function test_el_perfil_tambien_limita_y_llamar_sin_modulo_es_error(): void
    {
        $vendedor = $this->cuenta(['clientes', 'productos', 'ventas', 'crm'], ['crm', 'clientes']);
        $token = $this->token($vendedor);
        $nombres = $this->nombres($token);
        $this->assertContains('buscar_clientes', $nombres);
        $this->assertNotContains('reporte_ventas', $nombres);

        $this->assertTrue($this->llamar($token, 'reporte_ventas')['isError']);
        // Sin el módulo de ventas, el cliente no trae lo comprado
        Client::create(['organization_id' => $vendedor->organization_id, 'tipo_persona' => 'Moral', 'razon_social' => 'Cafetería Uno', 'rfc' => 'CUN010101AB1',
            'regimen_fiscal' => '601', 'uso_cfdi' => 'G03', 'email' => 'a@b.test', 'calle' => 'X', 'num_exterior' => '1', 'colonia' => 'C',
            'codigo_postal' => '20000', 'ciudad' => 'Ags', 'estado' => 'Ags']);
        $this->assertArrayNotHasKey('comprado', json_decode($this->llamar($token, 'buscar_clientes', ['buscar' => 'Cafetería'])['content'][0]['text'], true)[0]);
    }

    public function test_cuenta_en_pausa_no_ve_nada(): void
    {
        $this->assertSame([], $this->nombres($this->token($this->cuenta(['clientes', 'ventas'], null, 'cancelled'))));
    }

    public function test_reporte_de_ventas_solo_de_su_empresa(): void
    {
        $u = $this->cuenta(['ventas', 'clientes']);
        $this->venta($u, 116);
        $this->venta($u, 232);
        $this->venta($u, 999, 'pendiente');
        $otra = $this->venta($this->cuenta(['ventas']), 5000);

        $r = json_decode($this->llamar($this->token($u), 'reporte_ventas')['content'][0]['text'], true);
        $this->assertSame(2, $r['ventas']);
        $this->assertEquals(348, $r['total']);
        $this->assertEquals(174, $r['ticket_promedio']);
        $this->assertSame('Café de olla', $r['mas_vendidos'][0]['producto']);

        $this->assertTrue($this->llamar($this->token($u), 'ver_venta', ['id' => $otra->id])['isError']);
    }

    public function test_productos_y_existencias_bajas(): void
    {
        $u = $this->cuenta(['productos', 'inventario']);
        $id = DB::table('products')->insertGetId(['organization_id' => $u->organization_id, 'codigo' => 'AZ-1', 'nombre' => 'Azúcar morena',
            'precio_venta' => 30, 'stock_minimo' => 5, 'unidad_medida' => 'pieza']);
        DB::table('product_variants')->insert(['organization_id' => $u->organization_id, 'product_id' => $id, 'sku' => 'AZ-1-KG', 'precio_venta' => 30, 'stock_actual' => 3]);
        $token = $this->token($u);

        $p = json_decode($this->llamar($token, 'buscar_productos', ['buscar' => 'AZ-1-KG'])['content'][0]['text'], true);
        $this->assertSame('Azúcar morena', $p[0]['nombre']);
        $this->assertEquals(3, $p[0]['variantes'][0]['existencia']);

        $bajas = json_decode($this->llamar($token, 'existencias_bajas')['content'][0]['text'], true);
        $this->assertSame(1, $bajas['total']);
    }

    public function test_crea_un_cliente_y_el_token_de_lectura_no(): void
    {
        $u = $this->cuenta(['clientes']);
        $datos = ['tipo_persona' => 'Moral', 'razon_social' => 'Ferretería Robles', 'rfc' => 'FRO010101AB1', 'regimen_fiscal' => '601',
            'uso_cfdi' => 'G03', 'email' => 'compras@robles.test', 'calle' => 'Madero', 'num_exterior' => '10', 'colonia' => 'Centro',
            'codigo_postal' => '20000', 'ciudad' => 'Aguascalientes', 'estado' => 'Aguascalientes'];

        $this->assertNotContains('crear_cliente', $this->nombres($this->token($u, true)));
        $this->assertTrue($this->llamar($this->token($u, true), 'crear_cliente', $datos)['isError']);

        $r = $this->llamar($this->token($u), 'crear_cliente', $datos);
        $this->assertFalse($r['isError']);
        $this->assertSame(1, Client::where('organization_id', $u->organization_id)->where('rfc', 'FRO010101AB1')->count());
        // El RFC repetido se rechaza como en la pantalla
        $this->assertStringContainsString('Datos inválidos', $this->llamar($this->token($u), 'crear_cliente', $datos)['content'][0]['text']);
    }

    public function test_facturas_emitidas_y_resumen(): void
    {
        $u = $this->cuenta(['cfdi', 'clientes', 'ventas']);
        DB::table('facturas')->insert(['organization_id' => $u->organization_id, 'origen' => 'erp', 'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'estatus_cfdi' => 'timbrada', 'serie' => 'A', 'folio' => '7', 'fecha_emision' => now(), 'año' => now()->year, 'mes' => now()->month,
            'user_id' => $u->id, 'rfc_emisor' => 'EKU9003173C9', 'nombre_emisor' => 'ESCUELA KEMPER URGATE', 'tipo_factura' => 'emitida', 'tipo_comprobante' => 'I', 'rfc_receptor' => 'XAXX010101000', 'nombre_receptor' => 'PUBLICO EN GENERAL', 'subtotal' => 100, 'total' => 116,
            'created_at' => now(), 'updated_at' => now()]);
        $token = $this->token($u);

        $f = json_decode($this->llamar($token, 'buscar_facturas')['content'][0]['text'], true);
        $this->assertSame('A 7', $f['facturas'][0]['folio']);
        $this->assertFalse($f['timbres']['habilitado']);

        $resumen = json_decode($this->llamar($token, 'resumen_del_negocio')['content'][0]['text'], true);
        $this->assertArrayHasKey('facturacion', $resumen);
        $this->assertArrayNotHasKey('crm', $resumen);
    }

    public function test_la_pantalla_de_oauth_acepta_cuentas_sin_crm(): void
    {
        $u = $this->cuenta(['clientes', 'productos', 'ventas']);
        $cliente = \App\Support\OAuth\ServidorOAuth::registrar('Claude', ['https://claude.ai/api/mcp/auth_callback'], 'none');
        $this->actingAs($u)->get('/oauth/authorize?'.http_build_query(['client_id' => $cliente['client_id'], 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'response_type' => 'code', 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256', 'state' => 'x']))
            ->assertOk()->assertSee('Conectar Claude con tu ERP')->assertDontSee('ningún módulo');
    }

    public function test_la_pagina_de_claude_muestra_lo_del_plan_y_desconecta(): void
    {
        $u = $this->cuenta(['clientes', 'ventas']);
        $u->createToken('oauth:Claude', ['*']);
        $this->actingAs($u)->get(route('claude.conectar'))->assertOk()
            ->assertSee(url('/api/mcp'))->assertSee('reporte_ventas')->assertDontSee('buscar_prospectos')->assertDontSee(url('/api/despacho/mcp'));

        $this->actingAs($u)->post(route('claude.desconectar'))->assertRedirect();
        $this->assertSame(0, $u->tokens()->count());
    }
}
