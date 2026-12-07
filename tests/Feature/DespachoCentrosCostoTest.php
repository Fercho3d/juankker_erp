<?php

namespace Tests\Feature;

use App\Models\CentroCosto;
use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\PolizaMovimiento;
use App\Models\User;
use App\Support\Contable\Estados;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Centros de costo: alta, al contabilizar (con regla), cambio en la póliza y resultados por centro. */
class DespachoCentrosCostoTest extends TestCase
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
    }

    private function subir(array $xmls): void
    {
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
    }

    private function movimiento(string $uuid, string $grupo): PolizaMovimiento
    {
        return PolizaMovimiento::where('uuid', $uuid)->whereHas('cuenta', fn ($q) => $q->where('codigo_agrupador', 'like', $grupo.'%'))->sole();
    }

    public function test_centros_al_contabilizar_en_la_poliza_y_en_resultados(): void
    {
        $this->post("/despacho/{$this->c->id}/centros", ['codigo' => 'norte', 'nombre' => 'Sucursal norte'])->assertSessionHasNoErrors();
        $this->post("/despacho/{$this->c->id}/centros", ['codigo' => 'SUR', 'nombre' => 'Sucursal sur'])->assertSessionHasNoErrors();
        [$norte, $sur] = [$this->c->centros()->where('codigo', 'NORTE')->sole(), $this->c->centros()->where('codigo', 'SUR')->sole()];
        $this->get("/despacho/{$this->c->id}?ver=catalogo")->assertSee('Sucursal norte');

        // Gasto sin cuenta (uso P01): el contador elige cuenta y centro, y lo recuerda para el proveedor
        $gasto = strtoupper((string) Str::uuid());
        $otro = strtoupper((string) Str::uuid());
        $venta = strtoupper((string) Str::uuid());
        $this->subir([
            DespachoContableTest::cfdi(['subtotal' => 1000, 'iva' => 160, 'uuid' => $gasto, 'uso' => 'P01']),
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 5000, 'iva' => 800, 'uuid' => $venta]),
        ]);
        $cfdi = CfdiContable::where('uuid', $gasto)->sole();
        $this->get("/despacho/{$this->c->id}?ver=cfdi&mes=2026-11")->assertSee('Sin centro de costo');
        $cuenta = $this->c->cuentas()->where('rol', 'gastos')->value('id');
        $this->post("/despacho/{$this->c->id}/cfdi/{$cfdi->id}/cuenta", ['cuenta_id' => $cuenta, 'recordar' => 'tercero', 'centro_costo_id' => $norte->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($norte->id, $this->movimiento($gasto, '6')->centro_costo_id);
        $this->assertSame(1, PolizaMovimiento::where('uuid', $gasto)->whereNotNull('centro_costo_id')->count(), 'Sólo el renglón del gasto lleva centro');

        // La regla lleva el centro: la siguiente factura del proveedor sale sola con él
        $this->subir([DespachoContableTest::cfdi(['subtotal' => 400, 'iva' => 64, 'uuid' => $otro, 'uso' => 'P01'])]);
        $this->assertSame($norte->id, $this->movimiento($otro, '6')->centro_costo_id);

        // La venta se marca a mano en la pestaña Pólizas; un movimiento de balance no lleva centro
        $ingreso = $this->movimiento($venta, '4');
        $this->get("/despacho/{$this->c->id}?ver=polizas&mes=2026-11")->assertSee('Sucursal sur');
        $this->post("/despacho/{$this->c->id}/movimientos/{$ingreso->id}/centro", ['centro_costo_id' => $sur->id])->assertSessionHasNoErrors();
        $this->assertSame($sur->id, $ingreso->fresh()->centro_costo_id);
        $iva = PolizaMovimiento::where('uuid', $venta)->whereHas('cuenta', fn ($q) => $q->where('codigo_agrupador', 'like', '2%'))->first();
        $this->post("/despacho/{$this->c->id}/movimientos/{$iva->id}/centro", ['centro_costo_id' => $sur->id])->assertStatus(422);

        // Resultados por centro: norte con el gasto, sur con la venta
        $r = (new Estados($this->c))->resultadosPorCentro(2026, 1, 11);
        $this->assertSame(['c'.$norte->id, 'c'.$sur->id, 'total'], array_keys($r['columnas']));
        $this->assertEquals([-1400, 5000, 3600], [$r['neta']['c'.$norte->id], $r['neta']['c'.$sur->id], $r['neta']['total']]);
        $this->assertEquals((new Estados($this->c))->resultados(2026, 1, 11)['neta'], $r['neta']['total']);
        $this->get("/despacho/{$this->c->id}?ver=reportes&reporte=centros&mes=2026-11")->assertOk()->assertSee('NORTE Sucursal norte')->assertSee('3,600.00');
        $this->get("/despacho/{$this->c->id}/exportar/reporte?reporte=centros&mes=2026-11")->assertOk();

        // Con movimientos se desactiva (no se borra) y ya no se ofrece; sin movimientos se borra
        $this->delete("/despacho/{$this->c->id}/centros/{$norte->id}")->assertSessionHasNoErrors();
        $this->assertFalse($norte->fresh()->activo);
        $this->post("/despacho/{$this->c->id}/movimientos/{$ingreso->id}/centro", ['centro_costo_id' => $norte->id])->assertSessionHasErrors('centro_costo_id');
        $this->post("/despacho/{$this->c->id}/centros", ['codigo' => 'VACIO', 'nombre' => 'Sin uso']);
        $this->delete("/despacho/{$this->c->id}/centros/".$this->c->centros()->where('codigo', 'VACIO')->value('id'));
        $this->assertFalse(CentroCosto::where('contribuyente_id', $this->c->id)->where('codigo', 'VACIO')->exists());
    }
}
