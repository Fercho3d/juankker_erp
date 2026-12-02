<?php

namespace Tests\Feature;

use App\Http\Middleware\LimitarDispositivos;
use App\Models\SesionActiva;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** Una cuenta abierta en máximo 2 dispositivos: el tercero cierra el más antiguo. */
class LimiteDispositivosTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.max_dispositivos' => 2]);
        $base = User::find(1);
        $this->user = User::create(['name' => 'Compartida '.uniqid(), 'email' => uniqid().'@prueba.test', 'password' => bcrypt('Secreta123'),
            'organization_id' => $base->organization_id, 'activo' => true]);
    }

    /** Entra desde un navegador nuevo y devuelve lo que ese navegador guarda en su sesión. */
    private function entrarDesdeOtroDispositivo(): array
    {
        $this->nuevoNavegador();
        $this->post(route('login'), ['email' => $this->user->email, 'password' => 'Secreta123'])->assertRedirect();
        $this->assertAuthenticatedAs($this->user);

        return session()->all();
    }

    private function nuevoNavegador(array $sesion = []): void
    {
        Auth::forgetGuards();
        $this->flushSession();
        if ($sesion) {
            $this->withSession($sesion);
        }
    }

    public function test_el_tercer_dispositivo_cierra_el_mas_antiguo(): void
    {
        $a = $this->entrarDesdeOtroDispositivo();
        $this->travel(2)->minutes();
        $b = $this->entrarDesdeOtroDispositivo();
        $this->travel(2)->minutes();
        $c = $this->entrarDesdeOtroDispositivo();

        $this->assertSame(2, SesionActiva::where('user_id', $this->user->id)->count());

        // A quedó fuera: vuelve al login con el aviso.
        $this->nuevoNavegador($a);
        $this->get($this->user->inicio())->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        // B y C siguen dentro.
        foreach ([$b, $c] as $sesion) {
            $this->nuevoNavegador($sesion);
            $this->get($this->user->inicio())->assertOk();
        }
    }

    public function test_cerrar_sesion_libera_el_lugar(): void
    {
        $a = $this->entrarDesdeOtroDispositivo();
        $this->post(route('logout'));
        $this->assertSame(0, SesionActiva::where('user_id', $this->user->id)->count());

        $b = $this->entrarDesdeOtroDispositivo();
        $c = $this->entrarDesdeOtroDispositivo();
        foreach ([$b, $c] as $sesion) {
            $this->nuevoNavegador($sesion);
            $this->get($this->user->inicio())->assertOk();
        }
    }

    public function test_el_superadmin_que_entra_como_usuario_no_le_quita_lugar(): void
    {
        $b = $this->entrarDesdeOtroDispositivo();
        $c = $this->entrarDesdeOtroDispositivo();

        $this->nuevoNavegador(['impersonator_id' => 1]);
        $this->actingAs($this->user)->get($this->user->inicio())->assertOk();

        $this->assertSame(2, SesionActiva::where('user_id', $this->user->id)->count());
        $this->nuevoNavegador($b);
        $this->get($this->user->inicio())->assertOk();
        $this->assertArrayHasKey(LimitarDispositivos::CLAVE, $c);
    }
}
