<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\Balanza;
use App\Support\Contable\ImportadorContpaqi;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Migración desde CONTPAQi con sus XML de contabilidad electrónica. */
class DespachoContpaqiTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private const UUID = 'ABCDEF12-3456-7890-ABCD-EF1234567890';

    private Contribuyente $c;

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
    }

    private static function catalogo(): string
    {
        $ctas = [
            ['102', 'Bancos', '102', '', 1, 'D'], ['1020001', 'Banamex', '102.01', '102', 2, 'D'],
            ['201', 'Proveedores', '201', '', 1, 'A'], ['2010001', 'Proveedores nacionales', '201.01', '201', 2, 'A'],
            ['2010001001', 'PROVEEDOR SA', '201.01', '2010001', 3, 'A'],
            ['301', 'Capital', '301', '', 1, 'A'], ['3010001', 'Capital fijo', '301.01', '301', 2, 'A'],
            ['401', 'Ingresos', '401', '', 1, 'A'], ['4010001', 'Ventas 16%', '401.01', '401', 2, 'A'],
            ['601', 'Gastos generales', '601', '', 1, 'D'], ['6010084', 'Otros gastos', '601.84', '601', 2, 'D'],
        ];
        $x = '<?xml version="1.0" encoding="UTF-8"?><catalogocuentas:Catalogo xmlns:catalogocuentas="http://www.sat.gob.mx/esquemas/ContabilidadE/1_1/CatalogoCuentas" Version="1.1" RFC="'.self::RFC.'" Mes="12" Anio="2025">';
        // Hijas antes que padres a propósito: el importador las ordena
        foreach (array_reverse($ctas) as [$num, $desc, $agr, $sub, $nivel, $nat]) {
            $x .= '<catalogocuentas:Ctas CodAgrup="'.$agr.'" NumCta="'.$num.'" Desc="'.$desc.'"'.($sub ? ' SubCtaDe="'.$sub.'"' : '').' Nivel="'.$nivel.'" Natur="'.$nat.'"/>';
        }

        return $x.'</catalogocuentas:Catalogo>';
    }

    private static function balanza(int $anio, int $mes): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8"?><BCE:Balanza xmlns:BCE="http://www.sat.gob.mx/esquemas/ContabilidadE/1_3/BalanzaComprobacion" Version="1.3" RFC="'.self::RFC.'" Mes="'.sprintf('%02d', $mes).'" Anio="'.$anio.'" TipoEnvio="N">';
        foreach ([['102', 50000], ['1020001', 50000], ['201', 20000], ['2010001', 20000], ['2010001001', 20000], ['3010001', 30000]] as [$num, $fin]) {
            $x .= '<BCE:Ctas NumCta="'.$num.'" SaldoIni="0.00" Debe="0.00" Haber="0.00" SaldoFin="'.$fin.'.00"/>';
        }

        return $x.'</BCE:Balanza>';
    }

    private static function polizas(): string
    {
        $t = fn ($cta, $debe, $haber, $comp = '') => '<PLZ:Transaccion NumCta="'.$cta.'" DesCta="x" Concepto="Luz" Debe="'.$debe.'" Haber="'.$haber.'">'.$comp.'</PLZ:Transaccion>';
        $comp = '<PLZ:CompNal UUID_CFDI="'.strtolower(self::UUID).'" RFC="AAA010101AAA" MontoTotal="1160.00"/>';

        return '<?xml version="1.0" encoding="UTF-8"?><PLZ:Polizas xmlns:PLZ="http://www.sat.gob.mx/esquemas/ContabilidadE/1_3/PolizasPeriodo" Version="1.3" RFC="'.self::RFC.'" Mes="01" Anio="2026" TipoSolicitud="AF" NumOrden="ABC6912345/24">'
            .'<PLZ:Poliza NumUnIdenPol="Egresos 7" Fecha="2026-01-15" Concepto="Pago de luz">'.$t('6010084', '1000.00', '0.00', $comp).$t('1020001', '0.00', '1000.00').'</PLZ:Poliza>'
            .'<PLZ:Poliza NumUnIdenPol="Diario 2" Fecha="2026-01-20" Concepto="Descuadrada">'.$t('6010084', '10.00', '0.00').$t('1020001', '0.00', '9.00').'</PLZ:Poliza>'
            .'<PLZ:Poliza NumUnIdenPol="I 3" Fecha="2026-01-21" Concepto="Cuenta ajena">'.$t('9999999', '10.00', '0.00').$t('1020001', '0.00', '10.00').'</PLZ:Poliza>'
            .'</PLZ:Polizas>';
    }

    private function subir(array $archivos, bool $quitar = true)
    {
        $files = [];
        foreach ($archivos as $nombre => $contenido) {
            $files[] = UploadedFile::fake()->createWithContent($nombre, $contenido);
        }

        return $this->post("/despacho/{$this->c->id}/contpaqi", ['archivos' => $files, 'quitar_plantilla' => $quitar ? '1' : null]);
    }

    public function test_migra_catalogo_saldos_y_polizas(): void
    {
        $this->subir([
            'polizas.xml' => self::polizas(), 'balanza.xml' => self::balanza(2025, 12), 'catalogo.xml' => self::catalogo(),
            'balanza-vieja.xml' => self::balanza(2025, 6),
        ])->assertRedirect()->assertSessionHasErrors('contpaqi');
        $errores = session('errors')->get('contpaqi')[0];
        $this->assertStringContainsString('Diario 2', $errores);
        $this->assertStringContainsString('9999999', $errores);

        // Catálogo: sólo el de CONTPAQi, con padres y naturaleza
        $codigos = $this->c->cuentas()->pluck('codigo')->all();
        $this->assertContains('2010001001', $codigos);
        $this->assertNotContains('102-01', $codigos);
        $proveedor = $this->c->cuentas()->where('codigo', '2010001001')->firstOrFail();
        $this->assertSame(['2010001', 3, 'A'], [$proveedor->padre->codigo, $proveedor->nivel, $proveedor->naturaleza]);

        // Roles por código agrupador
        $rol = fn ($r) => $this->c->cuentas()->where('rol', $r)->value('codigo');
        $this->assertSame(['1020001', '2010001', '6010084', '4010001'], [$rol('bancos'), $rol('proveedores'), $rol('gastos'), $rol('ingresos')]);

        // La balanza de diciembre es el saldo inicial de enero
        $enero = Balanza::del($this->c, 2026, 1)->keyBy(fn ($r) => $r->cuenta->codigo);
        $this->assertSame(50000.0, $enero['1020001']->inicial);
        $this->assertSame(20000.0, $enero['2010001001']->inicial);

        // Sólo la póliza buena, con su tipo y el CFDI ligado
        $p = $this->c->polizas()->where('origen', 'importada')->with('movimientos')->sole();
        $this->assertSame(['E', '2026-01-15', 1000.0], [$p->tipo, $p->fecha->toDateString(), (float) $p->movimientos->sum('cargo')]);
        $this->assertSame(self::UUID, $p->movimientos->firstWhere('uuid', '!=', null)->uuid);
        $this->assertSame(-1000.0 + 50000.0, $enero['1020001']->final);
    }

    public function test_el_cfdi_que_llega_despues_no_se_contabiliza_dos_veces_y_reimportar_reemplaza(): void
    {
        $this->subir(['c.xml' => self::catalogo(), 'p.xml' => self::polizas()]);
        $this->post("/despacho/{$this->c->id}/importar", ['archivos' => [UploadedFile::fake()->createWithContent('f.xml',
            DespachoContableTest::cfdi(['uuid' => self::UUID, 'fecha' => '2026-01-15T10:00:00']))]]);

        $cfdi = $this->c->cfdis()->sole();
        $this->assertSame('contabilizado', $cfdi->estado);
        $this->assertSame('importada', $cfdi->poliza->origen);
        $this->assertSame(1, $this->c->polizas()->count());

        // Volver a subir el mes no duplica
        $this->subir(['p.xml' => self::polizas()]);
        $this->assertSame(1, $this->c->polizas()->where('origen', 'importada')->count());
        $this->assertSame('contabilizado', $cfdi->fresh()->estado);
    }

    public function test_rechaza_otro_rfc_y_lo_que_no_es_contabilidad_electronica(): void
    {
        $imp = new ImportadorContpaqi($this->c);
        $ruta = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($ruta, str_replace(self::RFC, 'AAA010101AAA', self::catalogo()));
        $imp->archivo($ruta, 'ajeno.xml');
        file_put_contents($ruta, DespachoContableTest::cfdi());
        $imp->archivo($ruta, 'factura.xml');
        unlink($ruta);
        $imp->procesar();

        $this->assertCount(2, $imp->errores);
        $this->assertSame(0, $imp->resumen['cuentas_nuevas']);
        $this->assertSame(['E', 'I', 'D', 'D', 'E'], array_map([ImportadorContpaqi::class, 'tipo'], ['Egresos 7', 'I 3', 'Diario 1', '1-3-11', 'E-12']));
    }
}
