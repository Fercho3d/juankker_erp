<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\CuentaContable;
use App\Models\MovimientoBancario;
use App\Models\Organization;
use App\Models\PolizaMovimiento;
use App\Models\User;
use App\Support\Contable\ConciliacionBancaria;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** Conciliación bancaria del despacho: estado de cuenta contra pólizas. */
class DespachoConciliacionTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private Contribuyente $c;

    private CuentaContable $banco;

    /** Banco del 1 al 30 de noviembre: arranca con 10,000 (la apertura de octubre). */
    private const ESTADO = "BANCO EJEMPLO\nCuenta 0123\n"
        ."Fecha,Descripción,Referencia,Retiros,Depósitos,Saldo\n"
        ."15/11/2026,PAGO PROVEEDOR SPEI,REF1,\"1,160.00\",,\"8,840.00\"\n"
        ."16/11/2026,DEPOSITO CLIENTE,REF2,,\"5,800.00\",\"14,640.00\"\n"
        ."30/11/2026,COMISION POR MANEJO DE CUENTA,,116.00,,\"14,524.00\"\n"
        ."30/11/2026,DEPOSITO SIN IDENTIFICAR,,,999.00,\"15,523.00\"\n"
        ."TOTALES,,,\"1,276.00\",\"6,799.00\",\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'],
            'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'),
            'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Cliente del despacho']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
        $this->banco = $this->c->cuentas()->where('codigo', '102-01')->firstOrFail();

        // Apertura en octubre con 10,000 en el banco; en noviembre cobra 5,800 y paga 1,160 (el 15)
        $this->post("/despacho/{$this->c->id}/saldos-iniciales", ['mes' => '2026-10', 'texto' => "102-01,10000\n301-01,10000"]);
        $xmls = [
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB', 'subtotal' => 5000, 'iva' => 800]),
            DespachoContableTest::cfdi(['subtotal' => 1000, 'iva' => 160]),
        ];
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))]);
    }

    private function subir(string $texto = self::ESTADO)
    {
        return $this->post("/despacho/{$this->c->id}/bancos", ['cuenta' => $this->banco->id, 'texto' => $texto]);
    }

    public function test_lee_formatos_de_banco(): void
    {
        $r = ConciliacionBancaria::leer(self::ESTADO);
        $this->assertSame([], $r['errores']);
        $this->assertCount(4, $r['filas']); // sin el título ni los totales
        $this->assertSame(['fecha' => '2026-11-15', 'descripcion' => 'PAGO PROVEEDOR SPEI', 'referencia' => 'REF1', 'deposito' => 0.0, 'retiro' => 1160.0, 'saldo' => 8840.0], $r['filas'][0]);

        // Una sola columna de importe con signo, separado por ";", fechas con mes en letra
        $r = ConciliacionBancaria::leer("Fecha operación;Concepto;Importe;Saldo\n05-NOV-2026;INTERESES;12,50;100,00\n06 nov 26;CARGO;(\$1,000.00);-900\n");
        $this->assertSame([['2026-11-05', 12.5, 0.0], ['2026-11-06', 0.0, 1000.0]], array_map(fn ($f) => [$f['fecha'], $f['deposito'], $f['retiro']], $r['filas']));

        $this->assertSame([null, -50.0, 1234.56], [ConciliacionBancaria::monto('-'), ConciliacionBancaria::monto('50.00-'), ConciliacionBancaria::monto('$ 1,234.56')]);
        $this->assertSame(['2026-11-30', null, '2026-02-01'], [ConciliacionBancaria::fecha('46356'), ConciliacionBancaria::fecha('31/02/2026'), ConciliacionBancaria::fecha('2026-02-01 10:00')]);
        $this->assertNotEmpty(ConciliacionBancaria::leer("hola,mundo\n1,2")['errores']);
    }

    public function test_lee_xlsx(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'x');
        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Fecha</t></si><si><t>Descripción</t></si><si><t>Cargo</t></si><si><t>Abono</t></si><si><t>RENTA</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c></row>'
            .'<row r="2"><c r="A2"><v>46340</v></c><c r="B2" t="s"><v>4</v></c><c r="C2"><v>5000</v></c></row></sheetData></worksheet>');
        $zip->close();
        $r = ConciliacionBancaria::leer(file_get_contents($ruta), true);
        @unlink($ruta);

        $this->assertSame([['2026-11-14', 'RENTA', 0.0, 5000.0]], array_map(fn ($f) => [$f['fecha'], $f['descripcion'], $f['deposito'], $f['retiro']], $r['filas']));
    }

    public function test_sube_concilia_solo_y_no_duplica(): void
    {
        $this->subir()->assertSessionHasNoErrors();
        $this->assertSame(4, MovimientoBancario::where('contribuyente_id', $this->c->id)->count());
        $this->assertSame(2, MovimientoBancario::where('contribuyente_id', $this->c->id)->where('conciliacion', 'auto')->count());

        // Otra vez el mismo archivo: nada nuevo
        $this->subir();
        $this->assertSame(4, MovimientoBancario::where('contribuyente_id', $this->c->id)->count());

        $k = (new ConciliacionBancaria($this->c))->reporte($this->banco, 2026, 11);
        $this->assertSame([14640.0, 15523.0, 0.0, 0.0, 999.0, 116.0, 15523.0, 0.0],
            [$k['libros'], (float) $k['banco'], $k['depositosTransito'], $k['retirosTransito'], $k['depositosBanco'], $k['retirosBanco'], $k['calculado'], $k['diferencia']]);

        $this->get("/despacho/{$this->c->id}?ver=bancos&mes=2026-11")->assertOk()
            ->assertSee('DEPOSITO SIN IDENTIFICAR')->assertSee(__('Conciliada, sin diferencia'));
    }

    public function test_registra_la_comision_con_iva_y_liga_a_mano(): void
    {
        $this->subir();
        $comision = MovimientoBancario::where('descripcion', 'like', 'COMISION%')->where('contribuyente_id', $this->c->id)->firstOrFail();
        $gasto = $this->c->cuentas()->where('codigo', '601-84')->firstOrFail();

        $this->post("/despacho/{$this->c->id}/bancos/{$comision->id}/registrar", ['contra' => $gasto->id, 'iva' => 1])->assertSessionHasNoErrors();
        $poliza = $this->c->polizas()->where('origen', 'banco')->with('movimientos.cuenta')->firstOrFail();
        $this->assertSame(['E', '2026-11-30'], [$poliza->tipo, $poliza->fecha->toDateString()]);
        $this->assertEqualsCanonicalizing([['601-84', 100.0, 0.0], ['118-01', 16.0, 0.0], ['102-01', 0.0, 116.0]],
            $poliza->movimientos->map(fn ($m) => [$m->cuenta->codigo, (float) $m->cargo, (float) $m->abono])->all());
        $this->assertSame('registrada', $comision->fresh()->conciliacion);

        // El depósito sin identificar: se registra una venta a mano en otra póliza y se liga
        $deposito = MovimientoBancario::where('descripcion', 'DEPOSITO SIN IDENTIFICAR')->where('contribuyente_id', $this->c->id)->firstOrFail();
        $mal = PolizaMovimiento::where('cuenta_contable_id', $this->banco->id)->where('cargo', 5800)->value('id');
        $this->post("/despacho/{$this->c->id}/bancos/{$deposito->id}/vincular", ['movimientos' => [$mal]])->assertSessionHasErrors('conciliacion'); // ya ligado
        $this->post("/despacho/{$this->c->id}/bancos/{$deposito->id}/registrar", ['contra' => $this->c->cuentas()->where('codigo', '401-01')->value('id')]);

        $k = (new ConciliacionBancaria($this->c))->reporte($this->banco, 2026, 11);
        $this->assertSame([15523.0, 0.0, 0.0, 0.0], [$k['libros'], $k['depositosBanco'], $k['retirosBanco'], $k['diferencia']]);

        // Quitar la liga del depósito: vuelve a quedar pendiente de los dos lados
        $this->delete("/despacho/{$this->c->id}/bancos/{$deposito->id}/liga");
        $k = (new ConciliacionBancaria($this->c))->reporte($this->banco, 2026, 11);
        $this->assertSame([999.0, 999.0, 0.0], [$k['depositosTransito'], $k['depositosBanco'], $k['diferencia']]);

        // A mano: suma distinta no; la misma sí
        $libre = PolizaMovimiento::where('cuenta_contable_id', $this->banco->id)->where('cargo', 999)->value('id');
        $pago = MovimientoBancario::where('descripcion', 'PAGO PROVEEDOR SPEI')->where('contribuyente_id', $this->c->id)->firstOrFail();
        $this->post("/despacho/{$this->c->id}/bancos/{$pago->id}/vincular", ['movimientos' => [$libre]])->assertSessionHasErrors('conciliacion');
        $this->post("/despacho/{$this->c->id}/bancos/{$deposito->id}/vincular", ['movimientos' => [$libre]])->assertSessionHasNoErrors();
        $this->assertSame('manual', $deposito->fresh()->conciliacion);
    }

    public function test_partidas_en_transito_al_cierre_del_mes(): void
    {
        // El banco cobra hasta el 2 de diciembre el pago que se registró el 15 de noviembre
        $this->subir("Fecha,Descripción,Referencia,Retiros,Depósitos,Saldo\n"
            ."16/11/2026,DEPOSITO CLIENTE,REF2,,5800.00,15800.00\n"
            ."30/11/2026,COMISION POR MANEJO DE CUENTA,,116.00,,15684.00\n"
            ."30/11/2026,DEPOSITO SIN IDENTIFICAR,,,999.00,16683.00\n"
            ."02/12/2026,PAGO PROVEEDOR SPEI,REF1,1160.00,,15523.00\n");

        $k = (new ConciliacionBancaria($this->c))->reporte($this->banco, 2026, 11);
        $this->assertSame([1160.0, 16683.0, 0.0], [$k['retirosTransito'], (float) $k['banco'], $k['diferencia']]);
        $this->assertSame(16683.0, $k['calculado']); // 14,640 + 1,160 + 999 − 116
    }
}
