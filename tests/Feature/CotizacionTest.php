<?php

namespace Tests\Feature;

use App\Mail\SolicitudCotizacionMail;
use App\Models\Plan;
use App\Models\SolicitudCotizacion;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Desarrollo a la medida y servidor dedicado se cotizan con un formulario (con captcha); el anual es un mes gratis. */
class CotizacionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_la_portada_y_precios_llevan_al_formulario(): void
    {
        foreach (['welcome', 'pricing'] as $ruta) {
            $this->get(route($ruta))->assertOk()->assertSee(route('cotizar', ['tipo' => 'desarrollo']))->assertSee(route('cotizar', ['tipo' => 'servidor']))
                ->assertSee('Desarrollo a la medida');
        }
        $this->get(route('cotizar', ['tipo' => 'servidor']))->assertOk()->assertSee('value="servidor" checked', false);
    }

    public function test_pide_captcha_y_avisa_a_soporte(): void
    {
        Mail::fake();
        $datos = ['tipo' => 'desarrollo', 'nombre' => 'Ana Ruiz', 'empresa' => 'Aceros del Bajío', 'correo' => 'ana@aceros.test',
            'mensaje' => 'Queremos conectar nuestro sistema de producción con el ERP.', 'acepto' => '1'];

        config(['services.turnstile.secret' => 'secreto', 'services.turnstile.site' => 'sitio']);
        $this->post(route('cotizar.store'), $datos)->assertSessionHasErrors('cf-turnstile-response');
        $this->assertSame(0, SolicitudCotizacion::where('correo', 'ana@aceros.test')->count());

        config(['services.turnstile.secret' => null, 'services.turnstile.site' => null]);
        $this->post(route('cotizar.store'), $datos)->assertRedirect(route('cotizar', ['tipo' => 'desarrollo']));
        $s = SolicitudCotizacion::where('correo', 'ana@aceros.test')->sole();
        Mail::assertSent(SolicitudCotizacionMail::class, fn ($m) => $m->build() && $m->hasTo(config('legal.correo')) && $m->hasReplyTo('ana@aceros.test'));
        Mail::assertSent(SolicitudCotizacionMail::class, 1); // nada al correo que escribieron

        $admin = User::where('is_superadmin', true)->firstOrFail();
        $this->actingAs($admin)->get(route('superadmin.cotizaciones'))->assertOk()->assertSee('Aceros del Bajío');
        $this->actingAs($admin)->post(route('superadmin.cotizaciones.atender', $s))->assertRedirect();
        $this->assertNotNull($s->fresh()->atendida_at);
    }

    public function test_el_anual_se_anuncia_con_un_mes_gratis(): void
    {
        $plan = Plan::where('activo', true)->where('visible', true)->where('solo_anual', false)->where('price', '>', 0)->orderBy('orden')->firstOrFail();
        $this->get(route('pricing'))->assertSee(number_format($plan->precioAnual(), 0))->assertSee('1 mes gratis');
    }
}
