<?php

namespace Tests\Feature;

use App\Jobs\ResponderWhatsApp;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsappConversacion;
use App\Models\WhatsappCuenta;
use App\Support\WhatsApp\Asistente;
use App\Support\WhatsApp\Persona;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private WhatsappCuenta $cuenta;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.activo' => true]);
        $this->user = User::find(1);
        $this->cuenta = WhatsappCuenta::deOrganizacion($this->user->organization);
        $this->cuenta->update([
            'phone_number_id' => '1234567890', 'token' => 'token-de-prueba', 'app_secret' => 'secreto-de-prueba', 'activo' => true,
        ]);
    }

    private function payload(string $id = 'wamid.1', string $texto = 'Hola, ¿tienen aceite?', string $numero = '1234567890'): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => $numero],
            'contacts' => [['wa_id' => '5214491234567', 'profile' => ['name' => 'Ana']]],
            'messages' => [['id' => $id, 'from' => '5214491234567', 'type' => 'text', 'text' => ['body' => $texto]]],
        ]]]]]];
    }

    private function postFirmado(array $payload, string $secreto = 'secreto-de-prueba')
    {
        $cuerpo = json_encode($payload);

        return $this->call('POST', '/api/whatsapp/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $cuerpo, $secreto),
        ], $cuerpo);
    }

    private function conversacion(): WhatsappConversacion
    {
        return WhatsappConversacion::firstOrCreate(
            ['whatsapp_cuenta_id' => $this->cuenta->id, 'telefono' => '5214491234567'],
            ['organization_id' => $this->cuenta->organization_id, 'nombre' => 'Ana'],
        );
    }

    private function asistenteQueContesta(?string $texto): void
    {
        $this->mock(Asistente::class)->shouldReceive('responder')->andReturn($texto);
    }

    public function test_meta_verifica_el_webhook_solo_con_el_token_de_una_cuenta(): void
    {
        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token='.$this->cuenta->verify_token.'&hub.challenge=reto123')
            ->assertOk()->assertSeeText('reto123');
        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=otro&hub.challenge=reto123')->assertForbidden();
    }

    public function test_rechaza_mensajes_con_firma_invalida(): void
    {
        Bus::fake();

        $this->postFirmado($this->payload(), 'secreto-equivocado')->assertForbidden();

        $this->assertDatabaseMissing('whatsapp_mensajes', ['wa_id' => 'wamid.1']);
        Bus::assertNothingDispatched();
    }

    public function test_guarda_el_mensaje_una_vez_y_despacha_la_respuesta(): void
    {
        Bus::fake();

        $this->postFirmado($this->payload())->assertOk();
        $this->postFirmado($this->payload())->assertOk(); // Meta reintenta

        $conversacion = $this->conversacion();
        $this->assertSame('Ana', $conversacion->nombre);
        $this->assertSame(1, $conversacion->mensajes()->count());
        Bus::assertDispatchedAfterResponseTimes(ResponderWhatsApp::class, 1);
    }

    public function test_ignora_numeros_de_cuentas_apagadas(): void
    {
        Bus::fake();
        $this->cuenta->update(['activo' => false]);

        $this->postFirmado($this->payload())->assertForbidden();

        Bus::assertNothingDispatched();
    }

    public function test_contesta_por_whatsapp_al_numero_sin_el_1_de_mexico(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.r']]])]);
        $this->asistenteQueContesta('Sí, tenemos *aceite 5W30*.');
        $conversacion = $this->conversacion();
        $conversacion->mensajes()->create(['rol' => 'cliente', 'texto' => '¿Tienen aceite?']);

        (new ResponderWhatsApp($conversacion->id))->handle(app(Asistente::class));

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/1234567890/messages')
            && $r['to'] === '524491234567' && $r['text']['body'] === 'Sí, tenemos *aceite 5W30*.'
            && $r->hasHeader('Authorization', 'Bearer token-de-prueba'));
        $this->assertDatabaseHas('whatsapp_mensajes', ['whatsapp_conversacion_id' => $conversacion->id, 'rol' => 'asistente']);
    }

    public function test_no_contesta_mientras_la_atiende_una_persona(): void
    {
        Http::fake();
        $this->mock(Asistente::class)->shouldNotReceive('responder');
        $conversacion = $this->conversacion();
        $conversacion->update(['humano_hasta' => now()->addHour()]);

        (new ResponderWhatsApp($conversacion->id))->handle(app(Asistente::class));

        Http::assertNothingSent();
    }

    public function test_pasar_a_persona_deja_al_cliente_en_el_crm_y_pausa_al_asistente(): void
    {
        Mail::fake();
        $conversacion = $this->conversacion();

        Persona::avisar($conversacion, 'Quiere comprar', 'Ana quiere 4 litros de aceite 5W30 para mañana.');

        $lead = Lead::find($conversacion->refresh()->lead_id);
        $this->assertSame('WhatsApp', $lead->origen);
        $this->assertSame('+5214491234567', $lead->telefono);
        $this->assertSame('Contestar su WhatsApp', $lead->proxima_accion);
        $this->assertStringContainsString('4 litros', $lead->activities()->first()->descripcion);
        $this->assertTrue($conversacion->conPersona());
    }

    public function test_el_catalogo_solo_muestra_productos_de_la_empresa(): void
    {
        $otra = Organization::create(['name' => 'Otra empresa '.uniqid()]);
        foreach ([$this->user->organization_id => 'Aceite 5W30 Mío', $otra->id => 'Aceite 5W30 Ajeno'] as $org => $nombre) {
            Product::create(['organization_id' => $org, 'nombre' => $nombre, 'codigo' => uniqid(), 'unidad_medida' => 'litro',
                'tipo_producto' => 'simple', 'precio_venta' => 185, 'activo' => true]);
        }

        $resultado = Asistente::buscarProductos($this->user->organization_id, 'aceite 5w30');

        $this->assertStringContainsString('Aceite 5W30 Mío', $resultado);
        $this->assertStringContainsString('$185.00', $resultado);
        $this->assertStringNotContainsString('Ajeno', $resultado);
    }

    public function test_el_simulador_contesta_sin_mandar_nada_a_meta(): void
    {
        Http::fake();
        $this->asistenteQueContesta('¡Hola! ¿En qué te ayudo?');

        $this->actingAs($this->user)->postJson(route('crm.whatsapp.probar'), ['texto' => 'Hola'])
            ->assertOk()->assertJson(['respuesta' => '¡Hola! ¿En qué te ayudo?', 'persona' => false]);

        Http::assertNothingSent();
        $prueba = WhatsappConversacion::where('telefono', WhatsappConversacion::PRUEBA.$this->user->id)->first();
        $this->assertSame(2, $prueba->mensajes()->count());

        $this->actingAs($this->user)->deleteJson(route('crm.whatsapp.reiniciar'))->assertOk();
        $this->assertModelMissing($prueba);
    }

    public function test_guarda_las_llaves_cifradas_y_no_las_muestra(): void
    {
        $this->actingAs($this->user)->put(route('crm.whatsapp.update'), [
            'nombre_negocio' => 'Refaccionaria Demo', 'info_negocio' => 'Abrimos de 9 a 7.',
            'phone_number_id' => '1234567890', 'token' => 'token-nuevo', 'app_secret' => '', 'pausa_horas' => 2, 'activo' => 1,
        ])->assertSessionHasNoErrors();

        $cuenta = $this->cuenta->refresh();
        $this->assertSame('token-nuevo', $cuenta->token);
        $this->assertSame('secreto-de-prueba', $cuenta->app_secret); // vacío deja la que estaba
        $this->assertSame(120, $cuenta->pausa_minutos);
        $this->assertStringNotContainsString('token-nuevo', \DB::table('whatsapp_cuentas')->where('id', $cuenta->id)->value('token'));

        $this->actingAs($this->user)->get(route('crm.whatsapp'))->assertOk()
            ->assertSee('Refaccionaria Demo')->assertDontSee('token-nuevo')->assertDontSee('secreto-de-prueba');
    }

    public function test_solo_un_administrador_cambia_la_configuracion(): void
    {
        Role::paraOrganizacion($this->user->organization_id);
        $vendedor = User::create([
            'name' => 'Vendedor '.uniqid(), 'email' => uniqid().'@prueba.test', 'password' => bcrypt('Secreta123'),
            'organization_id' => $this->user->organization_id,
            'role_id' => Role::deOrganizacion($this->user->organization_id)->where('nombre', 'Vendedor')->firstOrFail()->id,
        ]);

        $this->actingAs($vendedor)->put(route('crm.whatsapp.update'), ['nombre_negocio' => 'X', 'pausa_horas' => 1])->assertForbidden();
    }

    public function test_apagado_no_aparece_en_el_menu_ni_abre_la_pantalla(): void
    {
        config(['services.whatsapp.activo' => false]);

        $this->actingAs($this->user)->get(route('crm.whatsapp'))->assertNotFound();
        $this->actingAs($this->user)->get(route('crm.pendientes'))->assertDontSee(route('crm.whatsapp'));
    }
}
