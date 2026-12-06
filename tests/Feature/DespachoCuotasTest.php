<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\Poliza;
use App\Models\User;
use App\Support\Contable\PapelTrabajo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Cuotas patronales (IMSS, SAR, INFONAVIT) e impuesto sobre nóminas: provisión, pago y deducción. */
class DespachoCuotasTest extends TestCase
{
    use DatabaseTransactions;

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => 'CACX7605101P8', 'razon_social' => 'Patrón']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
        $this->c->update(['regimen_fiscal' => '612']);
        // Quincena: sueldo 10,000; IMSS obrero 250, ISR 900, crédito INFONAVIT 300
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => [UploadedFile::fake()->createWithContent('n.xml',
            DespachoNominaTest::recibo(['001' => [10000, 0]], ['001' => 250, '002' => 900, '010' => 300]))]])->assertSessionHasNoErrors();
    }

    private function lineas(Poliza $p): array
    {
        return $p->movimientos()->with('cuenta')->orderBy('orden')->get()->map(fn ($m) => [$m->cuenta->codigo_agrupador, (float) $m->cargo, (float) $m->abono])->all();
    }

    private function polizas()
    {
        return $this->c->polizas()->where('origen', 'cuotas')->orderBy('fecha')->get();
    }

    public function test_provision_pago_y_deduccion_al_pagarse(): void
    {
        $papel = new PapelTrabajo($this->c);
        $papel->hojas(2026, 11);
        $this->assertTrue(collect($papel->avisos)->contains(fn ($a) => str_contains($a, 'faltan las cuotas patronales')));
        // La base y lo retenido salen de los recibos del mes
        $this->get("/despacho/{$this->c->id}?ver=impuestos&mes=2026-11")->assertOk()
            ->assertSee('name="isn_base" step="0.01" min="0" value="10000"', false)->assertSee('name="cuota_obrera" step="0.01" min="0" value="250"', false);

        $this->post("/despacho/{$this->c->id}/cuotas", ['mes' => '2026-11', 'imss' => 1500, 'rcv' => 800, 'infonavit' => 500, 'isn_base' => 10000,
            'isn_tasa' => 3, 'cuota_obrera' => 250, 'credito_infonavit' => 300, 'fecha_pago' => '2026-12-17'])->assertSessionHasNoErrors();

        [$provision, $pago] = $this->polizas();
        $this->assertSame(['D', '2026-11-30'], [$provision->tipo, $provision->fecha->toDateString()]);
        $this->assertSame([['601.26', 1500.0, 0.0], ['601.28', 800.0, 0.0], ['601.27', 500.0, 0.0], ['601.29', 300.0, 0.0],
            ['211.01', 0.0, 1500.0], ['211.02', 0.0, 800.0], ['211.03', 0.0, 500.0], ['213.04', 0.0, 300.0]], $this->lineas($provision));
        $this->assertSame(['E', '2026-12-17'], [$pago->tipo, $pago->fecha->toDateString()]);
        $this->assertSame([['211.01', 1500.0, 0.0], ['211.02', 800.0, 0.0], ['211.03', 800.0, 0.0], ['213.04', 300.0, 0.0], ['216.11', 250.0, 0.0]],
            array_slice($this->lineas($pago), 0, 5));
        $this->assertSame([0.0, 3650.0], array_slice($this->lineas($pago)[5], 1));

        // Se deducen en diciembre, cuando se pagan
        $t = (new PapelTrabajo($this->c->fresh()))->totales(2026);
        $this->assertEquals([10000.0, 3100.0], [round($t[11]['gastos_pagados'], 2), round($t[12]['gastos_pagados'], 2)]);

        // Sin fecha de pago: se rehace sólo la provisión y avisa que no se deduce
        $this->post("/despacho/{$this->c->id}/cuotas", ['mes' => '2026-11', 'imss' => 1600, 'isn_base' => 10000, 'isn_tasa' => 3])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->polizas());
        $this->assertContains(['601.26', 1600.0, 0.0], $this->lineas($this->polizas()[0]));
        $papel = new PapelTrabajo($this->c->fresh());
        $papel->hojas(2026, 11);
        $this->assertTrue(collect($papel->avisos)->contains(fn ($a) => str_contains($a, 'no tienen fecha de pago')));

        $this->delete("/despacho/{$this->c->id}/cuotas", ['mes' => '2026-11'])->assertSessionHasNoErrors();
        $this->assertCount(0, $this->polizas());
        $this->assertSame(0, \App\Models\CuotaPatronal::where('contribuyente_id', $this->c->id)->count());
    }

    public function test_sin_importes_o_pago_antes_del_mes_no_se_guarda(): void
    {
        $this->post("/despacho/{$this->c->id}/cuotas", ['mes' => '2026-11', 'isn_base' => 10000])->assertSessionHasErrors('cuotas');
        $this->post("/despacho/{$this->c->id}/cuotas", ['mes' => '2026-11', 'imss' => 100, 'fecha_pago' => '2026-10-31'])->assertSessionHasErrors('cuotas');
        $this->assertCount(0, $this->polizas());
    }

    public function test_borrar_la_poliza_deja_la_captura_para_rehacerla(): void
    {
        $this->post("/despacho/{$this->c->id}/cuotas", ['mes' => '2026-11', 'imss' => 1500]);
        $poliza = $this->polizas()->sole();
        $this->delete("/despacho/{$this->c->id}/polizas/{$poliza->id}");
        $this->assertNull(\App\Models\CuotaPatronal::where('contribuyente_id', $this->c->id)->value('poliza_id'));
        $this->get("/despacho/{$this->c->id}?ver=impuestos&mes=2026-11")->assertOk()->assertSee(__('Guardar y rehacer pólizas'));
    }
}
