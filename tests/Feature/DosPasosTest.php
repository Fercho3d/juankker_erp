<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SatCredencial;
use App\Models\User;
use App\Support\Boveda;
use App\Support\Totp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Verificación en dos pasos (TOTP) y su uso para proteger la e.firma. */
class DosPasosTest extends TestCase
{
    use DatabaseTransactions;

    private const SECRETO = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.turnstile.secret' => null, 'services.turnstile.site' => null]);
    }

    public static function conDosPasos(User $user): User
    {
        $user->forceFill(['dos_pasos_secreto' => self::SECRETO, 'dos_pasos_at' => now(), 'dos_pasos_paso' => null])->save();

        return $user;
    }

    private static function codigo(int $desfase = 0): string
    {
        return Totp::codigo(self::SECRETO, intdiv(time(), 30) + $desfase);
    }

    private function usuario(string $plan = 'profesional'): User
    {
        $org = Organization::create(['name' => 'Dos pasos '.uniqid(), 'plan' => $plan, 'subscription_status' => 'active']);

        return User::create(['name' => 'Dueña', 'email' => uniqid().'@prueba.test', 'password' => bcrypt('Secreta123'),
            'organization_id' => $org->id, 'activo' => true]);
    }

    public function test_los_codigos_siguen_el_estandar_de_las_apps(): void
    {
        // Vectores del RFC 6238 (SHA-1), recortados a 6 dígitos.
        $rfc = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::codigo($rfc, 1));
        $this->assertSame('081804', Totp::codigo($rfc, 37037036));
        $this->assertSame(32, strlen(Totp::nuevoSecreto()));
    }

    public function test_un_codigo_no_se_puede_usar_dos_veces(): void
    {
        $user = self::conDosPasos($this->usuario());

        $this->assertTrue($user->codigoDosPasosValido(self::codigo()));
        $this->assertFalse($user->fresh()->codigoDosPasosValido(self::codigo()));
        $this->assertFalse($user->fresh()->codigoDosPasosValido(self::codigo(-1)), 'tampoco uno anterior');
    }

    public function test_el_secreto_se_guarda_cifrado(): void
    {
        $user = self::conDosPasos($this->usuario());
        $crudo = DB::table('users')->where('id', $user->id)->value('dos_pasos_secreto');

        $this->assertTrue(Boveda::esSobre($crudo));
        $this->assertStringNotContainsString(self::SECRETO, $crudo);
        $this->assertArrayNotHasKey('dos_pasos_secreto', $user->toArray());
    }

    public function test_se_activa_escaneando_y_confirmando_un_codigo(): void
    {
        $user = $this->usuario();
        $this->actingAs($user)->get('/seguridad/dos-pasos')->assertOk()->assertSee('<svg', false);
        $secreto = session('dos_pasos.nuevo');

        $this->post('/seguridad/dos-pasos', ['codigo' => '000000'])->assertSessionHasErrors('codigo');
        $this->assertFalse($user->fresh()->tieneDosPasos());

        $this->post('/seguridad/dos-pasos', ['codigo' => Totp::codigo($secreto, intdiv(time(), 30))])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->tieneDosPasos());
        Mail::assertSentCount(1);
    }

    public function test_con_dos_pasos_la_contrasena_sola_no_basta_para_entrar(): void
    {
        $user = self::conDosPasos($this->usuario());

        $this->post('/login', ['email' => $user->email, 'password' => 'Secreta123'])->assertRedirect(route('login.dos-pasos'));
        $this->assertGuest();

        $this->post('/login/dos-pasos', ['codigo' => '123456'])->assertSessionHasErrors('codigo');
        $this->assertGuest();

        $this->post('/login/dos-pasos', ['codigo' => self::codigo()]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_sin_dos_pasos_entra_como_siempre(): void
    {
        $user = $this->usuario();
        $this->post('/login', ['email' => $user->email, 'password' => 'Secreta123']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_el_codigo_al_entrar_tiene_limite_de_intentos(): void
    {
        $user = self::conDosPasos($this->usuario());
        RateLimiter::clear('dos-pasos:login:'.$user->id);
        $this->post('/login', ['email' => $user->email, 'password' => 'Secreta123']);

        foreach (range(1, 5) as $i) {
            $this->post('/login/dos-pasos', ['codigo' => '000000']);
        }
        $this->post('/login/dos-pasos', ['codigo' => self::codigo()])->assertSessionHasErrors('codigo');
        $this->assertGuest();
        RateLimiter::clear('dos-pasos:login:'.$user->id);
    }

    public function test_la_efirma_exige_dos_pasos_y_confirmacion_reciente(): void
    {
        $user = $this->usuario();
        $this->actingAs($user)->get('/sat/descarga')->assertRedirect(route('dos-pasos.mostrar'));

        self::conDosPasos($user);
        $this->get('/sat/descarga')->assertOk()->assertSee(__('Confirma que eres tú'));
        $this->post('/sat/credencial', ['key_password' => 'x'])->assertRedirect(route('sat.index'));

        $this->post('/sat/confirmar', ['codigo' => '111111'])->assertSessionHasErrors('codigo');
        $this->post('/sat/confirmar', ['codigo' => self::codigo()])->assertRedirect(route('sat.index'));
        $this->get('/sat/descarga')->assertOk()->assertDontSee(__('Confirma que eres tú'));

        $this->travel(16)->minutes();
        $this->get('/sat/descarga')->assertSee(__('Confirma que eres tú'));
    }

    public function test_la_confirmacion_pide_captcha_y_no_pasa_si_cloudflare_no_contesta(): void
    {
        config(['services.turnstile.secret' => 'secreto', 'services.turnstile.site' => 'sitio']);
        Http::fake(['challenges.cloudflare.com/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('caído')]);
        $this->actingAs(self::conDosPasos($this->usuario()));

        $this->post('/sat/confirmar', ['codigo' => self::codigo()])->assertSessionHasErrors('cf-turnstile-response');
        $this->post('/sat/confirmar', ['codigo' => self::codigo(), 'cf-turnstile-response' => 'token'])
            ->assertSessionHasErrors('cf-turnstile-response');
        $this->assertNull(session('efirma.confirmada_at'));
    }

    public function test_el_captcha_del_login_no_se_salta_omitiendo_el_campo(): void
    {
        config(['services.turnstile.secret' => 'secreto']);
        $user = $this->usuario();

        $this->post('/login', ['email' => $user->email, 'password' => 'Secreta123'])->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();
    }

    public function test_soporte_entrando_como_el_cliente_no_puede_usar_su_efirma(): void
    {
        $this->actingAs(self::conDosPasos($this->usuario()))
            ->withSession(['impersonator_id' => 1, 'efirma.confirmada_at' => now()->timestamp])
            ->get('/sat/descarga')->assertForbidden();
    }

    public function test_guardar_la_efirma_exige_el_permiso_expreso(): void
    {
        $this->actingAs(self::conDosPasos($this->usuario()))->withSession(['efirma.confirmada_at' => now()->timestamp])
            ->from('/sat/descarga')->post('/sat/credencial', ['key_password' => 'x',
                'cer_file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('a.cer', 'x'),
                'key_file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('a.key', 'x')])
            ->assertSessionHasErrors('acepto_resguardo');
    }

    public function test_no_se_desactiva_con_una_efirma_guardada(): void
    {
        $user = self::conDosPasos($this->usuario());
        SatCredencial::create(['user_id' => $user->id, 'rfc' => 'XAXX010101000', 'nombre' => 'x', 'cer' => 'c', 'llave' => 'k', 'key_password_encrypted' => 'p']);

        $this->actingAs($user)->delete('/seguridad/dos-pasos', ['current_password' => 'Secreta123', 'codigo' => self::codigo()])
            ->assertSessionHasErrors('codigo');
        $this->assertTrue($user->fresh()->tieneDosPasos());
    }
}
