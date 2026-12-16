<?php

namespace Tests\Feature;

use App\Jobs\EjecutarTarea;
use App\Mail\ResultadoTareaMail;
use App\Models\IaMovimiento;
use App\Models\Organization;
use App\Models\TareaEjecucion;
use App\Models\TareaProgramada;
use App\Models\User;
use App\Support\Ia\Agente;
use App\Support\Ia\SaldoIa;
use App\Support\Tareas\Programador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Corre sobre la base local: DatabaseTransactions deshace todo al terminar. */
class AsistenteIaTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Organization $org;

    /** @var array<int, array> parámetros que recibió el modelo falso */
    private array $pedidos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::find(1);
        $this->org = $this->user->organization;
        config(['ia.proveedor' => 'bedrock', 'ia.bedrock_api_key' => 'prueba', 'ia.modelo' => 'claude-opus-5-5', 'ia.margen' => 3, 'ia.iva' => 1, 'ia.cupo_mensual' => [$this->org->plan => 10]]);
        Cache::put('ia-tipo-cambio:'.now(SaldoIa::ZONA)->toDateString(), 20.0);
        $this->org->forceFill(['ia_saldo' => 0, 'ia_cupo' => 0, 'ia_cupo_periodo' => null])->save();
    }

    private function respuesta(array $content, string $stop = 'end_turn', int $entrada = 1000, int $salida = 500): object
    {
        return (object) [
            'model' => 'anthropic.claude-opus-5-5', 'stopReason' => $stop, 'content' => $content,
            'usage' => (object) ['inputTokens' => $entrada, 'outputTokens' => $salida, 'cacheReadInputTokens' => 0, 'cacheCreationInputTokens' => 0],
        ];
    }

    private function modelo(array $respuestas): void
    {
        $this->app->instance(Agente::class, new Agente(function (array $p) use (&$respuestas) {
            $this->pedidos[] = $p;

            return array_shift($respuestas);
        }));
    }

    public function test_cobra_el_costo_de_aws_por_tipo_de_cambio_y_margen(): void
    {
        // 1000 × $4 + 500 × $20 por millón = US$0.014 → × 20 × 3 = $0.84
        $this->assertEqualsWithDelta(0.014, SaldoIa::costoUsd('claude-opus-5-5', 1000, 500), 1e-9);
        $this->assertEqualsWithDelta(0.84, SaldoIa::precioMxn(0.014, 20), 1e-9);
    }

    public function test_haiku_cobra_tarifa_larga_arriba_de_100_mil_tokens(): void
    {
        $this->assertEqualsWithDelta(0.00035, SaldoIa::costoUsd('claude-haiku-5-5', 1000, 500), 1e-12);
        $this->assertEqualsWithDelta(0.1, SaldoIa::costoUsd('claude-haiku-5-5', 200_000, 0), 1e-12);
        // Haiku 4.5 tiene su propia tarifa y no cambia con prompts largos.
        $this->assertEqualsWithDelta(0.0035, SaldoIa::costoUsd('us.anthropic.claude-haiku-4-5-20251001-v1:0', 1000, 500), 1e-12);
        $this->assertEqualsWithDelta(0.2, SaldoIa::costoUsd('claude-haiku-4-5-20251001-v1:0', 200_000, 0), 1e-12);
    }

    public function test_el_cupo_del_mes_se_usa_antes_que_el_saldo_y_no_se_acumula(): void
    {
        $this->assertEqualsWithDelta(10, SaldoIa::disponible($this->org), 1e-9);
        $this->org->forceFill(['ia_saldo' => 5])->save();

        SaldoIa::cobrar($this->org, $this->user, 'claude-opus-5-5', (object) ['inputTokens' => 100000, 'outputTokens' => 0], 'chat'); // $24
        $this->org->refresh();
        $this->assertEqualsWithDelta(0, (float) $this->org->ia_cupo, 1e-9);
        $this->assertEqualsWithDelta(-9, (float) $this->org->ia_saldo, 1e-9);

        // Otro mes: el cupo vuelve a 10, sin lo del mes pasado.
        $this->org->forceFill(['ia_cupo' => 3, 'ia_cupo_periodo' => '2000-01'])->save();
        $this->assertEqualsWithDelta(1, SaldoIa::disponible($this->org), 1e-9);
    }

    public function test_el_chat_usa_herramientas_del_erp_y_cobra_cada_vuelta(): void
    {
        $this->modelo([
            $this->respuesta([(object) ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'resumen_del_negocio', 'input' => []]], 'tool_use'),
            $this->respuesta([(object) ['type' => 'text', 'text' => 'Vendiste **mucho**.']]),
        ]);

        $r = $this->actingAs($this->user)->postJson(route('asistente.mensaje'), ['texto' => '¿Cómo voy?'])->assertOk();

        $this->assertStringContainsString('<strong>mucho</strong>', $r->json('html'));
        $this->assertSame(['resumen_del_negocio'], $r->json('herramientas'));
        $this->assertEqualsWithDelta(1.68, $r->json('costo'), 1e-6);
        $this->assertSame(2, IaMovimiento::where('organization_id', $this->org->id)->where('tipo', 'consumo')->count());
        $resultado = $this->pedidos[1]['messages'][2]['content'][0];
        $this->assertSame('tu_1', $resultado['toolUseID']);
        $this->assertFalse($resultado['isError']);
        $this->assertSame('us.anthropic.claude-opus-5-5', $this->pedidos[0]['model']);

        // Cada respuesta muestra lo que costó, sus tokens y el modelo; arriba, el total.
        $this->assertStringContainsString('$1.68', $r->json('burbuja'));
        $this->assertStringContainsString('3,000 tokens', $r->json('burbuja'));
        $this->assertStringContainsString('Claude Opus 5.5', $r->json('burbuja'));
        $this->assertSame(['costo' => 1.68, 'tokens' => 3000, 'respuestas' => 1], $r->json('total'));
        $this->assertEqualsWithDelta(1.68, $r->json('mes.costo'), 1e-6);
        $this->actingAs($this->user)->get($r->json('url'))->assertOk()
            ->assertSee('Esta conversación')->assertSee('$1.68')->assertSee('Claude Opus 5.5');
    }

    public function test_por_omision_cobra_30_por_ciento_mas_iva(): void
    {
        config(['ia.margen' => 1.3, 'ia.iva' => 1.16]);
        // US$0.01 a $20: costo $0.20, más 30 % = $0.26, más IVA = $0.3016.
        $this->assertEqualsWithDelta(0.3016, SaldoIa::precioMxn(0.01, 20), 1e-9);
    }

    public function test_nombre_legible_del_modelo(): void
    {
        $this->assertSame('Claude Haiku 4.5', \App\Support\Ia\ClienteIa::nombre('us.anthropic.claude-haiku-4-5-20251001-v1:0'));
        $this->assertSame('Claude Sonnet 4.6', \App\Support\Ia\ClienteIa::nombre('anthropic.claude-sonnet-4-6'));
        $this->assertSame('Claude Opus 4.6', \App\Support\Ia\ClienteIa::nombre('us.anthropic.claude-opus-4-6-v1'));
        $this->assertSame('Claude Haiku 5.5', \App\Support\Ia\ClienteIa::nombre('claude-haiku-5-5'));
    }

    public function test_sin_saldo_no_llama_a_la_ia(): void
    {
        config(['ia.cupo_mensual' => []]);
        $this->modelo([]);

        $r = $this->actingAs($this->user)->postJson(route('asistente.mensaje'), ['texto' => 'Hola'])->assertOk();

        $this->assertStringContainsString('saldo', $r->json('html'));
        $this->assertSame([], $this->pedidos);
    }

    public function test_el_asistente_programa_una_tarea(): void
    {
        $this->modelo([
            $this->respuesta([(object) ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'programar_tarea', 'input' => [
                'nombre' => 'Ventas de la semana', 'tipo' => 'reporte', 'herramienta' => 'reporte_ventas', 'periodo' => 'semana',
                'frecuencia' => 'semanal', 'dia' => 1, 'hora' => '08:00',
            ]]], 'tool_use'),
            $this->respuesta([(object) ['type' => 'text', 'text' => 'Listo, cada lunes.']]),
        ]);

        $this->actingAs($this->user)->postJson(route('asistente.mensaje'), ['texto' => 'Cada lunes a las 8 mándame las ventas'])->assertOk();

        $tarea = TareaProgramada::where('user_id', $this->user->id)->latest('id')->firstOrFail();
        $this->assertSame('reporte_ventas', $tarea->herramienta);
        $this->assertSame(1, $tarea->proxima_at->setTimezone('America/Mexico_City')->dayOfWeekIso);
        $this->assertSame('08:00', $tarea->proxima_at->setTimezone('America/Mexico_City')->format('H:i'));
    }

    public function test_las_tareas_que_tocan_van_a_la_cola_una_sola_vez(): void
    {
        Queue::fake();
        $tarea = Programador::crear($this->user, ['nombre' => 'Aviso', 'tipo' => 'recordatorio', 'instrucciones' => 'Pagar la luz', 'frecuencia' => 'diaria', 'hora' => '09:00']);
        $tarea->update(['proxima_at' => now()->subMinute()]);

        $this->assertSame(1, Programador::despachar());
        $this->assertSame(0, Programador::despachar());

        Queue::assertPushedOn('tareas', EjecutarTarea::class);
        $this->assertTrue($tarea->fresh()->proxima_at->isFuture());
    }

    public function test_un_reporte_sin_ia_corre_y_llega_por_correo(): void
    {
        Mail::fake();
        $this->modelo([]);
        $tarea = Programador::crear($this->user, ['nombre' => 'Resumen', 'tipo' => 'reporte', 'herramienta' => 'resumen_del_negocio', 'frecuencia' => 'diaria']);
        $ejecucion = $tarea->ejecuciones()->create(['estado' => 'en_cola']);

        (new EjecutarTarea($ejecucion->id))->handle(app(Agente::class));

        $ejecucion->refresh();
        $this->assertSame('ok', $ejecucion->estado);
        $this->assertIsArray(json_decode($ejecucion->resultado, true));
        $this->assertSame([], $this->pedidos);
        Mail::assertSent(ResultadoTareaMail::class, fn ($m) => $m->hasTo($this->user->email));
        $this->assertStringContainsString('Resumen', (new ResultadoTareaMail($ejecucion->load('tarea')))->render());
    }

    public function test_una_tarea_con_ia_sólo_tiene_herramientas_de_consulta(): void
    {
        Mail::fake();
        $this->modelo([$this->respuesta([(object) ['type' => 'text', 'text' => 'Informe listo.']])]);
        $tarea = Programador::crear($this->user, ['nombre' => 'Análisis', 'tipo' => 'ia', 'instrucciones' => 'Analiza las ventas', 'frecuencia' => 'diaria']);
        $ejecucion = $tarea->ejecuciones()->create(['estado' => 'en_cola']);

        (new EjecutarTarea($ejecucion->id))->handle(app(Agente::class));

        $nombres = collect($this->pedidos[0]['tools'])->pluck('name');
        $this->assertNotContains('programar_tarea', $nombres);
        $this->assertNotContains('enviar_borrador', $nombres);
        $this->assertSame('ok', $ejecucion->fresh()->estado);
        $this->assertGreaterThan(0, $ejecucion->fresh()->costo);
    }

    public function test_una_recarga_se_abona_una_sola_vez(): void
    {
        $this->assertTrue(SaldoIa::abonar($this->org, 250, 'stripe:cs_prueba'));
        $this->assertFalse(SaldoIa::abonar($this->org, 250, 'stripe:cs_prueba'));
        $this->assertEqualsWithDelta(250, (float) $this->org->fresh()->ia_saldo, 1e-9);
    }

    public function test_las_pantallas_cargan(): void
    {
        $this->actingAs($this->user)->get(route('asistente.index'))->assertOk()->assertSee('Asistente IA');
        $this->actingAs($this->user)->get(route('asistente.saldo'))->assertOk()->assertSee('Saldo de IA');
        $this->actingAs($this->user)->get(route('tareas.index'))->assertOk()->assertSee('Tareas programadas');
    }

    public function test_el_superadmin_ve_la_ganancia(): void
    {
        $admin = User::all()->first(fn (User $u) => $u->isSuperadmin());
        if (! $admin) {
            $this->markTestSkipped('No hay superadmin en la base local.');
        }
        SaldoIa::cobrar($this->org, $this->user, 'claude-opus-5-5', (object) ['inputTokens' => 1000, 'outputTokens' => 500], 'chat');

        $this->actingAs($admin)->get(route('superadmin.ia'))->assertOk()->assertSee('Ganancia')->assertSee('$0.56');

        $this->actingAs($admin)->post(route('superadmin.ia.ajuste'), ['organization_id' => $this->org->id, 'monto' => 200])->assertRedirect();
        $this->assertEqualsWithDelta(200, (float) $this->org->fresh()->ia_saldo, 1e-9);
        $this->actingAs($this->user)->post(route('superadmin.ia.ajuste'), ['organization_id' => $this->org->id, 'monto' => 200]);
        $this->assertEqualsWithDelta(200, (float) $this->org->fresh()->ia_saldo, 1e-9);
    }

    public function test_no_ve_tareas_de_otro_usuario(): void
    {
        $otro = User::where('id', '!=', $this->user->id)->firstOrFail();
        $tarea = Programador::crear($otro, ['nombre' => 'Ajena', 'tipo' => 'recordatorio', 'instrucciones' => 'x', 'frecuencia' => 'diaria']);

        $this->actingAs($this->user)->delete(route('tareas.destroy', $tarea))->assertNotFound();
    }
}
