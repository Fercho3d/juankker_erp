<?php

namespace Tests\Feature;

use App\Mail\FacturacionActivadaMail;
use App\Mail\SolicitudFacturacionMail;
use App\Models\PacCuenta;
use App\Models\PacSolicitud;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SolicitudFacturacionTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = User::find(1);
        $this->user->organization->forceFill(['plan' => 'profesional', 'subscription_status' => 'active', 'subscription_ends_at' => null])->save();
        PacCuenta::where('organization_id', $this->user->organization_id)->delete();
        PacSolicitud::where('organization_id', $this->user->organization_id)->delete();
    }

    private function datos(array $extra = []): array
    {
        return $extra + ['rfc' => 'rce010101ab1', 'razon_social' => 'REFACCIONARIA DEL CENTRO', 'correo' => 'admin@refaccionaria.test',
            'telefono' => '449 123-4567', 'encargado' => 'Ana López'];
    }

    public function test_sin_timbrado_invita_a_solicitar_la_activacion(): void
    {
        $this->actingAs($this->user)->get(route('cfdi.index'))->assertOk()->assertSee(route('cfdi.activar'))->assertSee(__('Activa tu facturación'));
        $this->actingAs($this->user)->get(route('cfdi.activar'))->assertOk()->assertSee(__('Nombre de la persona encargada'));
    }

    public function test_la_solicitud_guarda_los_datos_y_avisa_a_soporte(): void
    {
        $this->actingAs($this->user)->post(route('cfdi.activar.store'), $this->datos())->assertRedirect(route('cfdi.index'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, '7 días hábiles'));
        // Al cliente se le dice cuánto tarda y no se le menciona al PAC.
        $this->actingAs($this->user)->get(route('cfdi.index'))->assertSee('7 días hábiles')->assertDontSee('PAC');

        $s = PacSolicitud::pendienteDe($this->user->organization_id);
        $this->assertSame(['RCE010101AB1', '4491234567', 'Ana López'], [$s->rfc, $s->telefono, $s->encargado]);
        Mail::assertSent(SolicitudFacturacionMail::class, fn ($m) => $m->hasTo(config('legal.correo')));
        $this->actingAs($this->user)->get(route('cfdi.index'))->assertSee(__('Corregir datos'));

        // Corregir no duplica la solicitud
        $this->actingAs($this->user)->post(route('cfdi.activar.store'), $this->datos(['telefono' => '4499998877']));
        $this->assertSame(1, PacSolicitud::where('organization_id', $this->user->organization_id)->count());
    }

    public function test_valida_rfc_y_telefono(): void
    {
        $this->actingAs($this->user)->post(route('cfdi.activar.store'), $this->datos(['rfc' => 'NOVALE', 'telefono' => '123']))
            ->assertSessionHasErrors(['rfc', 'telefono']);
        $this->assertNull(PacSolicitud::pendienteDe($this->user->organization_id));
    }

    public function test_al_habilitar_el_timbrado_se_cierra_y_se_avisa_al_cliente(): void
    {
        $this->actingAs($this->user)->post(route('cfdi.activar.store'), $this->datos());
        $admin = User::create(['name' => 'Super '.uniqid(), 'email' => uniqid().'@super.test', 'password' => bcrypt('Secreta123'),
            'organization_id' => $this->user->organization_id, 'is_superadmin' => true]);

        $this->actingAs($admin)->get(route('superadmin.timbrado.solicitudes'))->assertOk()->assertSee('RCE010101AB1');
        $this->actingAs($admin)->get(route('superadmin.timbrado', $this->user->organization_id))->assertOk()
            ->assertSee(__('Solicitud de activación pendiente'))->assertSee('value="RCE010101AB1"', false);

        $this->actingAs($admin)->put(route('superadmin.timbrado.update', $this->user->organization_id), ['proveedor' => 'dinvbox', 'ambiente' => 'produccion',
            'modo' => 'txt', 'rfc' => 'RCE010101AB1', 'razon_social' => 'REFACCIONARIA DEL CENTRO', 'regimen_fiscal' => '601', 'codigo_postal' => '20000',
            'serie' => 'A', 'folio_siguiente' => 1, 'timbres_contratados' => 3001, 'vigencia_hasta' => now()->addYear()->toDateString(), 'activo' => 1])
            ->assertSessionHasNoErrors();

        $this->assertNull(PacSolicitud::pendienteDe($this->user->organization_id));
        Mail::assertSent(FacturacionActivadaMail::class, fn ($m) => $m->hasTo('admin@refaccionaria.test'));
        $this->actingAs($this->user)->get(route('cfdi.activar'))->assertRedirect(route('cfdi.index'));
    }
}
