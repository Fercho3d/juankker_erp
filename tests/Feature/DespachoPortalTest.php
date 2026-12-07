<?php

namespace Tests\Feature;

use App\Mail\PortalEnlaceMail;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\PortalAcceso;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Portal del cliente del despacho: invitación, entrada con enlace de un solo uso, sólo lectura y aislamiento. */
class DespachoPortalTest extends TestCase
{
    use DatabaseTransactions;

    private function despacho(string $rfc = 'CACX7605101P8', string $nombre = 'Cliente Uno'): array
    {
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho Contable '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => $rfc, 'razon_social' => $nombre]);

        return [$user, Contribuyente::where('organization_id', $org->id)->where('rfc', $rfc)->firstOrFail()];
    }

    /** Invita y regresa el enlace que llegó por correo. */
    private function invitar(User $user, Contribuyente $c, string $email = 'duena@cliente.test'): string
    {
        Mail::fake();
        $this->actingAs($user)->post("/despacho/{$c->id}/portal", ['nombre' => 'Dueña', 'email' => $email])->assertSessionHasNoErrors();
        $enlace = null;
        Mail::assertSent(PortalEnlaceMail::class, function ($m) use ($email, &$enlace) {
            $enlace = $m->enlace;

            return $m->hasTo($email) && $m->invitacion !== null;
        });

        return $enlace;
    }

    private function comoCliente(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    public function test_el_cliente_entra_con_el_enlace_y_ve_su_contabilidad(): void
    {
        Storage::fake('local');
        [$user, $c] = $this->despacho();
        $this->post("/despacho/{$c->id}/importar", ['archivos' => [UploadedFile::fake()->createWithContent('f.xml',
            DespachoContableTest::cfdi(['emisor' => 'CACX7605101P8', 'receptor' => 'XAXX010101000', 'nombreEmisor' => 'CLIENTE UNO', 'nombreReceptor' => 'PUBLICO', 'fecha' => '2026-11-10T10:00:00']))]]);
        $this->get("/despacho/{$c->id}?ver=portal")->assertOk()->assertSee(__('Todavía nadie tiene acceso.'));
        $enlace = $this->invitar($user, $c);
        $this->get("/despacho/{$c->id}?ver=portal")->assertSee('duena@cliente.test')->assertSee(__('Nunca'));

        $this->comoCliente();
        $this->get('/portal/inicio')->assertRedirect(route('portal.login'));
        $this->get($enlace)->assertRedirect(route('portal.inicio'));
        $this->get('/portal/inicio')->assertRedirect(route('portal.show', $c->id));
        $this->get("/portal/{$c->id}?mes=2026-11")->assertOk()->assertSee('Cliente Uno')->assertSee(__('Utilidad neta'))->assertSee('1,000.00');
        $this->get("/portal/{$c->id}?ver=balance&mes=2026-11")->assertOk()->assertSee(__('Total activo'));
        $this->get("/portal/{$c->id}?ver=impuestos&mes=2026-11")->assertOk()->assertSee(__('IVA del mes'))->assertSee('$160');
        $this->get("/portal/{$c->id}?ver=cfdi&mes=2026-11")->assertOk()->assertSee('PUBLICO');
        $this->assertNotNull(PortalAcceso::where('contribuyente_id', $c->id)->value('ultimo_acceso_at'));

        // La sesión del portal no abre el ERP, y el enlace ya no sirve otra vez
        $this->get("/despacho/{$c->id}")->assertRedirect();
        $this->assertGuest();
        $this->post('/portal/salir');
        $this->get($enlace)->assertRedirect(route('portal.login'))->assertSessionHasErrors('email');
    }

    public function test_pedir_enlace_no_revela_si_el_correo_tiene_acceso_y_el_enlace_vence(): void
    {
        [$user, $c] = $this->despacho();
        $this->invitar($user, $c);
        $this->comoCliente();

        Mail::fake();
        $this->post('/portal', ['email' => 'nadie@otro.test'])->assertSessionHas('status');
        Mail::assertNothingSent();
        $this->post('/portal', ['email' => 'DUENA@cliente.test'])->assertSessionHas('status');
        $enlace = null;
        Mail::assertSent(PortalEnlaceMail::class, function ($m) use (&$enlace) {
            $enlace = $m->enlace;

            return $m->invitacion === null;
        });

        DB::table('portal_enlaces')->update(['expira_at' => now()->subMinute()]);
        $this->get($enlace)->assertRedirect(route('portal.login'))->assertSessionHasErrors('email');
    }

    public function test_cada_cliente_ve_sólo_lo_suyo_y_quitar_el_acceso_lo_saca(): void
    {
        [$user, $c] = $this->despacho();
        [$otroUser, $ajeno] = $this->despacho('PEPJ800101AB1', 'Empresa Ajena');
        $enlace = $this->invitar($user, $c);

        // Otro despacho no puede dar ni quitar acceso a un contribuyente que no es suyo
        $this->actingAs($otroUser)->post("/despacho/{$c->id}/portal", ['nombre' => 'X', 'email' => 'x@x.test'])->assertNotFound();
        $acceso = PortalAcceso::where('contribuyente_id', $c->id)->firstOrFail();
        $this->actingAs($otroUser)->delete("/despacho/{$ajeno->id}/portal", ['acceso' => $acceso->id])->assertSessionHasErrors('acceso');
        $this->assertTrue(PortalAcceso::whereKey($acceso->id)->exists());

        $this->comoCliente();
        $this->get($enlace);
        $this->get("/portal/{$ajeno->id}")->assertNotFound();
        $this->get("/portal/{$c->id}")->assertOk()->assertDontSee('Empresa Ajena');

        // El despacho le quita el acceso: la sesión deja de servir
        $this->actingAs($user)->delete("/despacho/{$c->id}/portal", ['acceso' => $acceso->id])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->get("/portal/{$c->id}")->assertRedirect(route('portal.login'));
    }
}
