<?php

namespace Tests\Feature;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\EstatusCfdi;
use App\Support\Contable\PapelTrabajo;
use App\Support\Pac\ConsultaSat;
use App\Support\Pac\PacError;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Estatus de los CFDI del despacho en el SAT: cancelados después de contabilizarse. */
class DespachoEstatusSatTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private Contribuyente $c;

    /** uuid => respuesta del SAT ('error' lanza). */
    private array $sat = [];

    public int $consultas = 0;

    /** Sólo se cuentan las consultas de estos (la base de desarrollo trae otros CFDI). */
    public array $mios = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        EstatusCfdi::$pausa = 0;
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Persona física']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
        $this->post("/despacho/{$this->c->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '612'])->assertSessionHasNoErrors();
        $this->c->refresh();

        $prueba = $this;
        $this->app->instance(ConsultaSat::class, new class($prueba) extends ConsultaSat
        {
            public function __construct(private DespachoEstatusSatTest $t) {}

            public function estado(string $rfcEmisor, string $rfcReceptor, float $total, string $uuid): string
            {
                $this->t->consultas += in_array(strtoupper($uuid), $this->t->mios, true) ? 1 : 0;
                $r = $this->t->respuesta($uuid);
                if ($r === 'error') {
                    throw new PacError('sin respuesta');
                }

                return $r;
            }
        });
    }

    public function respuesta(string $uuid): string
    {
        return $this->sat[strtoupper($uuid)] ?? 'Vigente';
    }

    private function subir(array $xmls): void
    {
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
    }

    public function test_cancelado_deja_de_contar_y_se_quita_de_la_contabilidad(): void
    {
        $venta = strtoupper((string) Str::uuid());
        $gasto = strtoupper((string) Str::uuid());
        $sinCuenta = strtoupper((string) Str::uuid());
        $this->subir([
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 50000, 'iva' => 8000, 'uuid' => $venta]),
            DespachoContableTest::cfdi(['subtotal' => 10000, 'iva' => 1600, 'uuid' => $gasto]),
            DespachoContableTest::cfdi(['subtotal' => 700, 'iva' => 112, 'uuid' => $sinCuenta, 'uso' => 'P01']),
        ]);
        $this->assertSame('pendiente', CfdiContable::where('uuid', $sinCuenta)->value('estado'));
        $this->assertEquals(10000, (new PapelTrabajo($this->c))->hojas(2026, 11)[11]['gastos_pagados']);

        // El proveedor canceló el gasto y la factura sin cuenta; la venta sigue vigente
        $this->sat = [$gasto => 'Cancelado', $sinCuenta => 'Cancelado'];
        $this->get("/despacho/{$this->c->id}?ver=cfdi&mes=2026-11")->assertSee('3 sin revisar en el SAT');
        $this->post("/despacho/{$this->c->id}/cfdi/estatus", ['mes' => '2026-11'])->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($s) => str_contains($s, '1 vigentes, 2 cancelados'));
        $g = CfdiContable::where('uuid', $gasto)->firstOrFail();
        $this->assertSame(['contabilizado', 'cancelado'], [$g->estado, $g->estatus_sat]);
        $this->assertSame(['ignorado', 'Cancelado en el SAT.'], [CfdiContable::where('uuid', $sinCuenta)->value('estado'), CfdiContable::where('uuid', $sinCuenta)->value('motivo')]);
        $this->assertSame('vigente', CfdiContable::where('uuid', $venta)->value('estatus_sat'));

        // Ya no cuenta en el papel de trabajo y se avisa
        $papel = new PapelTrabajo($this->c);
        $this->assertEquals(0, $papel->hojas(2026, 11)[11]['gastos_pagados']);
        $this->assertTrue(collect($papel->avisos)->contains(fn ($a) => str_contains($a, 'el SAT reporta cancelado')));
        $this->get("/despacho/{$this->c->id}?ver=cfdi&mes=2026-11")->assertSee('1 CFDI contabilizado está cancelado en el SAT.')
            ->assertSee('Quitar de la contabilidad');
        $this->post("/despacho/{$this->c->id}/cfdi/".CfdiContable::where('uuid', $sinCuenta)->value('id').'/reactivar')->assertNotFound();

        // Quitarlo borra su póliza
        $poliza = $g->poliza_id;
        $this->post("/despacho/{$this->c->id}/cfdi/{$g->id}/quitar")->assertSessionHasNoErrors();
        $this->assertSame(['ignorado', null], [$g->fresh()->estado, $g->fresh()->poliza_id]);
        $this->assertNull(\App\Models\Poliza::find($poliza));
        $this->post("/despacho/{$this->c->id}/cfdi/".CfdiContable::where('uuid', $venta)->value('id').'/quitar')->assertNotFound();
    }

    public function test_el_comando_revisa_primero_lo_nuevo_y_no_insiste_si_el_sat_no_contesta(): void
    {
        $uuids = $this->mios = array_map(fn () => strtoupper((string) Str::uuid()), range(1, 8));
        CfdiContable::query()->update(['estatus_sat' => 'vigente', 'estatus_sat_at' => now()]); // los demás de la base ya revisados
        $this->subir(array_map(fn ($u) => DespachoContableTest::cfdi(['subtotal' => 100, 'iva' => 16, 'uuid' => $u]), $uuids));
        // Uno ya revisado hace dos días: no toca (los vigentes se repasan cada semana)
        CfdiContable::where('uuid', $uuids[0])->update(['estatus_sat' => 'vigente', 'estatus_sat_at' => now()->subDays(2)]);

        $this->artisan('cfdi:estatus-despacho --limite=3')->assertSuccessful();
        $this->assertSame(3, $this->consultas);
        $this->artisan('cfdi:estatus-despacho')->assertSuccessful();
        $this->assertSame(7, $this->consultas);
        $this->assertSame(0, CfdiContable::where('contribuyente_id', $this->c->id)->whereNull('estatus_sat')->count());

        // Una semana después se repasan; si el SAT no contesta se detiene a las 5 fallas
        CfdiContable::where('contribuyente_id', $this->c->id)->update(['estatus_sat_at' => now()->subDays(8)]);
        $this->sat = array_fill_keys($uuids, 'error');
        $this->consultas = 0;
        CfdiContable::where('contribuyente_id', '!=', $this->c->id)->update(['estatus_sat_at' => now()]);
        $this->artisan('cfdi:estatus-despacho')->assertFailed();
        $this->assertSame(5, $this->consultas);
        $this->assertSame(8, CfdiContable::where('contribuyente_id', $this->c->id)->where('estatus_sat', 'vigente')->count());
    }
}
