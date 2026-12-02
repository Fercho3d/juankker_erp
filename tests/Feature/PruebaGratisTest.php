<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PruebaGratisTest extends TestCase
{
    use DatabaseTransactions;

    private function registrarse(): User
    {
        Mail::fake();
        $correo = 'prueba'.uniqid().'@empresa.test';
        $this->withSession([
            'pending_registration' => ['name' => 'Ana', 'organization_name' => 'Refaccionaria Prueba', 'email' => $correo, 'password' => bcrypt('Secreta123!')],
            'otp' => ['code' => '123456', 'expires' => now()->addMinutes(5)->timestamp, 'attempts' => 0],
        ])->post(route('register.verify'), ['code' => '123456'])->assertRedirect('/');

        return User::where('email', $correo)->firstOrFail();
    }

    public function test_la_prueba_de_14_dias_es_con_el_plan_completo(): void
    {
        $org = $this->registrarse()->organization;

        $this->assertSame(Organization::PLAN_PRUEBA, $org->plan);
        $this->assertSame('trial', $org->subscription_status);
        $this->assertTrue($org->inTrial());
        $this->assertTrue($org->trial_ends_at->isSameDay(now()->addDays(14)));
        $this->assertTrue($org->esPremium());
        $this->assertSame(15, (int) $org->max_users); // límites del plan, no los del gratuito
    }

    public function test_en_prueba_puede_contratar_el_plan_que_esta_probando(): void
    {
        $user = $this->registrarse();

        $this->actingAs($user)->get(route('subscription.index'))->assertOk()
            ->assertSee(route('subscription.upgrade', Organization::PLAN_PRUEBA))
            ->assertDontSee(__('Plan actual').'</span>', false);
    }

    public function test_al_vencer_la_prueba_le_pide_elegir_plan(): void
    {
        $user = $this->registrarse();
        $user->organization->forceFill(['trial_ends_at' => now()->subDay()])->save();

        $this->actingAs($user)->get('/clientes')->assertRedirect(route('pricing'));
    }
}
