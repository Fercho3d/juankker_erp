<?php

namespace Tests\Feature;

use App\Mail\AvisoSeguridadMail;
use App\Models\Organization;
use App\Models\SatCredencial;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Panel de superadmin: entra a su panel y administra las cuentas de todas las empresas. */
class SuperadminCuentasTest extends TestCase
{
    use DatabaseTransactions;

    private User $super;

    private User $duena;

    private User $vendedor;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::create(['name' => 'Cliente '.uniqid(), 'plan' => 'profesional', 'subscription_status' => 'active', 'is_active' => true]);
        $nuevo = fn (string $nombre, array $mas = []) => User::create(['name' => $nombre, 'email' => uniqid().'@cuentas.test', 'password' => bcrypt('x'),
            'organization_id' => $this->org->id, 'activo' => true] + $mas);
        $this->duena = $nuevo('Dueña');
        $this->vendedor = $nuevo('Vendedor');
        $this->org->update(['owner_id' => $this->duena->id]);
        $this->super = $nuevo('Super', ['is_superadmin' => true]);
    }

    public function test_el_superadmin_solo_usa_su_panel_y_su_cuenta(): void
    {
        $this->assertSame(route('superadmin.dashboard'), $this->super->inicio());
        $this->actingAs($this->super)->get(route('crm.pendientes'))->assertRedirect(route('superadmin.dashboard'));
        $this->get(route('clientes.index'))->assertRedirect(route('superadmin.dashboard'));
        $this->get(route('superadmin.dashboard'))->assertOk()->assertSee('Usuarios')->assertSee('Empresas');
        $this->get(route('profile.edit'))->assertOk()->assertSee(__('Panel de superadmin'))->assertDontSee(__('Embudo'));

        // Un usuario normal no entra al panel
        $this->actingAs($this->duena)->get(route('superadmin.usuarios'))->assertForbidden();
        $this->post(route('superadmin.usuarios.activo', $this->vendedor))->assertForbidden();
    }

    public function test_administra_los_usuarios_de_cualquier_empresa(): void
    {
        $this->actingAs($this->super)->get(route('superadmin.usuarios', ['q' => $this->vendedor->email]))
            ->assertOk()->assertSee($this->vendedor->email)->assertSee($this->org->name)->assertDontSee($this->duena->email);

        // Desactivar y volver a activar
        $this->post(route('superadmin.usuarios.activo', $this->vendedor))->assertSessionHasNoErrors();
        $this->assertFalse($this->vendedor->fresh()->activo);
        $this->post(route('superadmin.usuarios.activo', $this->vendedor));
        $this->assertTrue($this->vendedor->fresh()->activo);

        // Corregir nombre y correo (sin chocar con otro); se le avisa al correo de antes
        Mail::fake();
        $antes = $this->vendedor->email;
        $this->put(route('superadmin.usuarios.update', $this->vendedor), ['name' => 'Vendedor 2', 'email' => $this->duena->email])
            ->assertSessionHasErrors('email');
        $this->put(route('superadmin.usuarios.update', $this->vendedor), ['name' => 'Vendedor 2', 'email' => 'nuevo-'.$this->vendedor->email])
            ->assertSessionHasNoErrors();
        $this->assertSame('Vendedor 2', $this->vendedor->fresh()->name);
        Mail::assertSent(AvisoSeguridadMail::class, fn ($m) => $m->hasTo($antes));

        // Quitarle los dos pasos a quien perdió su celular
        // (como `dos-pasos:quitar`, se lleva su e.firma guardada y se le avisa)
        $this->vendedor->forceFill(['dos_pasos_at' => now(), 'dos_pasos_secreto' => 'JBSWY3DPEHPK3PXP'])->save();
        SatCredencial::create(['user_id' => $this->vendedor->id, 'rfc' => 'XAXX010101000', 'nombre' => 'x', 'cer' => 'c', 'llave' => 'k', 'key_password_encrypted' => 'p']);
        $this->delete(route('superadmin.usuarios.dos-pasos', $this->vendedor))->assertSessionHasNoErrors();
        $this->assertFalse($this->vendedor->fresh()->tieneDosPasos());
        $this->assertFalse(SatCredencial::where('user_id', $this->vendedor->id)->exists());
        Mail::assertSent(AvisoSeguridadMail::class, 2);

        // Enlace para cambiar la contraseña
        Notification::fake();
        $this->post(route('superadmin.usuarios.contrasena', $this->vendedor))->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('password_reset_tokens')->where('email', $this->vendedor->fresh()->email)->exists());

        // Nunca a otro superadmin; todo queda en la actividad de la empresa
        $this->post(route('superadmin.usuarios.activo', $this->super))->assertForbidden();
        $this->get(route('superadmin.show', $this->org))->assertOk()->assertSee('superadmin usuario desactivado');
    }

    public function test_administra_la_empresa_titular_prueba_y_acceso(): void
    {
        $this->actingAs($this->super)->get(route('superadmin.index', ['q' => $this->vendedor->email]))->assertOk()->assertSee($this->org->name);

        // Suspender
        $this->put(route('superadmin.org.update', $this->org), ['name' => 'Cliente renombrado'])->assertSessionHasNoErrors();
        $this->assertSame(['Cliente renombrado', false], [$this->org->fresh()->name, $this->org->fresh()->is_active]);
        $this->actingAs($this->duena)->get(route('clientes.index'))->assertRedirect(route('pricing'));
        $this->actingAs($this->super)->put(route('superadmin.org.update', $this->org), ['name' => 'Cliente renombrado', 'is_active' => 1]);
        $this->assertTrue($this->org->fresh()->is_active);

        // Titular: sólo un usuario activo de la empresa
        $this->patch(route('superadmin.org.titular', $this->org), ['owner_id' => $this->super->id])->assertSessionHasErrors('owner_id');
        $this->patch(route('superadmin.org.titular', $this->org), ['owner_id' => $this->vendedor->id])->assertSessionHasNoErrors();
        $this->assertSame($this->vendedor->id, $this->org->fresh()->owner_id);

        // La prueba se suma a lo que le queda
        $this->org->update(['subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(5)]);
        $this->post(route('superadmin.subscription.trial', $this->org));
        $this->assertEqualsWithDelta(now()->addDays(5 + Organization::TRIAL_DAYS)->timestamp, $this->org->fresh()->trial_ends_at->timestamp, 5);
    }

    public function test_entra_como_un_usuario_y_regresa_a_su_panel(): void
    {
        $this->actingAs($this->super)->post(route('superadmin.impersonate', $this->duena))->assertRedirect($this->duena->inicio());
        $this->assertSame($this->duena->id, auth()->id());
        $this->get(route('profile.edit'))->assertSee(__('Volver al panel de superadmin'));

        $this->post(route('superadmin.stop-impersonating'))->assertRedirect(route('superadmin.show', $this->org));
        $this->assertSame($this->super->id, auth()->id());

        // No a un usuario desactivado ni a otro superadmin; sin haber entrado como alguien, no hace nada
        $this->vendedor->update(['activo' => false]);
        $this->post(route('superadmin.impersonate', $this->vendedor))->assertSessionHasErrors('usuario');
        $this->assertSame($this->super->id, auth()->id());
        $this->actingAs($this->duena)->post(route('superadmin.stop-impersonating'))->assertRedirect('/');
        $this->assertSame($this->duena->id, auth()->id());
    }
}
