<?php

namespace Tests\Feature;

use App\Mail\CodigoAccesoMail;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Entrar sin contraseña con un código de 6 dígitos al correo. */
class LoginCodigoTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.turnstile.secret' => null, 'services.turnstile.site' => null]);
        $org = Organization::create(['name' => 'Empresa '.uniqid(), 'plan' => 'basico', 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Ana', 'email' => uniqid().'@codigo.test', 'password' => bcrypt('larga-y-secreta'),
            'organization_id' => $org->id, 'activo' => true]);
    }

    private function pedir(string $email): string
    {
        $this->post('/login/codigo', ['email' => strtoupper($email)])->assertRedirect('/login/codigo/verificar')->assertSessionHasNoErrors();
        $codigo = null;
        Mail::assertSent(CodigoAccesoMail::class, function ($m) use ($email, &$codigo) {
            $codigo = $m->codigo;

            return $m->hasTo($email);
        });

        return $codigo;
    }

    public function test_entra_con_el_codigo_del_correo_y_sirve_una_vez(): void
    {
        $this->get('/login')->assertSee('Entrar con un código al correo');
        $codigo = $this->pedir($this->user->email);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $codigo);
        $this->get('/login/codigo/verificar')->assertSee($this->user->email);

        $this->post('/login/codigo/verificar', ['codigo' => $codigo === '000000' ? '111111' : '000000'])->assertSessionHasErrors('codigo');
        $this->assertGuest();
        $this->post('/login/codigo/verificar', ['codigo' => substr($codigo, 0, 3).' '.substr($codigo, 3)])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->user);
        $this->assertNotNull($this->user->fresh()->email_verified_at);

        // Ya usado: no queda nada que verificar
        auth()->logout();
        $this->post('/login/codigo/verificar', ['codigo' => $codigo])->assertRedirect('/login/codigo');
        $this->assertGuest();
    }

    public function test_correo_sin_cuenta_responde_igual_sin_mandar_nada(): void
    {
        $this->post('/login/codigo', ['email' => 'nadie@codigo.test'])->assertRedirect('/login/codigo/verificar')
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Si nadie@codigo.test tiene cuenta'));
        Mail::assertNothingSent();
        $this->post('/login/codigo/verificar', ['codigo' => '123456'])->assertSessionHasErrors('codigo');
        $this->assertGuest();

        // Desactivado: tampoco
        $this->user->update(['activo' => false]);
        $this->post('/login/codigo', ['email' => $this->user->email]);
        Mail::assertNothingSent();
    }

    public function test_cinco_intentos_por_codigo_y_tres_codigos_por_correo(): void
    {
        $codigo = $this->pedir($this->user->email);
        $malo = $codigo === '999999' ? '888888' : '999999';
        for ($i = 0; $i < 4; $i++) {
            $this->post('/login/codigo/verificar', ['codigo' => $malo])->assertSessionHasErrors('codigo');
        }
        // El quinto fallo bloquea la cuenta desde esta IP (mismo bloqueo que la contraseña)
        $this->post('/login/codigo/verificar', ['codigo' => $malo]);
        $this->post('/login/codigo/verificar', ['codigo' => $codigo])->assertSessionHasErrors('codigo');
        $this->assertGuest();

        $this->post('/login/codigo', ['email' => $this->user->email])->assertSessionHasErrors('email');
    }

    public function test_limite_de_codigos_por_correo(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('/login/codigo', ['email' => $this->user->email])->assertSessionHasNoErrors();
        }
        $this->post('/login/codigo', ['email' => $this->user->email])->assertSessionHasErrors('email');
        Mail::assertSent(CodigoAccesoMail::class, 3);
    }

    public function test_con_dos_pasos_pide_tambien_el_de_la_app(): void
    {
        DosPasosTest::conDosPasos($this->user);
        $codigo = $this->pedir($this->user->email);
        $this->post('/login/codigo/verificar', ['codigo' => $codigo])->assertRedirect(route('login.dos-pasos'));
        $this->assertGuest();
    }
}
