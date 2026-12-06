<?php

namespace Tests\Feature;

use App\Models\BitacoraContable;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Bitácora por contribuyente: quién hizo qué, con el mensaje que vio. */
class DespachoBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private function despacho(): array
    {
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora '.uniqid(), 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => 'CACX7605101P8', 'razon_social' => 'Patrón']);

        return [$user, Contribuyente::where('organization_id', $org->id)->firstOrFail()];
    }

    public function test_anota_lo_que_sale_bien_con_su_detalle(): void
    {
        Storage::fake('local');
        [$user, $c] = $this->despacho();
        $this->post("/despacho/{$c->id}/importar", ['archivos' => [UploadedFile::fake()->createWithContent('n.xml',
            DespachoNominaTest::recibo(['001' => [4000, 0]], ['002' => 200]))]])->assertSessionHasNoErrors();
        $poliza = $c->polizas()->sole();
        $this->delete("/despacho/{$c->id}/polizas/{$poliza->id}");
        // Lo que falla no se anota
        $this->post("/despacho/{$c->id}/cuotas", ['mes' => '2026-11'])->assertSessionHasErrors();

        $b = BitacoraContable::where('contribuyente_id', $c->id)->orderBy('id')->get();
        $this->assertSame(['despacho.importar', 'despacho.polizas.destroy'], $b->pluck('accion')->all());
        $this->assertSame($user->id, $b[1]->user_id);
        $this->assertStringContainsString('Póliza Egresos 1 del 15/11/2026 borrada', $b[1]->detalle);
        $this->assertStringContainsString('$4,000.00', $b[1]->detalle);

        $mes = now()->format('Y-m');
        $this->get("/despacho/{$c->id}?ver=bitacora&mes=$mes")->assertOk()->assertSee(__('Borró una póliza'))->assertSee($user->name);
    }

    public function test_otro_despacho_no_anota_ni_ve(): void
    {
        [, $c] = $this->despacho();
        [$otro] = $this->despacho();
        $this->actingAs($otro)->post("/despacho/{$c->id}/contabilizar")->assertNotFound();
        $this->assertSame(0, BitacoraContable::where('contribuyente_id', $c->id)->count());
    }
}
