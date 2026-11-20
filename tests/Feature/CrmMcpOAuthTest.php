<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\OAuth\ServidorOAuth;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CrmMcpOAuthTest extends TestCase
{
    use DatabaseTransactions;

    private const REGRESO = 'https://claude.ai/api/mcp/auth_callback';

    private string $verificador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->verificador = str_repeat('v3rif1cad0r-', 5);
    }

    private function registrar(string $metodo = 'none'): array
    {
        return $this->postJson('/api/oauth/register', [
            'client_name' => 'Claude', 'redirect_uris' => [self::REGRESO], 'token_endpoint_auth_method' => $metodo,
        ])->assertCreated()->json();
    }

    private function parametros(string $clientId, array $extra = []): array
    {
        return $extra + [
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => self::REGRESO, 'state' => 'abc123',
            'code_challenge' => ServidorOAuth::challenge($this->verificador), 'code_challenge_method' => 'S256',
        ];
    }

    /** Autoriza como el usuario 1 y devuelve el código que llega a Claude. */
    private function codigo(string $clientId, string $alcance = 'crm'): string
    {
        $user = User::find(1);
        $this->actingAs($user)->get('/oauth/authorize?'.http_build_query($this->parametros($clientId)))
            ->assertOk()->assertSee('Claude');

        $destino = $this->actingAs($user)->post('/oauth/authorize', $this->parametros($clientId, ['decision' => 'permitir', 'alcance' => $alcance]))
            ->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::REGRESO.'?', $destino);
        parse_str(parse_url($destino, PHP_URL_QUERY), $q);
        $this->assertSame('abc123', $q['state']);

        // De aquí en adelante, sólo el token: sin la sesión del navegador.
        $this->app['auth']->forgetGuards();

        return $q['code'];
    }

    private function canjear(string $clientId, string $codigo, ?string $verificador = null)
    {
        return $this->postJson('/api/oauth/token', [
            'grant_type' => 'authorization_code', 'code' => $codigo, 'client_id' => $clientId,
            'redirect_uri' => self::REGRESO, 'code_verifier' => $verificador ?? $this->verificador,
        ]);
    }

    private function herramientas(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
    }

    public function test_publica_los_metadatos_y_el_401_apunta_a_ellos(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource')->assertOk()
            ->assertJsonPath('resource', url('/api/mcp'))
            ->assertJsonPath('authorization_servers.0', url('/'));
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
            ->assertJsonPath('code_challenge_methods_supported', ['S256'])
            ->assertJsonPath('registration_endpoint', url('/api/oauth/register'));

        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.url('/.well-known/oauth-protected-resource').'"');
    }

    public function test_sólo_registra_redirecciones_de_claude_o_locales(): void
    {
        $this->postJson('/api/oauth/register', ['redirect_uris' => ['https://otro-sitio.com/callback']])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
        $this->postJson('/api/oauth/register', ['redirect_uris' => ['http://localhost:51234/callback'], 'token_endpoint_auth_method' => 'none'])
            ->assertCreated()->assertJsonMissingPath('client_secret');
    }

    public function test_flujo_completo_desde_claude_y_refresco(): void
    {
        $clientId = $this->registrar()['client_id'];
        $tokens = $this->canjear($clientId, $this->codigo($clientId))->assertOk()->assertJsonPath('token_type', 'Bearer')->json();

        $nombres = collect($this->herramientas($tokens['access_token'])->assertOk()->json('result.tools'))->pluck('name');
        $this->assertContains('registrar_actividad', $nombres);

        $nuevos = $this->postJson('/api/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])
            ->assertOk()->json();
        $this->herramientas($nuevos['access_token'])->assertOk();
        $this->herramientas($tokens['access_token'])->assertUnauthorized();
        $this->postJson('/api/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_el_alcance_de_solo_lectura_no_ve_herramientas_de_cambios(): void
    {
        $clientId = $this->registrar()['client_id'];
        $token = $this->canjear($clientId, $this->codigo($clientId, 'crm:leer'))->assertOk()->json('access_token');

        $nombres = collect($this->herramientas($token)->json('result.tools'))->pluck('name');
        $this->assertContains('ver_prospecto', $nombres);
        $this->assertNotContains('registrar_actividad', $nombres);
    }

    public function test_el_codigo_exige_pkce_y_sirve_una_sola_vez(): void
    {
        $clientId = $this->registrar()['client_id'];
        $codigo = $this->codigo($clientId);
        $this->canjear($clientId, $codigo, 'otro-verificador-que-no-es-el-bueno-1234567890')->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->canjear($clientId, $codigo)->assertStatus(400);

        $otro = $this->codigo($clientId);
        $this->canjear($clientId, $otro)->assertOk();
        $this->canjear($clientId, $otro)->assertStatus(400);
    }

    public function test_un_cliente_con_secreto_lo_tiene_que_mandar(): void
    {
        $registro = $this->registrar('client_secret_post');
        $codigo = $this->codigo($registro['client_id']);

        $this->canjear($registro['client_id'], $codigo)->assertUnauthorized()->assertJsonPath('error', 'invalid_client');
        $otro = $this->codigo($registro['client_id']);
        $this->postJson('/api/oauth/token', [
            'grant_type' => 'authorization_code', 'code' => $otro, 'client_id' => $registro['client_id'], 'client_secret' => $registro['client_secret'],
            'redirect_uri' => self::REGRESO, 'code_verifier' => $this->verificador,
        ])->assertOk();
    }

    public function test_no_redirige_a_una_direccion_que_no_es_la_registrada(): void
    {
        $clientId = $this->registrar()['client_id'];

        $this->actingAs(User::find(1))->get('/oauth/authorize?'.http_build_query($this->parametros($clientId, ['redirect_uri' => 'https://claude.ai/otra'])))
            ->assertStatus(400);
    }

    public function test_cancelar_regresa_a_claude_con_acceso_negado(): void
    {
        $clientId = $this->registrar()['client_id'];

        $destino = $this->actingAs(User::find(1))->post('/oauth/authorize', $this->parametros($clientId, ['decision' => 'cancelar']))
            ->headers->get('Location');
        $this->assertStringContainsString('error=access_denied', $destino);
        $this->assertStringNotContainsString('code=', $destino);
    }

    public function test_sin_sesion_manda_al_login(): void
    {
        $clientId = $this->registrar()['client_id'];

        $this->get('/oauth/authorize?'.http_build_query($this->parametros($clientId)))->assertRedirect(route('login'));
    }

    public function test_el_token_de_acceso_caduca(): void
    {
        $clientId = $this->registrar()['client_id'];
        $token = $this->canjear($clientId, $this->codigo($clientId))->json('access_token');

        $this->travel(config('crm.mcp.oauth.acceso_minutos') + 1)->minutes();
        $this->herramientas($token)->assertUnauthorized();
    }

    public function test_revocar_desconecta_a_claude(): void
    {
        $clientId = $this->registrar()['client_id'];
        $tokens = $this->canjear($clientId, $this->codigo($clientId))->json();

        $this->artisan('crm:oauth-revocar', ['email' => User::find(1)->email])->assertSuccessful();

        $this->herramientas($tokens['access_token'])->assertUnauthorized();
        $this->postJson('/api/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])
            ->assertStatus(400);
    }
}
