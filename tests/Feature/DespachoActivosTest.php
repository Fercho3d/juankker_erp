<?php

namespace Tests\Feature;

use App\Models\ActivoFijo;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\Poliza;
use App\Models\User;
use App\Support\Contable\Depreciacion;
use App\Support\Contable\PapelTrabajo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Activos fijos (depreciación fiscal y contable) y proporción del IVA acreditable con actos exentos. */
class DespachoActivosTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Persona física']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
        $this->post("/despacho/{$this->c->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '612'])->assertSessionHasNoErrors();
        $this->c->refresh();
    }

    private function subir(array $xmls): void
    {
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
    }

    private function lineas(Poliza $p): array
    {
        return $p->movimientos()->with('cuenta')->orderBy('orden')->get()->map(fn ($m) => [$m->cuenta->codigo_agrupador, (float) $m->cargo, (float) $m->abono])->all();
    }

    public function test_depreciacion_tope_de_automoviles_baja_y_polizas(): void
    {
        $this->subir([DespachoContableTest::cfdi(['subtotal' => 36000, 'iva' => 5760, 'uso' => 'I04', 'fecha' => '2026-03-15T10:00:00'])]);
        $cfdi = $this->c->cfdis()->firstOrFail();
        $papel = new PapelTrabajo($this->c);
        $papel->hojas(2026, 3);
        $this->assertTrue(collect($papel->avisos)->contains(fn ($a) => str_contains($a, 'sin dar de alta como activo fijo')));
        $this->get("/despacho/{$this->c->id}?ver=activos&mes=2026-04")->assertOk()->assertSee('Facturas de inversión de 2026 sin activo')
            ->assertSee('name="moi" step="0.01" min="0.01" required value="36000"', false);

        // Equipo de cómputo desde su factura: se usa desde el 15 de marzo, deprecia desde abril (30% anual)
        $this->post("/despacho/{$this->c->id}/activos", ['cfdi_contable_id' => $cfdi->id, 'descripcion' => 'Laptops', 'tipo' => 'computo',
            'moi' => 36000, 'fecha_adquisicion' => '2026-03-15', 'inicio_uso' => '2026-03-15'])->assertSessionHasNoErrors();
        $this->post("/despacho/{$this->c->id}/activos", ['cfdi_contable_id' => $cfdi->id, 'descripcion' => 'Otra vez', 'tipo' => 'computo',
            'moi' => 36000, 'fecha_adquisicion' => '2026-03-15', 'inicio_uso' => '2026-03-15'])->assertSessionHasErrors('cfdi_contable_id');
        $this->post("/despacho/{$this->c->id}/activos", ['descripcion' => 'Escritorio', 'tipo' => 'mobiliario', 'tasa' => 15,
            'moi' => 9000, 'fecha_adquisicion' => '2026-01-01', 'inicio_uso' => '2026-01-01'])->assertSessionHasErrors('tasa');
        // Automóvil de 300,000 desde el 1 de enero: deducible hasta 175,000 (25% anual)
        $this->post("/despacho/{$this->c->id}/activos", ['descripcion' => 'Camioneta', 'tipo' => 'automovil',
            'moi' => 300000, 'fecha_adquisicion' => '2026-01-01', 'inicio_uso' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->assertTrue((new Depreciacion($this->c))->facturasSinActivo(2026)->isEmpty());

        $fiscal = (new Depreciacion($this->c))->fiscalPorMes(2026);
        $this->assertSame([3645.83, 3645.83, 3645.83, 4545.83], array_slice($fiscal, 0, 4));

        // 612: la deducción de inversiones se acumula en el pago provisional
        $hojas = (new PapelTrabajo($this->c))->hojas(2026, 4);
        $this->assertSame(15483.0, (float) $hojas[4]['isr']['inversiones']);

        // Pólizas contables: el monto completo, cargo a 613 contra 171
        $this->post("/despacho/{$this->c->id}/activos/polizas", ['mes' => '2026-04'])->assertSessionHasNoErrors();
        $polizas = $this->c->polizas()->where('origen', Depreciacion::ORIGEN)->orderBy('periodo')->get();
        $this->assertCount(4, $polizas);
        $this->assertSame(['D', '2026-04-30'], [$polizas[3]->tipo, $polizas[3]->fecha->toDateString()]);
        $this->assertSame([['613.03', 6250.0, 0.0], ['613.05', 900.0, 0.0], ['171.03', 0.0, 6250.0], ['171.05', 0.0, 900.0]], $this->lineas($polizas[3]));
        // Rehacer no duplica
        $this->post("/despacho/{$this->c->id}/activos/polizas", ['mes' => '2026-04'])->assertSessionHasNoErrors();
        $this->assertSame(4, $this->c->polizas()->where('origen', Depreciacion::ORIGEN)->count());

        // Venta el 20 de junio: enero a mayo deprecia y en junio se deduce lo que faltaba
        $auto = ActivoFijo::where('contribuyente_id', $this->c->id)->where('tipo', 'automovil')->firstOrFail();
        $this->post("/despacho/{$this->c->id}/activos/baja", ['activo' => $auto->id, 'baja_at' => '2026-06-20'])->assertSessionHasNoErrors();
        $fiscal = (new Depreciacion($this->c))->fiscalPorMes(2026);
        $this->assertSame([3645.83 + 900, 175000 - 3645.83 * 5 + 900, 900.0], [$fiscal[5], $fiscal[6], $fiscal[7]]);
        $this->get("/despacho/{$this->c->id}?ver=activos&mes=2026-12")->assertOk()->assertSee('Camioneta')->assertSee('Baja el 20/06/2026');

        $this->delete("/despacho/{$this->c->id}/activos", ['activo' => $auto->id])->assertSessionHasNoErrors();
        $this->assertSame(1, ActivoFijo::where('contribuyente_id', $this->c->id)->count());
    }

    public function test_no_toca_activos_de_otro_contribuyente(): void
    {
        $otro = Contribuyente::create(['organization_id' => Organization::create(['name' => 'Otro '.uniqid()])->id, 'rfc' => 'XAXX010101000', 'razon_social' => 'Ajeno']);
        $ajeno = ActivoFijo::create(['organization_id' => $otro->organization_id, 'contribuyente_id' => $otro->id, 'descripcion' => 'Ajeno',
            'tipo' => 'computo', 'tasa' => 30, 'moi' => 1000, 'fecha_adquisicion' => '2026-01-01', 'inicio_uso' => '2026-01-01']);

        $this->delete("/despacho/{$this->c->id}/activos", ['activo' => $ajeno->id])->assertSessionHasErrors('activo');
        $this->post("/despacho/{$this->c->id}/activos/baja", ['activo' => $ajeno->id, 'baja_at' => '2026-05-01'])->assertSessionHasErrors('activo');
        $this->delete("/despacho/{$otro->id}/activos", ['activo' => $ajeno->id])->assertNotFound();
        $this->assertNull($ajeno->fresh()->baja_at);
    }

    public function test_proporcion_de_iva_con_actos_exentos(): void
    {
        $exenta = str_replace('<cfdi:Impuestos></cfdi:Impuestos>',
            '<cfdi:Impuestos><cfdi:Traslados><cfdi:Traslado Base="40000" Impuesto="002" TipoFactor="Exento"/></cfdi:Traslados></cfdi:Impuestos>',
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 40000, 'iva' => 0]));
        $this->subir([
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 60000, 'iva' => 9600]),
            $exenta,
            DespachoContableTest::cfdi(['subtotal' => 10000, 'iva' => 1600]),
        ]);

        // 60,000 gravados de 100,000: se acredita el 60% del IVA pagado y el resto se deduce
        $papel = new PapelTrabajo($this->c);
        $hoja = $papel->hojas(2026, 11)[11];
        $this->assertSame([1600.0, 0.6, 960.0, 640.0, 8640.0], [(float) $hoja['iva']['pagado'], $hoja['iva']['factor'], (float) $hoja['iva']['acreditable'],
            (float) $hoja['iva']['no_acreditable'], (float) $hoja['iva']['a_cargo']]);
        $this->assertSame(10640.0, (float) $hoja['gastos_pagados']);
        $this->assertTrue(collect($papel->avisos)->contains(fn ($a) => str_contains($a, 'proporción de actos gravados del mes (0.6000')));
        $this->get("/despacho/{$this->c->id}?ver=impuestos&mes=2026-11")->assertOk()->assertSee('× Proporción acreditable');

        // Proporción fija del ejercicio anterior (art. 5-B)
        $this->post("/despacho/{$this->c->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '612', 'factor_iva' => 0.8])->assertSessionHasNoErrors();
        $hoja = (new PapelTrabajo($this->c->fresh()))->hojas(2026, 11)[11];
        $this->assertSame([0.8, 1280.0], [$hoja['iva']['factor'], (float) $hoja['iva']['acreditable']]);
    }
}
