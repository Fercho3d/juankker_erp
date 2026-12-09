<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Support\TokenDelCrm;
use App\Support\TokenDespacho;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** API del despacho: tokens propios, alcance por organización y lo que regresa cada ruta. */
class DespachoApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->user = $this->contador();
        $this->actingAs($this->user)->post('/despacho', ['rfc' => DespachoContableTest::RFC, 'razon_social' => 'Papelería']);
        $this->c = Contribuyente::where('organization_id', $this->user->organization_id)->firstOrFail();
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => [
            UploadedFile::fake()->createWithContent('a.xml', DespachoContableTest::cfdi()),
            UploadedFile::fake()->createWithContent('b.xml', DespachoContableTest::cfdi(['subtotal' => 500, 'iva' => 80])),
        ]])->assertSessionHasNoErrors();
    }

    private function contador(array $modulos = ['despacho']): User
    {
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => $modulos, 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);

        return User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
    }

    private function api(string $token, string $metodo, string $url, array $datos = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token)->json($metodo, '/api/despacho'.$url, $datos);
    }

    private function token(array $habilidades = [TokenDespacho::LEER], ?User $user = null): string
    {
        return ($user ?? $this->user)->createToken(TokenDespacho::PREFIJO.'prueba', $habilidades)->plainTextToken;
    }

    public function test_crea_muestra_una_vez_y_revoca_tokens_con_aviso(): void
    {
        $this->get('/despacho/api')->assertOk()->assertSee(__('Crear token'));
        $this->post('/despacho/api/tokens', ['nombre' => 'Hoja', 'vigencia' => 90, 'escritura' => 1])
            ->assertRedirect('/despacho/api')->assertSessionHas('token_nuevo');
        $t = $this->user->tokens()->firstOrFail();
        $this->assertSame('despacho:Hoja', $t->name);
        $this->assertSame([TokenDespacho::LEER, TokenDespacho::ESCRIBIR], $t->abilities);
        $this->assertTrue($t->expires_at->between(now()->addDays(89), now()->addDays(91)));
        Mail::assertSent(\App\Mail\AvisoSeguridadMail::class, 1);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user->id, 'action' => 'token_api_despacho']);

        // Un token del CRM del mismo usuario no aparece ni se puede revocar aquí
        $crm = $this->user->createToken('token-del-crm');
        $this->get('/despacho/api')->assertDontSee('token-del-crm');
        $this->delete('/despacho/api/tokens/'.$crm->accessToken->id)->assertNotFound();

        $this->delete('/despacho/api/tokens/'.$t->id)->assertRedirect('/despacho/api');
        $this->assertModelMissing($t);
        Mail::assertSent(\App\Mail\AvisoSeguridadMail::class, 2);
    }

    public function test_consulta_contribuyentes_cfdi_polizas_y_reportes(): void
    {
        $t = $this->token();
        $this->api($t, 'GET', '/contribuyentes')->assertOk()
            ->assertJsonPath('data.0.rfc', DespachoContableTest::RFC)->assertJsonCount(1, 'data');
        $this->api($t, 'GET', "/contribuyentes/{$this->c->id}")->assertOk()
            ->assertJsonPath('data.mes_por_declarar', '2026-11')->assertJsonStructure(['data' => ['alertas', 'vence', 'declaracion']]);

        $this->api($t, 'GET', "/contribuyentes/{$this->c->id}/cfdi?mes=2026-11&per_page=1")->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.ultima_pagina', 2)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.estado', 'contabilizado')->assertJsonStructure(['data' => [['uuid', 'total', 'poliza' => ['tipo', 'numero']]]]);
        $this->api($t, 'GET', "/contribuyentes/{$this->c->id}/cfdi?mes=2026-10")->assertOk()->assertJsonPath('meta.total', 0);
        $this->api($t, 'GET', "/contribuyentes/{$this->c->id}/cfdi?mes=noviembre")->assertStatus(422);

        $polizas = $this->api($t, 'GET', "/contribuyentes/{$this->c->id}/polizas?mes=2026-11")->assertOk()->json('data');
        $this->assertNotEmpty($polizas);
        foreach ($polizas as $p) {
            $this->assertEqualsWithDelta(array_sum(array_column($p['movimientos'], 'cargo')), array_sum(array_column($p['movimientos'], 'abono')), 0.01);
        }

        $this->api($t, 'GET', "/contribuyentes/{$this->c->id}/catalogo")->assertOk()->assertJsonStructure(['data' => [['codigo', 'nombre', 'agrupador', 'naturaleza']]]);
        $balanza = $this->api($t, 'GET', "/contribuyentes/{$this->c->id}/balanza?mes=2026-11")->assertOk()->json('data');
        $mayores = collect($balanza)->where('nivel', 1);
        $this->assertEqualsWithDelta($mayores->sum('cargos'), $mayores->sum('abonos'), 0.01);

        $this->api($t, 'GET', "/contribuyentes/{$this->c->id}/impuestos?mes=2026-11")->assertOk()->assertJsonStructure(['hoja', 'avisos', 'regimen']);
        foreach (\App\Http\Controllers\Api\DespachoApiController::REPORTES as $r) {
            $json = $this->api($t, 'GET', "/contribuyentes/{$this->c->id}/reportes/$r?mes=2026-11")->assertOk()->assertJsonPath('reporte', $r)->getContent();
            $this->assertStringNotContainsString('organization_id', $json, "El reporte $r no debe sacar modelos completos");
        }
        $this->api($t, 'GET', "/contribuyentes/{$this->c->id}/reportes/diario")->assertNotFound();
        $this->assertNotNull($this->user->tokens()->first()->last_used_at);
    }

    public function test_subir_xml_requiere_escritura_y_queda_en_la_bitacora(): void
    {
        $xml = fn () => ['archivos' => [UploadedFile::fake()->createWithContent('c.xml', DespachoContableTest::cfdi(['fecha' => '2026-11-20T10:00:00']))]];

        $this->api($this->token(), 'POST', "/contribuyentes/{$this->c->id}/cfdi", $xml())->assertForbidden();

        $this->api($this->token([TokenDespacho::LEER, TokenDespacho::ESCRIBIR]), 'POST', "/contribuyentes/{$this->c->id}/cfdi", $xml())
            ->assertCreated()->assertJsonPath('data.nuevos', 1)->assertJsonPath('data.contabilizados', 1);
        $this->assertDatabaseHas('bitacora_contable', ['contribuyente_id' => $this->c->id, 'accion' => 'api.despacho.cfdi.store', 'user_id' => $this->user->id]);
        $this->assertSame(3, $this->c->cfdis()->count());
    }

    public function test_los_tokens_del_crm_y_del_despacho_no_se_cruzan(): void
    {
        // Un token normal ('*', el de Claude o crm:token) no lee la contabilidad
        $this->api($this->user->createToken('claude')->plainTextToken, 'GET', '/contribuyentes')->assertForbidden();
        $this->api($this->user->createToken('lectura', [TokenDelCrm::SOLO_LECTURA])->plainTextToken, 'GET', '/contribuyentes')->assertForbidden();

        // Y uno del despacho no entra al CRM ni al MCP
        $t = $this->token([TokenDespacho::LEER, TokenDespacho::ESCRIBIR]);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$t)->getJson('/api/crm/leads')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$t)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertForbidden();
    }

    public function test_otra_empresa_no_ve_mis_clientes_y_el_plan_y_el_perfil_cuentan(): void
    {
        $otro = $this->contador();
        $t = $this->token([TokenDespacho::LEER, TokenDespacho::ESCRIBIR], $otro);
        $this->api($t, 'GET', '/contribuyentes')->assertOk()->assertJsonCount(0, 'data');
        foreach (['', '/cfdi', '/polizas', '/catalogo', '/balanza', '/impuestos', '/reportes/balance'] as $ruta) {
            $this->api($t, 'GET', "/contribuyentes/{$this->c->id}$ruta")->assertNotFound();
        }
        $this->api($t, 'POST', "/contribuyentes/{$this->c->id}/cfdi", ['archivos' => [UploadedFile::fake()->createWithContent('x.xml', DespachoContableTest::cfdi())]])->assertNotFound();
        $this->assertSame(2, $this->c->cfdis()->count());

        // Sin el despacho en el plan: 403 en JSON, no la página de precios
        $sinPlan = $this->contador(['crm']);
        $this->api($this->token([TokenDespacho::LEER], $sinPlan), 'GET', '/contribuyentes')->assertForbidden()->assertJsonStructure(['message']);

        // Usuario desactivado o token vencido: ya no sirve
        $t = $this->token();
        $this->user->update(['activo' => false]);
        $this->api($t, 'GET', '/contribuyentes')->assertForbidden();
        $this->user->update(['activo' => true]);
        $this->user->tokens()->update(['expires_at' => now()->subMinute()]);
        $this->api($t, 'GET', '/contribuyentes')->assertUnauthorized();
    }
}
