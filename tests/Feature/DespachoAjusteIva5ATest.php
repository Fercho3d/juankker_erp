<?php

namespace Tests\Feature;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\AjusteIva5A;
use App\Support\Contable\PapelTrabajo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Ajuste del IVA acreditado de inversiones cuando cambia la proporción de actos gravados (art. 5-A LIVA). */
class DespachoAjusteIva5ATest extends TestCase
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
        $this->actingAs($user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Escuela y papelería']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
        $this->post("/despacho/{$this->c->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '612'])->assertSessionHasNoErrors();
        $this->c->refresh();
    }

    /** Ventas del mes: gravadas al 16% y exentas. */
    private function ventas(string $mes, float $gravadas, float $exentas): array
    {
        $fecha = $mes.'-10T10:00:00';
        $xmls = $gravadas ? [DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => $gravadas, 'iva' => $gravadas * 0.16, 'fecha' => $fecha])] : [];
        if ($exentas) {
            $xmls[] = str_replace('<cfdi:Impuestos></cfdi:Impuestos>',
                '<cfdi:Impuestos><cfdi:Traslados><cfdi:Traslado Base="'.$exentas.'" Impuesto="002" TipoFactor="Exento"/></cfdi:Traslados></cfdi:Impuestos>',
                DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => $exentas, 'iva' => 0, 'fecha' => $fecha]));
        }

        return $xmls;
    }

    public function test_reintegra_o_acredita_cuando_la_proporcion_cambia_mas_de_3_por_ciento(): void
    {
        $compu = strtoupper((string) Str::uuid());
        $xmls = array_merge(
            $this->ventas('2026-01', 80000, 20000),  // 0.80: la computadora se acredita al 80%
            [DespachoContableTest::cfdi(['subtotal' => 30000, 'iva' => 4800, 'uso' => 'I04', 'uuid' => $compu, 'fecha' => '2026-01-20T10:00:00'])],
            $this->ventas('2026-02', 50000, 50000),  // 0.50: baja 30 puntos → reintegro
            $this->ventas('2026-03', 100000, 0),     // 1.00: sube 20 puntos → acreditamiento adicional
            $this->ventas('2026-04', 79000, 21000),  // 0.79: no pasa de 3%
        );
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
        $this->post("/despacho/{$this->c->id}/activos", ['descripcion' => 'Computadora', 'tipo' => 'computo', 'moi' => 30000, 'fecha_adquisicion' => '2026-01-20',
            'inicio_uso' => '2026-01-20', 'cfdi_contable_id' => CfdiContable::where('uuid', $compu)->value('id')])->assertSessionHasNoErrors();

        // 4,800 × 30% ÷ 12 = 120 al mes; × 0.30 × INPC feb/ene (1.0050) = 36.18; × −0.20 × INPC mar/ene (1.0136) = −24.33
        $this->assertSame([1.0050, null], AjusteIva5A::actualizacion(2026, 1, 2026, 2));
        $meses = (new AjusteIva5A($this->c))->delEjercicio(2026);
        $this->assertEquals([0, 0], [$meses[1]['reintegro'], $meses[1]['incremento']]);
        $this->assertEquals([36.18, 0], [$meses[2]['reintegro'], $meses[2]['incremento']]);
        $this->assertEquals([0, 24.33], [$meses[3]['reintegro'], $meses[3]['incremento']]);
        $this->assertEquals([0, 0], [$meses[4]['reintegro'], $meses[4]['incremento']]);

        $hojas = (new PapelTrabajo($this->c))->hojas(2026, 4);
        $this->assertSame([36.0, 8036.0], [(float) $hojas[2]['iva']['reintegro_5a'], (float) $hojas[2]['iva']['neto']], 'IVA de febrero: 8,000 cobrado + 36 de reintegro');
        $this->assertEquals(24, $hojas[3]['iva']['incremento_5a']);
        $this->get("/despacho/{$this->c->id}?ver=impuestos&mes=2026-02")->assertOk()->assertSee('Reintegro por ajuste de inversiones (art. 5-A)')->assertSee('Computadora');

        // Con la proporción fija del art. 5-B no hay ajuste
        $this->post("/despacho/{$this->c->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '612', 'factor_iva' => 0.8])->assertSessionHasNoErrors();
        $meses = (new AjusteIva5A($this->c->fresh()))->delEjercicio(2026);
        $this->assertEquals(0, array_sum(array_column($meses, 'reintegro')) + array_sum(array_column($meses, 'incremento')));
    }
}
