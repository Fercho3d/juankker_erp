<?php

namespace Tests\Feature;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\Poliza;
use App\Models\User;
use App\Support\Contable\Catalogo;
use App\Support\Contable\PapelTrabajo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * IVA de gastos sólo para actos gravados o sólo para exentos (art. 5 fr. V LIVA)
 * y otros ingresos de personas morales (productos financieros y otros productos).
 */
class DespachoDestinoIvaTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private const GRAVADOS = 'GRA010101AA1';

    private const EXENTOS = 'EXE010101AA1';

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

    private function subir(Contribuyente $c, array $xmls): void
    {
        $this->post("/despacho/{$c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
    }

    private function venta(string $fecha, float $base, bool $exenta = false): string
    {
        $xml = DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => $base, 'iva' => $exenta ? 0 : $base * 0.16, 'fecha' => $fecha]);

        return $exenta ? str_replace('<cfdi:Impuestos></cfdi:Impuestos>',
            '<cfdi:Impuestos><cfdi:Traslados><cfdi:Traslado Base="'.$base.'" Impuesto="002" TipoFactor="Exento"/></cfdi:Traslados></cfdi:Impuestos>', $xml) : $xml;
    }

    private function id(string $uuid): int
    {
        return CfdiContable::where('contribuyente_id', $this->c->id)->where('uuid', $uuid)->value('id');
    }

    public function test_iva_de_gastos_solo_para_gravados_o_solo_para_exentos(): void
    {
        [$gravado, $exento, $compu, $ppd] = array_map(fn () => strtoupper((string) Str::uuid()), range(1, 4));
        $pago = DespachoContableTest::cfdi(['tipo' => 'P', 'emisor' => self::EXENTOS, 'pago' => [1160, 160, '2026-04-05']]);
        $pago = str_replace('Monto="1160"/>', 'Monto="1160"><pago20:DoctoRelacionado IdDocumento="'.strtolower($ppd).'" MonedaDR="MXN" EquivalenciaDR="1" NumParcialidad="1"'
            .' ImpSaldoAnt="1160" ImpPagado="1160" ImpSaldoInsoluto="0" ObjetoImpDR="02"/></pago20:Pago>', $pago);
        $this->subir($this->c, [
            $this->venta('2026-03-10T10:00:00', 60000), $this->venta('2026-03-10T11:00:00', 40000, true),   // proporción 0.60
            DespachoContableTest::cfdi(['subtotal' => 10000, 'iva' => 1600, 'fecha' => '2026-03-12T10:00:00']),                          // indistinto
            DespachoContableTest::cfdi(['emisor' => self::GRAVADOS, 'subtotal' => 5000, 'iva' => 800, 'uuid' => $gravado, 'fecha' => '2026-03-13T10:00:00']),
            DespachoContableTest::cfdi(['emisor' => self::EXENTOS, 'subtotal' => 2500, 'iva' => 400, 'uuid' => $exento, 'fecha' => '2026-03-14T10:00:00']),
            DespachoContableTest::cfdi(['emisor' => self::EXENTOS, 'subtotal' => 2500, 'iva' => 400, 'fecha' => '2026-03-15T10:00:00']),
            DespachoContableTest::cfdi(['emisor' => self::EXENTOS, 'subtotal' => 1000, 'iva' => 160, 'metodo' => 'PPD', 'uuid' => $ppd, 'fecha' => '2026-03-16T10:00:00']),
            DespachoContableTest::cfdi(['emisor' => self::GRAVADOS, 'subtotal' => 30000, 'iva' => 4800, 'uso' => 'I04', 'uuid' => $compu, 'fecha' => '2026-03-20T10:00:00']),
            $this->venta('2026-04-10T10:00:00', 10000), $pago,                                                                            // abril: sólo gravados
        ]);

        // Con actos exentos en el año, cada gasto con IVA trae a qué actos va
        $this->get("/despacho/{$this->c->id}?ver=cfdi&mes=2026-03")->assertOk()->assertSee(__('IVA para'));

        $marcar = fn (string $uuid, string $destino, bool $proveedor = false) => $this->post("/despacho/{$this->c->id}/cfdi/{$this->id($uuid)}/destino-iva",
            ['destino' => $destino] + ($proveedor ? ['proveedor' => 1] : []))->assertSessionHasNoErrors();
        $marcar($gravado, 'gravados');
        $marcar($compu, 'gravados');
        $marcar($exento, 'exentos', true);   // y los demás de ese proveedor, aunque lleguen después
        $this->assertSame([self::EXENTOS => 'exentos'], $this->c->fresh()->destinos_iva);
        $this->assertSame('despacho.cfdi.destino-iva', \App\Models\BitacoraContable::where('contribuyente_id', $this->c->id)->latest('id')->value('accion'));

        $this->post("/despacho/{$this->c->id}/activos", ['descripcion' => 'Computadora', 'tipo' => 'computo', 'moi' => 30000, 'fecha_adquisicion' => '2026-03-20',
            'inicio_uso' => '2026-03-20', 'cfdi_contable_id' => $this->id($compu)])->assertSessionHasNoErrors();

        $hojas = (new PapelTrabajo($this->c->fresh()))->hojas(2026, 4);
        $marzo = $hojas[3]['iva'];
        // pagado 1,600 + 800 + 400 + 400 + 4,800; sólo gravados 5,600 completo; sólo exentos 800 nada; lo indistinto (1,600) × 0.60
        $this->assertEquals([8000, 0.6, 5600, 800, 6560], [$marzo['pagado'], $marzo['factor'], $marzo['solo_gravados'], $marzo['solo_exentos'], $marzo['acreditable']]);
        // gastos 20,000 + lo no acreditable de gastos: 800 de los exentos + 640 de lo indistinto (la computadora no es gasto)
        $this->assertEquals(21440, $hojas[3]['gastos_pagados']);

        // El complemento de pago de abril toma el destino de su factura (proveedor de exentos): sin actos exentos en el mes igual no se acredita
        $abril = $hojas[4]['iva'];
        $this->assertEquals([160, null, 160, 0], [$abril['pagado'], $abril['factor'], $abril['solo_exentos'], $abril['acreditable']]);
        $this->assertEquals(1160, $hojas[4]['gastos_pagados']);

        // La computadora sólo para gravados no entra al ajuste del art. 5-A (de 0.60 a 1.00 en abril); indistinta, sí
        $this->assertEquals(0, $abril['incremento_5a']);
        $marcar($compu, 'indistinto');
        $this->assertGreaterThan(0, (new PapelTrabajo($this->c->fresh()))->hojas(2026, 4)[4]['iva']['incremento_5a']);

        $this->get("/despacho/{$this->c->id}?ver=impuestos&mes=2026-03")->assertOk()
            ->assertSee(__('De gastos sólo para actos exentos (no se acredita)'))->assertSee(__('× Proporción acreditable (al resto)'));
    }

    public function test_otros_ingresos_de_persona_moral(): void
    {
        $this->post('/despacho', ['rfc' => 'EMP010101AB1', 'razon_social' => 'Empresa SA']);
        $pm = Contribuyente::where('organization_id', $this->c->organization_id)->where('rfc', 'EMP010101AB1')->firstOrFail();
        $this->post("/despacho/{$pm->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '601', 'coeficiente' => 0.2])->assertSessionHasNoErrors();
        $this->subir($pm, [DespachoContableTest::cfdi(['emisor' => 'EMP010101AB1', 'receptor' => 'BBB010101BBB', 'subtotal' => 10000, 'iva' => 1600])]);

        $catalogo = new Catalogo($pm);
        $bancos = $catalogo->porAgrupador('102.01');
        $poliza = function (string $origen, array $lineas) use ($pm, $bancos) {
            $p = Poliza::create(['organization_id' => $pm->organization_id, 'contribuyente_id' => $pm->id, 'tipo' => 'D', 'numero' => random_int(900, 9999),
                'fecha' => '2026-11-30', 'ejercicio' => 2026, 'periodo' => 11, 'concepto' => 'Prueba', 'origen' => $origen]);
            foreach ($lineas as [$cuenta, $monto]) {
                $p->movimientos()->create(['cuenta_contable_id' => $bancos->id, 'cargo' => $monto, 'abono' => 0, 'concepto' => 'x']);
                $p->movimientos()->create(['cuenta_contable_id' => $cuenta->id, 'cargo' => 0, 'abono' => $monto, 'concepto' => 'x']);
            }

            return $p;
        };
        $poliza('manual', [[$catalogo->porAgrupador('702.04'), 500]]);    // intereses cobrados
        $poliza('revaluar', [[$catalogo->porAgrupador('702.01'), 300]]);  // utilidad cambiaria por revaluar
        $poliza('cierre', [[$catalogo->porAgrupador('704.23'), 999]]);    // el cierre no cuenta
        // un otro producto en la póliza de una factura emitida ya está en lo facturado
        $factura = $pm->cfdis()->where('direccion', 'emitida')->firstOrFail()->poliza;
        $factura->movimientos()->create(['cuenta_contable_id' => $catalogo->porAgrupador('704.23')->id, 'cargo' => 0, 'abono' => 100, 'concepto' => 'x']);

        $isr = (new PapelTrabajo($pm->fresh()))->hojas(2026, 11)[11]['isr'];
        $this->assertEquals([10800, 800, 2160], [$isr['ingresos'], $isr['otros_ingresos'], $isr['utilidad']]);
        $this->get("/despacho/{$pm->id}?ver=impuestos&mes=2026-11")->assertOk()->assertSee(__('Incluye otros ingresos (productos financieros y otros productos)'));

        // RESICO de personas morales: cobrados, sin la revaluación
        $this->post("/despacho/{$pm->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '626'])->assertSessionHasNoErrors();
        $isr = (new PapelTrabajo($pm->fresh()))->hojas(2026, 11)[11]['isr'];
        $this->assertEquals(['626M', 10500, 500], [$isr['tipo'], $isr['ingresos'], $isr['otros_ingresos']]);
    }
}
