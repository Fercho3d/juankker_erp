<?php

namespace Tests\Feature;

use App\Models\BitacoraContable;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Support\OAuth\ServidorOAuth;
use App\Support\TokenDespacho;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** MCP del despacho (`/api/despacho/mcp`): herramientas sobre la API, permisos y conexión por OAuth. */
class DespachoMcpTest extends TestCase
{
    use DatabaseTransactions;

    private const REGRESO = 'https://claude.ai/api/mcp/auth_callback';

    private User $user;

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($this->user)->post('/despacho', ['rfc' => DespachoContableTest::RFC, 'razon_social' => 'Papelería']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
        // Un gasto con un uso que no tiene cuenta por omisión: queda pendiente
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => [
            UploadedFile::fake()->createWithContent('a.xml', DespachoContableTest::cfdi(['uso' => 'G99'])),
        ]])->assertSessionHasNoErrors();
    }

    private function token(array $habilidades): string
    {
        return $this->user->createToken(TokenDespacho::PREFIJO.'claude', $habilidades)->plainTextToken;
    }

    private function mcp(string $token, string $metodo, array $params = [], string $url = '/api/despacho/mcp')
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson($url, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $metodo, 'params' => (object) $params]);
    }

    private function herramienta(string $token, string $nombre, array $args = []): array
    {
        $r = $this->mcp($token, 'tools/call', ['name' => $nombre, 'arguments' => $args])->assertOk()->json('result');

        return [$r['isError'], json_decode($r['content'][0]['text'], true) ?? $r['content'][0]['text']];
    }

    public function test_se_presenta_y_lista_herramientas_segun_el_permiso(): void
    {
        $lectura = $this->token([TokenDespacho::LEER]);
        $this->mcp($lectura, 'initialize', ['protocolVersion' => '2025-06-18'])->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'juancker-despacho');

        $nombres = array_column($this->mcp($lectura, 'tools/list')->json('result.tools'), 'name');
        $this->assertContains('ver_balanza', $nombres);
        $this->assertNotContains('elegir_cuenta', $nombres);
        $this->assertContains('elegir_cuenta', array_column($this->mcp($this->token([TokenDespacho::LEER, TokenDespacho::ESCRIBIR]), 'tools/list')->json('result.tools'), 'name'));

        [$error] = $this->herramienta($lectura, 'contabilizar_pendientes', ['cliente_id' => $this->c->id]);
        $this->assertTrue($error);
    }

    public function test_consulta_y_clasifica_un_cfdi_pendiente_con_regla(): void
    {
        $token = $this->token([TokenDespacho::LEER, TokenDespacho::ESCRIBIR]);

        [, $clientes] = $this->herramienta($token, 'listar_clientes');
        $this->assertSame($this->c->id, $clientes['data'][0]['id']);
        [, $tablero] = $this->herramienta($token, 'pendientes_del_despacho');
        $this->assertSame(DespachoContableTest::RFC, $tablero['data'][0]['rfc']);

        [, $pendientes] = $this->herramienta($token, 'ver_cfdi', ['cliente_id' => $this->c->id, 'mes' => '2026-11', 'estado' => 'pendiente']);
        $cfdi = $pendientes['data'][0];
        $cuenta = $this->c->cuentas()->where('rol', 'gastos')->firstOrFail();

        [$error, $mal] = $this->herramienta($token, 'elegir_cuenta', ['cliente_id' => $this->c->id, 'cfdi_id' => $cfdi['id'], 'cuenta' => 'NO-EXISTE']);
        $this->assertTrue($error);
        [$error, $r] = $this->herramienta($token, 'elegir_cuenta', ['cliente_id' => $this->c->id, 'cfdi_id' => $cfdi['id'], 'cuenta' => $cuenta->codigo, 'recordar' => 'tercero']);
        $this->assertFalse($error, json_encode($r));
        $this->assertTrue($r['data']['contabilizado']);
        $this->assertTrue($this->c->reglas()->where('rfc_tercero', 'AAA010101AAA')->where('cuenta_contable_id', $cuenta->id)->exists());
        $this->assertTrue(BitacoraContable::where('contribuyente_id', $this->c->id)->where('accion', 'api.despacho.cfdi.cuenta')->exists());

        // El siguiente del mismo proveedor ya sale solo, subido por el MCP
        [, $subida] = $this->herramienta($token, 'subir_cfdi', ['cliente_id' => $this->c->id, 'xml' => DespachoContableTest::cfdi(['uso' => 'G99', 'subtotal' => 200, 'iva' => 32])]);
        $this->assertSame(1, $subida['data']['nuevos']);
        $this->assertSame(1, $subida['data']['contabilizados']);

        [, $balanza] = $this->herramienta($token, 'ver_balanza', ['cliente_id' => $this->c->id, 'mes' => '2026-11']);
        $this->assertContains($cuenta->codigo, array_column($balanza['data'], 'codigo'));
    }

    public function test_no_ve_clientes_de_otro_despacho_y_los_tokens_no_se_cruzan(): void
    {
        $otro = User::create(['name' => 'Otra', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'),
            'organization_id' => Organization::create(['name' => 'Otro', 'plan' => $this->user->organization->plan, 'subscription_status' => 'active'])->id, 'activo' => true]);
        $ajeno = $otro->createToken(TokenDespacho::PREFIJO.'x', [TokenDespacho::LEER])->plainTextToken;
        [$error] = $this->herramienta($ajeno, 'ver_catalogo', ['cliente_id' => $this->c->id]);
        $this->assertTrue($error);

        // Token del CRM en el MCP del despacho, y del despacho en el del CRM
        $this->mcp($this->user->createToken('claude')->plainTextToken, 'tools/list')->assertForbidden();
        $this->mcp($this->token([TokenDespacho::LEER]), 'tools/list', [], '/api/mcp')->assertForbidden();
    }

    public function test_oauth_desde_claude_con_el_recurso_del_despacho(): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/despacho/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.url('/.well-known/oauth-protected-resource/api/despacho/mcp').'"');
        $this->getJson('/.well-known/oauth-protected-resource/api/despacho/mcp')->assertOk()
            ->assertJsonPath('resource', url('/api/despacho/mcp'))->assertJsonPath('scopes_supported', ['despacho', 'despacho:leer']);

        $clientId = $this->postJson('/api/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REGRESO], 'token_endpoint_auth_method' => 'none'])
            ->assertCreated()->json('client_id');
        $verificador = str_repeat('v3rif1cad0r-', 5);
        $params = ['response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => self::REGRESO, 'state' => 'xyz',
            'code_challenge' => ServidorOAuth::challenge($verificador), 'code_challenge_method' => 'S256', 'resource' => url('/api/despacho/mcp')];
        $this->actingAs($this->user)->get('/oauth/authorize?'.http_build_query($params))->assertOk()
            ->assertSee(__('Conectar :app con tu despacho contable', ['app' => 'Claude']))->assertSee('value="despacho"', false);
        $destino = $this->post('/oauth/authorize', $params + ['decision' => 'permitir', 'alcance' => 'despacho'])->headers->get('Location');
        parse_str(parse_url($destino, PHP_URL_QUERY), $q);

        $this->app['auth']->forgetGuards();
        $tokens = $this->postJson('/api/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $clientId,
            'redirect_uri' => self::REGRESO, 'code_verifier' => $verificador])->assertOk()->json();
        $this->assertSame('despacho', $tokens['scope']);
        $this->assertContains('elegir_cuenta', array_column($this->mcp($tokens['access_token'], 'tools/list')->json('result.tools'), 'name'));

        // Sale en Despacho → API y al revocarlo Claude ya no puede refrescar
        $pat = $this->user->tokens()->where('name', 'like', TokenDespacho::PREFIJO.'oauth:%')->firstOrFail();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user)->delete("/despacho/api/tokens/{$pat->id}")->assertRedirect();
        $this->assertFalse(DB::table('oauth_refrescos')->where('personal_access_token_id', $pat->id)->exists());
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])
            ->assertStatus(400);
    }
}
