<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\Depreciacion;
use App\Support\Contable\PapelTrabajo;
use App\Support\Contable\Ptu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** RESICO de personas morales, PTU pagada en los pagos provisionales y reparto de la PTU. */
class DespachoPtuTest extends TestCase
{
    use DatabaseTransactions;

    private const MORAL = 'EKU9003173C9';

    private const FISICA = 'CACX7605101P8';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
    }

    private function contribuyente(string $rfc, string $regimen, array $parametros = []): Contribuyente
    {
        $this->actingAs($this->user)->post('/despacho', ['rfc' => $rfc, 'razon_social' => 'Cliente '.$rfc])->assertSessionHasNoErrors();
        $c = Contribuyente::where('organization_id', $this->user->organization_id)->where('rfc', $rfc)->firstOrFail();
        $this->post("/despacho/{$c->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => $regimen] + $parametros)->assertSessionHasNoErrors();

        return $c->refresh();
    }

    private function subir(Contribuyente $c, array $xmls): void
    {
        $this->post("/despacho/{$c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $c->cfdis()->where('estado', 'pendiente')->count(), (string) $c->cfdis()->where('estado', 'pendiente')->value('motivo'));
    }

    public function test_resico_persona_moral_acumula_y_resta_la_ptu_pagada(): void
    {
        $c = $this->contribuyente(self::MORAL, '626');
        $this->subir($c, [
            DespachoContableTest::cfdi(['emisor' => self::MORAL, 'receptor' => 'BBB010101BBB', 'subtotal' => 100000, 'iva' => 16000]),
            DespachoContableTest::cfdi(['receptor' => self::MORAL, 'subtotal' => 30000, 'iva' => 4800]),
            // Sueldo 10,000 y PTU 3,000: la PTU no es gasto deducible, se resta aparte
            DespachoNominaTest::recibo(['001' => [10000, 0], '003' => [3000, 0]], ['002' => 500], [], ['emisor' => self::MORAL]),
        ]);

        $hoja = (new PapelTrabajo($c))->hojas(2026, 11)[11];
        $i = $hoja['isr'];
        $this->assertSame('626M', $i['tipo']);
        $this->assertEquals([100000, 40000, 3000, 57000, 17100, 17100], [$i['ingresos'], $i['deducciones'], $i['ptu'], $i['base'], $i['causado'], $i['a_cargo']]);
        $this->assertEquals(60000, $i['renta_gravable']);
        $this->get("/despacho/{$c->id}?ver=impuestos&mes=2026-11")->assertOk()->assertSee('− PTU pagada en el ejercicio')->assertSee('$17,100');

        // Depreciación con las tasas del art. 209: el doble desde 2027 y la general si las inversiones pasan de 3 millones
        $this->assertSame([50.0, 100.0, 30.0], [Depreciacion::tasaMaxima('computo', $c, 2026), Depreciacion::tasaMaxima('computo', $c, 2027),
            Depreciacion::tasaMaxima('computo', $c, 2026, 3500000)]);
        $this->post("/despacho/{$c->id}/activos", ['descripcion' => 'Servidor', 'tipo' => 'computo', 'moi' => 60000,
            'fecha_adquisicion' => '2026-01-01', 'inicio_uso' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->assertEquals(2500, (new Depreciacion($c))->fiscalPorMes(2026)[1]);
        $this->assertEquals(57000 - 27500, (new PapelTrabajo($c))->hojas(2026, 11)[11]['isr']['base']);
    }

    public function test_persona_moral_general_resta_la_ptu_por_octavos_de_mayo_a_diciembre(): void
    {
        $c = $this->contribuyente(self::MORAL, '601', ['coeficiente' => 0.5, 'ptu_otra' => 8000, 'ptu_otra_mes' => 5]);
        $this->subir($c, [DespachoContableTest::cfdi(['emisor' => self::MORAL, 'receptor' => 'BBB010101BBB', 'subtotal' => 100000, 'iva' => 16000, 'fecha' => '2026-03-10T10:00:00'])]);

        $hojas = (new PapelTrabajo($c))->hojas(2026, 12);
        $this->assertEquals([0, 1000, 4000, 8000], [$hojas[4]['isr']['ptu'], $hojas[5]['isr']['ptu'], $hojas[8]['isr']['ptu'], $hojas[12]['isr']['ptu']]);
        $this->assertEquals(42000, $hojas[12]['isr']['base']);
        // Guardar los datos fiscales no borra los de la PTU
        $this->post("/despacho/{$c->id}/ptu", ['ejercicio' => 2026, 'renta_gravable' => 50000])->assertSessionHasNoErrors();
        $this->post("/despacho/{$c->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '601', 'coeficiente' => 0.5, 'ptu_otra' => 8000, 'ptu_otra_mes' => 5]);
        $this->assertEquals(50000, (new PapelTrabajo($c->fresh()))->parametros(2026)['renta_gravable']);
    }

    public function test_reparto_de_la_ptu_por_dias_y_sueldos_con_tope(): void
    {
        $c = $this->contribuyente(self::FISICA, '612', ['ptu_otra' => 5000, 'ptu_otra_mes' => 6]);
        $this->subir($c, [
            DespachoContableTest::cfdi(['emisor' => self::FISICA, 'receptor' => 'BBB010101BBB', 'subtotal' => 200000, 'iva' => 32000]),
            DespachoContableTest::cfdi(['subtotal' => 20000, 'iva' => 3200]),
            DespachoNominaTest::recibo(['001' => [120000, 0]], [], [], ['receptor' => 'PEPJ800101AB1', 'nombre' => 'ANA', 'dias' => 300]),
            DespachoNominaTest::recibo(['001' => [20000, 0]], [], [], ['receptor' => 'LOMA850101AB2', 'nombre' => 'BETO', 'dias' => 100]),
            DespachoNominaTest::recibo(['001' => [8000, 0]], [], [], ['receptor' => 'GOJU900101AB3', 'nombre' => 'CARLA', 'dias' => 40, 'contrato' => '03']),
        ]);
        // 612: la PTU pagada en junio se resta desde junio
        $hojas = (new PapelTrabajo($c))->hojas(2026, 6);
        $this->assertEquals([0, 5000], [$hojas[5]['isr']['ptu'], $hojas[6]['isr']['ptu']]);

        // Renta gravable estimada: 200,000 − 20,000 − 148,000 de sueldos; la eventual con 40 días no participa
        $ptu = (new Ptu($c))->calcular(2026);
        $this->assertEquals([32000, 3200, 3200], [$ptu['renta_gravable'], $ptu['ptu'], $ptu['a_pagar']]);
        $por = collect($ptu['trabajadores'])->keyBy('nombre');
        $this->assertEquals([1200, 1371.43, 2571.43, 36000], [$por['ANA']['por_dias'], $por['ANA']['por_sueldo'], $por['ANA']['a_pagar'], $por['ANA']['tope']]);
        $this->assertEquals([400, 228.57, 628.57], [$por['BETO']['por_dias'], $por['BETO']['por_sueldo'], $por['BETO']['a_pagar']]);
        $this->assertSame(['eventual', 0.0], [$por['CARLA']['motivo'], $por['CARLA']['a_pagar']]);
        $this->assertSame('2027-06-29', $ptu['limite']);

        // Ana es la gerente general; con la renta de la declaración el tope de Beto (3 meses) limita
        $this->post("/despacho/{$c->id}/ptu", ['ejercicio' => 2026, 'renta_gravable' => 2000000, 'excluidos' => ['PEPJ800101AB1']])->assertSessionHasNoErrors();
        $ptu = (new Ptu($c->fresh()))->calcular(2026);
        $por = collect($ptu['trabajadores'])->keyBy('nombre');
        $this->assertSame(['excluido', 0.0], [$por['ANA']['motivo'], $por['ANA']['a_pagar']]);
        $this->assertEquals([200000, 18000, 18000, 182000], [$ptu['ptu'], $por['BETO']['a_pagar'], $ptu['a_pagar'], $ptu['por_tope']]);
        $this->get("/despacho/{$c->id}?ver=ptu&mes=2026-12")->assertOk()->assertSee('PTU del ejercicio 2026')->assertSee('$18,000.00')->assertSee('Eventual con menos de 60 días');
    }

    public function test_tabla_de_resico_de_personas_fisicas_desde_2027(): void
    {
        $this->assertSame(3500000.0, PapelTrabajo::tasasResico(2026)[4][0]);
        $this->assertSame(5000000.0, PapelTrabajo::tasasResico(2027)[4][0]);
        $this->assertSame([5000000.0, 50000000.0], PapelTrabajo::topesResico(2027));
    }
}
