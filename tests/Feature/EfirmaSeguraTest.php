<?php

namespace Tests\Feature;

use App\Casts\EnBoveda;
use App\Models\Organization;
use App\Models\PacCuenta;
use App\Models\SatCredencial;
use App\Models\User;
use App\Support\Boveda;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * La e.firma, los CSD y las credenciales del PAC van cifrados con la bóveda
 * (llave propia, fuera del proyecto), y la descarga del SAT es desde Profesional.
 */
class EfirmaSeguraTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Boveda::olvidarLlave();
        parent::tearDown();
    }

    private function usuarioConPlan(string $plan): User
    {
        $org = Organization::create(['name' => 'SAT '.uniqid(), 'plan' => $plan, 'subscription_status' => 'active']);

        return User::create(['name' => 'Contador', 'email' => uniqid().'@prueba.test', 'password' => bcrypt('Secreta123'),
            'organization_id' => $org->id, 'activo' => true]);
    }

    public function test_la_boveda_cifra_y_ata_cada_valor_a_su_campo(): void
    {
        $sobre = Boveda::cifrar('llave privada', 'sat_credenciales.llave');

        $this->assertStringStartsWith('bv1.', $sobre);
        $this->assertStringNotContainsString('llave privada', $sobre);
        $this->assertNotSame($sobre, Boveda::cifrar('llave privada', 'sat_credenciales.llave'), 'cada cifrado lleva su nonce');
        $this->assertSame('llave privada', Boveda::descifrar($sobre, 'sat_credenciales.llave'));

        $this->expectException(RuntimeException::class);
        Boveda::descifrar($sobre, 'pac_cuentas.csd_key'); // copiado a otro campo no abre
    }

    public function test_un_secreto_alterado_no_abre(): void
    {
        $sobre = Boveda::cifrar('contraseña', 'x.y');
        $crudo = base64_decode(explode('.', $sobre, 3)[2]);
        $crudo[strlen($crudo) - 1] = chr(ord($crudo[strlen($crudo) - 1]) ^ 1);

        $this->expectException(RuntimeException::class);
        Boveda::descifrar('bv1.'.explode('.', $sobre)[1].'.'.base64_encode($crudo), 'x.y');
    }

    public function test_en_produccion_sin_archivo_de_llave_no_cifra_nada(): void
    {
        config(['boveda.llave' => '/no/existe/llave']);
        $this->app->detectEnvironment(fn () => 'production');
        Boveda::olvidarLlave();

        try {
            $this->expectException(RuntimeException::class);
            Boveda::cifrar('x', 'x.y');
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_la_efirma_se_guarda_cifrada_en_la_base_y_no_en_disco(): void
    {
        $user = $this->usuarioConPlan('profesional');
        $c = SatCredencial::create(['user_id' => $user->id, 'rfc' => 'XAXX010101000', 'nombre' => 'Prueba',
            'cer' => 'CERTIFICADO', 'llave' => 'LLAVE-PRIVADA', 'key_password_encrypted' => 'clave-efirma']);

        $crudo = DB::table('sat_credenciales')->where('id', $c->id)->first();
        foreach (['cer', 'llave', 'key_password_encrypted'] as $campo) {
            $this->assertTrue(Boveda::esSobre($crudo->{$campo}), $campo);
        }
        $this->assertStringNotContainsString('LLAVE-PRIVADA', $crudo->llave);
        $this->assertStringNotContainsString('clave-efirma', $crudo->key_password_encrypted);

        $c = $c->fresh();
        $this->assertSame('LLAVE-PRIVADA', $c->getKeyContents());
        $this->assertSame('clave-efirma', $c->getPassword());
        $this->assertArrayNotHasKey('llave', $c->toArray());
        $this->assertSame([], Storage::disk('local')->allFiles('sat_efirma'));
    }

    public function test_lo_cifrado_antes_con_app_key_se_sigue_leyendo(): void
    {
        $this->assertSame('csd viejo', (new EnBoveda)->get(new PacCuenta, 'csd_key', Crypt::encryptString('csd viejo'), []));
        $this->assertTrue(Boveda::esSobre((new EnBoveda)->set(new PacCuenta, 'csd_key', 'nuevo', [])));
    }

    public function test_la_descarga_del_sat_no_viene_en_el_plan_basico(): void
    {
        $this->actingAs($this->usuarioConPlan('basico'))->get('/sat/descarga')
            ->assertRedirect(route('pricing'));
        $this->actingAs($this->usuarioConPlan('basico'))->post('/sat/credencial', ['key_password' => 'x'])
            ->assertRedirect(route('pricing'));

        $this->actingAs(DosPasosTest::conDosPasos($this->usuarioConPlan('profesional')))
            ->withSession(['efirma.confirmada_at' => now()->timestamp])->get('/sat/descarga')->assertOk();
    }

    public function test_la_contrasena_de_la_efirma_no_se_queda_en_la_sesion(): void
    {
        $this->actingAs(DosPasosTest::conDosPasos($this->usuarioConPlan('profesional')))
            ->withSession(['efirma.confirmada_at' => now()->timestamp])->from('/sat/descarga')->post('/sat/solicitar', [
                'tipo_factura' => 'recibida', 'modo_fecha' => 'año', 'año' => now()->year,
                'cer_file' => UploadedFile::fake()->createWithContent('a.cer', 'no es un certificado'),
                'key_file' => UploadedFile::fake()->createWithContent('a.key', 'no es una llave'),
                'key_password' => 'CONTRASEÑA-SECRETA',
            ])->assertRedirect('/sat/descarga')->assertSessionHasErrors('general');

        $this->assertSame('recibida', session('_old_input.tipo_factura'));
        $this->assertNull(session('_old_input.key_password'));
        $this->assertStringNotContainsString('CONTRASEÑA-SECRETA', serialize(session()->all()));
    }
}
