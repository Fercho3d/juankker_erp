<?php

namespace Tests\Feature;

use App\Models\CrmActivity;
use App\Models\CrmBorrador;
use App\Models\CrmStage;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Support\TokenDelCrm;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CrmMcpTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::find(1);
        config(['services.crm_envio.organizacion' => $this->user->organization_id]);
    }

    private function token(bool $soloLectura = false): string
    {
        return $this->user->createToken('prueba-mcp', $soloLectura ? [TokenDelCrm::SOLO_LECTURA] : ['*'])->plainTextToken;
    }

    private function mcp(string $token, string $metodo, array $params = [], bool $notificacion = false)
    {
        return $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => $metodo, 'params' => $params]
            + ($notificacion ? [] : ['id' => 7]));
    }

    private function herramienta(string $token, string $nombre, array $args = []): array
    {
        return $this->mcp($token, 'tools/call', ['name' => $nombre, 'arguments' => $args])->assertOk()->json('result');
    }

    private function lead(array $datos = []): Lead
    {
        $org = $datos['organization_id'] ?? $this->user->organization_id;

        return Lead::create($datos + [
            'organization_id' => $org, 'stage_id' => CrmStage::paraOrganizacion($org)->first()->id,
            'nombre' => 'Ferretería Prueba MCP', 'empresa' => 'FERRETERIA PRUEBA MCP', 'origen' => 'prospeccion',
            'email' => 'ferreteriamcp@hotmail.com', 'municipio' => 'León', 'sector' => 'Comercio',
        ]);
    }

    public function test_inicia_sesion_y_lista_herramientas(): void
    {
        $token = $this->token();

        $this->mcp($token, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'prueba', 'version' => '1']])
            ->assertOk()
            ->assertJsonPath('id', 7)
            ->assertJsonPath('result.protocolVersion', '2025-06-18')
            ->assertJsonPath('result.serverInfo.name', 'juancker-crm');
        $this->mcp($token, 'notifications/initialized', [], true)->assertStatus(202);

        $nombres = collect($this->mcp($token, 'tools/list')->json('result.tools'))->pluck('name');
        $this->assertContains('buscar_prospectos', $nombres);
        $this->assertContains('preparar_muestra_web', $nombres);
        $this->assertNotContains('enviar_correo', $nombres);
    }

    public function test_sin_token_no_entra(): void
    {
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
    }

    public function test_busca_prospectos_por_ciudad(): void
    {
        $lead = $this->lead();
        $this->lead(['nombre' => 'Otra Ferretería', 'empresa' => 'FERRETERIA PRUEBA MCP ZAC', 'municipio' => 'Zacatecas']);

        $resultado = $this->herramienta($this->token(), 'buscar_prospectos', ['buscar' => 'PRUEBA MCP', 'municipio' => 'León']);

        $this->assertFalse($resultado['isError']);
        $datos = json_decode($resultado['content'][0]['text'], true);
        $this->assertSame([$lead->id], array_column($datos['data'], 'id'));
    }

    public function test_el_token_de_solo_lectura_consulta_pero_no_cambia_nada(): void
    {
        $lead = $this->lead();
        $token = $this->token(soloLectura: true);

        $nombres = collect($this->mcp($token, 'tools/list')->json('result.tools'))->pluck('name');
        $this->assertContains('ver_prospecto', $nombres);
        $this->assertNotContains('registrar_actividad', $nombres);

        $this->assertFalse($this->herramienta($token, 'ver_prospecto', ['id' => $lead->id])['isError']);
        $resultado = $this->herramienta($token, 'registrar_actividad', ['id' => $lead->id, 'tipo' => 'nota', 'descripcion' => 'x']);
        $this->assertTrue($resultado['isError']);
        $this->withToken($token)->postJson("/api/crm/leads/{$lead->id}/actividades", ['tipo' => 'nota', 'descripcion' => 'x'])->assertForbidden();
        $this->assertSame(0, $lead->activities()->count());
    }

    public function test_registra_actividad_y_mueve_a_perdido_con_motivo(): void
    {
        $lead = $this->lead();
        $token = $this->token();
        $perdida = CrmStage::paraOrganizacion($lead->organization_id)->firstWhere('es_perdida', true);

        $this->assertFalse($this->herramienta($token, 'registrar_actividad', ['id' => $lead->id, 'tipo' => 'llamada', 'descripcion' => 'Ya tienen sistema'])['isError']);
        $this->assertFalse($this->herramienta($token, 'mover_etapa', ['id' => $lead->id, 'etapa_id' => $perdida->id, 'motivo_perdida' => 'Ya tiene sistema'])['isError']);

        $lead->refresh();
        $this->assertSame($perdida->id, $lead->stage_id);
        $this->assertSame('Ya tiene sistema', $lead->motivo_perdida);
    }

    public function test_no_ve_prospectos_de_otra_empresa(): void
    {
        $otra = Organization::where('id', '!=', $this->user->organization_id)->value('id');
        if (! $otra) {
            $this->markTestSkipped('No hay otra empresa en la base de pruebas.');
        }
        $ajeno = $this->lead(['organization_id' => $otra]);
        $token = $this->token();

        $this->assertTrue($this->herramienta($token, 'ver_prospecto', ['id' => $ajeno->id])['isError']);
        $this->assertTrue($this->herramienta($token, 'registrar_actividad', ['id' => $ajeno->id, 'tipo' => 'nota', 'descripcion' => 'x'])['isError']);
        $this->assertSame(0, $ajeno->activities()->count());
    }

    public function test_respuestas_y_estadisticas_por_campana(): void
    {
        $lead = $this->lead();
        CrmBorrador::create(['organization_id' => $lead->organization_id, 'lead_id' => $lead->id, 'user_id' => $this->user->id,
            'asunto' => 'Una página web', 'cuerpo' => '…', 'toque' => 1, 'campana' => 'pagina_web', 'enviado_at' => now()->subDay()]);
        CrmActivity::create(['organization_id' => $lead->organization_id, 'lead_id' => $lead->id, 'tipo' => 'email',
            'descripcion' => "Respondió: Re: Una página web\n\nSí me interesa, ¿cuánto cuesta?", 'mensaje_id' => '<mcp-prueba@x>', 'completada_at' => now()]);
        $token = $this->token(soloLectura: true);

        $respuestas = json_decode($this->herramienta($token, 'respuestas_recientes', ['limite' => 5])['content'][0]['text'], true);
        $this->assertSame($lead->id, $respuestas[0]['lead_id']);
        $this->assertStringContainsString('Sí me interesa', $respuestas[0]['texto']);

        $cifras = json_decode($this->herramienta($token, 'estadisticas_campanas', ['dias' => 7])['content'][0]['text'], true);
        $this->assertGreaterThanOrEqual(1, $cifras['por_campana']['pagina_web']['contestaron']);
        $this->assertArrayHasKey('León', $cifras['por_ciudad']);
    }

    public function test_prepara_la_muestra_web(): void
    {
        $lead = $this->lead(['sector' => 'Talleres y reparación']);

        $resultado = $this->herramienta($this->token(), 'preparar_muestra_web', ['id' => $lead->id, 'dominio' => 'ferreteriamcp.com']);

        $this->assertFalse($resultado['isError']);
        $url = json_decode($resultado['content'][0]['text'], true)['url'];
        $archivo = public_path('muestras/'.basename($url));
        $this->assertStringContainsString('contacto@ferreteriamcp.com', File::get($archivo));
        File::delete($archivo);
    }

    public function test_crea_un_prospecto_sin_duplicarlo(): void
    {
        $token = $this->token();
        $datos = ['empresa' => 'DESPACHO CONTABLE PRUEBA MCP', 'telefono' => '4490000001', 'municipio' => 'Aguascalientes',
            'giro' => 'Despacho contable', 'sector' => 'Servicios profesionales', 'origen' => 'Google Maps'];

        $primero = json_decode($this->herramienta($token, 'crear_prospecto', $datos)['content'][0]['text'], true);
        $this->assertTrue($primero['creado']);
        $lead = Lead::findOrFail($primero['id']);
        $this->assertSame('Aguascalientes', $lead->municipio);
        $this->assertSame('Despacho contable', $lead->giro);
        $this->assertSame('DESPACHO CONTABLE PRUEBA MCP', $lead->nombre);

        $segundo = json_decode($this->herramienta($token, 'crear_prospecto', $datos)['content'][0]['text'], true);
        $this->assertFalse($segundo['creado']);
        $this->assertSame($lead->id, $segundo['ya_existia']['lead_id']);
    }

    public function test_envia_un_borrador_y_lo_anota_en_la_bitacora(): void
    {
        config(['services.crm_envio.remitente' => 'contacto@empresa.test', 'mail.mailers.prospeccion' => ['transport' => 'array', 'password' => 'secreta']]);
        $lead = $this->lead();
        $borrador = CrmBorrador::create(['organization_id' => $lead->organization_id, 'lead_id' => $lead->id,
            'user_id' => $this->user->id, 'asunto' => 'Hola', 'cuerpo' => 'Te escribo para...']);

        $tools = collect($this->mcp($this->token(), 'tools/list')->json('result.tools'))->keyBy('name');
        $this->assertTrue($tools['enviar_borrador']['annotations']['openWorldHint']);

        $resultado = $this->herramienta($this->token(), 'enviar_borrador', ['borrador_id' => $borrador->id]);
        $this->assertFalse($resultado['isError'], $resultado['content'][0]['text']);
        $this->assertNotNull($borrador->fresh()->enviado_at);
        $enviado = \Illuminate\Support\Facades\Mail::mailer('prospeccion')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame('ferreteriamcp@hotmail.com', $enviado->getTo()[0]->getAddress());
        $this->assertTrue(CrmActivity::where('lead_id', $lead->id)->where('tipo', 'email')->exists());

        // Ya enviado, no sale otra vez.
        $this->assertTrue($this->herramienta($this->token(), 'enviar_borrador', ['borrador_id' => $borrador->id])['isError']);
    }

    public function test_no_envia_borradores_de_otra_empresa(): void
    {
        $otra = Organization::create(['name' => 'Otra MCP '.uniqid()]);
        $lead = $this->lead(['organization_id' => $otra->id]);
        $borrador = CrmBorrador::create(['organization_id' => $otra->id, 'lead_id' => $lead->id,
            'user_id' => $this->user->id, 'asunto' => 'Hola', 'cuerpo' => 'x']);

        $this->assertTrue($this->herramienta($this->token(), 'enviar_borrador', ['borrador_id' => $borrador->id])['isError']);
        $this->assertNull($borrador->fresh()->enviado_at);
    }

    public function test_herramienta_desconocida_es_error_del_protocolo(): void
    {
        $this->mcp($this->token(), 'tools/call', ['name' => 'enviar_correo', 'arguments' => []])
            ->assertJsonPath('error.code', -32602);
    }
}
