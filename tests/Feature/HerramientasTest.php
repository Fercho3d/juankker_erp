<?php

namespace Tests\Feature;

use App\Http\Controllers\DirectorioController;
use App\Mail\DirectorioSolicitudMail;
use App\Mail\DirectorioSolicitudResueltaMail;
use App\Mail\RecordatorioFiscalMail;
use App\Models\CrmStage;
use App\Models\DirectorioDespacho;
use App\Models\DirectorioSolicitud;
use App\Models\Lead;
use App\Models\RecordatorioFiscal;
use App\Models\User;
use App\Services\DeclaracionSat;
use App\Support\Herramientas\CalculosFiscales;
use App\Support\Herramientas\CalendarioFiscal;
use App\Support\Herramientas\Directorio;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Herramientas fiscales públicas, recordatorio del calendario y directorio de contadores. */
class HerramientasTest extends TestCase
{
    use DatabaseTransactions;

    private int $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = User::find(1)->organization_id;
        config(['services.crm_envio.organizacion' => $this->org, 'services.turnstile.secret' => null]);
        Directorio::olvidar();
    }

    protected function tearDown(): void
    {
        Directorio::olvidar();
        parent::tearDown();
    }

    public function test_las_paginas_son_publicas_y_estan_en_el_sitemap(): void
    {
        foreach (['herramientas.index', 'herramientas.lista69b', 'herramientas.aguinaldo', 'herramientas.anual',
            'herramientas.calendario', 'herramientas.tipo-cambio', 'herramientas.inpc', 'directorio.index'] as $ruta) {
            $this->get(route($ruta))->assertOk()->assertSee('rel="canonical"', false);
        }
        $this->get(route('sitemap'))->assertOk()->assertSee(route('herramientas.lista69b'))->assertSee(route('directorio.index'));
        $this->get('/')->assertSee(route('herramientas.index'));
    }

    public function test_aguinaldo_con_parte_exenta_y_los_dos_metodos(): void
    {
        $r = CalculosFiscales::aguinaldo(15000, 15, 365, 2026);

        $this->assertSame(7500.0, $r['aguinaldo']);
        $this->assertSame(3519.3, $r['exento']); // 30 UMA de 2026
        $this->assertSame(3980.7, $r['gravado']);
        $isr = fn ($b) => DeclaracionSat::isrTarifa($b, 2026, 1);
        $this->assertSame(round($isr(18980.70) - $isr(15000), 2), $r['isr_ley']);
        $this->assertSame(763.11, $r['isr_ley']);
        $this->assertLessThan($r['isr_ley'], $r['isr_reglamento']);

        // Proporcional y sin ISR si no pasa de 30 UMA
        $medio = CalculosFiscales::aguinaldo(6000, 15, 146, 2026);
        $this->assertSame(1200.0, $medio['aguinaldo']);
        $this->assertSame(0.0, $medio['gravado']);
        $this->assertSame(0.0, $medio['isr_ley']);

        $this->post(route('herramientas.aguinaldo'), ['sueldo' => 15000, 'dias' => 15, 'trabajados' => 365])
            ->assertOk()->assertSee('$7,500.00')->assertSee('$763.11');
    }

    public function test_declaracion_anual_con_tope_de_deducciones(): void
    {
        $r = CalculosFiscales::anual(240000, 0, 25000, 50000, 2026);

        $this->assertSame(36000.0, $r['tope']); // 15% de 240,000 es menor que 5 UMA anuales
        $this->assertSame(36000.0, $r['deducible']);
        $this->assertSame(204000.0, $r['base']);
        $this->assertSame(DeclaracionSat::isrTarifa(204000, 2026, 12), $r['isr']);
        $this->assertSame(round($r['isr'] - 25000, 2), $r['resultado']);
        $this->assertGreaterThan(0, $r['ahorro']);

        $this->post(route('herramientas.anual'), ['ejercicio' => now('America/Mexico_City')->year - 1, 'gravados' => 240000, 'retenido' => 60000, 'deducciones' => 10000])
            ->assertOk()->assertSee(__('Saldo a favor estimado'));
    }

    public function test_lista_69b_por_rfc_y_por_nombre(): void
    {
        DB::table('sat_lista_69b')->insert(['rfc' => 'ZZZ010101ZZ9', 'nombre' => 'FACTURERA DE PRUEBA ZETA SA DE CV', 'situacion' => 'Definitivo',
            'presunto_at' => '2024-01-10', 'definitivo_at' => '2024-08-01']);

        $this->post(route('herramientas.lista69b'), ['q' => 'zzz010101zz9'])->assertOk()->assertSee('FACTURERA DE PRUEBA ZETA')->assertSee('01/08/2024');
        $this->post(route('herramientas.lista69b'), ['q' => 'prueba zeta'])->assertOk()->assertSee('ZZZ010101ZZ9');
        $this->post(route('herramientas.lista69b'), ['q' => 'AAA010101AA1'])->assertOk()->assertSee(__('“:q” no aparece en la lista 69-B.', ['q' => 'AAA010101AA1']));
        $this->post(route('herramientas.lista69b'), ['q' => '%%'])->assertSessionHasErrors('q');
    }

    public function test_calendario_corre_las_fechas_al_dia_habil(): void
    {
        // 17 de enero de 2026 es sábado: vence el lunes 19; enero trae INFONAVIT (bimestre nov–dic)
        $enero = collect(CalendarioFiscal::delMes(2026, 1));
        $pagos = $enero->first(fn ($o) => str_contains($o['titulo'], 'Pagos provisionales'));
        $this->assertSame('2026-01-19', $pagos['fecha']->toDateString());
        $this->assertTrue($enero->contains(fn ($o) => str_contains($o['titulo'], 'INFONAVIT')));
        $this->assertFalse(collect(CalendarioFiscal::delMes(2026, 2))->contains(fn ($o) => str_contains($o['titulo'], 'INFONAVIT')));

        // Tercer lunes de marzo (16 de marzo de 2026) es inhábil
        $this->assertSame('2026-03-17', CalendarioFiscal::habil(Carbon::create(2026, 3, 16))->toDateString());
        // DIOT de enero: 28 de febrero de 2026 es sábado → 2 de marzo
        $diot = collect(CalendarioFiscal::delMes(2026, 2))->first(fn ($o) => str_starts_with($o['titulo'], 'DIOT'));
        $this->assertSame('2026-03-02', $diot['fecha']->toDateString());
        $this->assertTrue(collect(CalendarioFiscal::delMes(2026, 4))->contains(fn ($o) => str_contains($o['titulo'], 'personas físicas 2025')));
    }

    public function test_recordatorio_con_doble_confirmacion_envio_mensual_y_baja(): void
    {
        Mail::fake();
        $this->post(route('herramientas.recordatorio.suscribir'), ['email' => 'Alguien@Correo.test'])->assertSessionHasErrors('acepto');
        $this->post(route('herramientas.recordatorio.suscribir'), ['email' => 'Alguien@Correo.test', 'acepto' => '1'])->assertSessionHas('recordatorio');

        $r = RecordatorioFiscal::where('email', 'alguien@correo.test')->firstOrFail();
        $this->assertNull($r->confirmado_at);
        $enlace = null;
        Mail::assertSent(RecordatorioFiscalMail::class, function ($m) use (&$enlace) {
            $enlace = $m->confirmar;

            return $m->hasTo('alguien@correo.test') && $m->confirmar !== null;
        });

        // Sin confirmar no recibe el del mes
        $this->artisan('recordatorios:fiscales')->assertSuccessful();
        Mail::assertSent(RecordatorioFiscalMail::class, 1);

        $this->get($enlace)->assertRedirect(route('herramientas.calendario'));
        $this->assertNotNull($r->fresh()->confirmado_at);
        $this->get($enlace)->assertSessionHas('recordatorio', __('El enlace ya se usó o no es válido.'));

        $this->artisan('recordatorios:fiscales')->assertSuccessful();
        $this->artisan('recordatorios:fiscales')->assertSuccessful(); // una sola vez al mes
        Mail::assertSent(RecordatorioFiscalMail::class, 2);
        Mail::assertSent(RecordatorioFiscalMail::class, fn ($m) => $m->obligaciones !== null
            && $m->headers()->text['List-Unsubscribe'] === '<'.route('herramientas.recordatorio.baja', $r->token_baja).'>');

        $this->get(route('herramientas.recordatorio.baja', $r->token_baja))->assertRedirect();
        $this->assertNotNull($r->fresh()->baja_at);
        $r->fresh()->update(['ultimo_envio' => null]);
        $this->artisan('recordatorios:fiscales')->assertSuccessful();
        Mail::assertSent(RecordatorioFiscalMail::class, 2);
    }

    private function despacho(string $nombre, string $municipio = 'Zapopan', string $cp = '45110'): DirectorioDespacho
    {
        return DirectorioDespacho::create(['clee' => uniqid('14120'), 'nombre' => $nombre, 'direccion' => "AV PATRIA 100, JARDINES, {$cp}", 'cp' => $cp,
            'municipio' => $municipio, 'estado' => 'Jalisco', 'entidad' => '14', 'visto_at' => now()]);
    }

    public function test_directorio_por_estado_y_municipio_sin_datos_de_contacto(): void
    {
        $visible = $this->despacho('CONTADORES ZETA DE OCCIDENTE SC');
        $this->despacho('NO ME BUSQUEN SC');
        // Pidió en el CRM que no lo contactaran: tampoco sale aquí
        Lead::create(['organization_id' => $this->org, 'stage_id' => CrmStage::paraOrganizacion($this->org)->first()->id, 'origen' => 'prospeccion',
            'giro' => 'Servicios de contabilidad y auditoría', 'municipio' => 'Zapopan', 'nombre' => 'y', 'empresa' => 'NO ME BUSQUEN SC',
            'motivo_descarte' => 'no_contactar', 'notas' => 'Dirección: CALLE 1 45110, Zapopan']);
        $this->despacho('YA ME FUI SC')->update(['oculto_at' => now()]);
        Directorio::olvidar();

        $this->get(route('directorio.index'))->assertOk()->assertSee('Jalisco')->assertSee('Zapopan');
        $this->get(route('directorio.estado', 'jalisco'))->assertOk()->assertSee('Zapopan');
        $this->get(route('directorio.municipio', ['jalisco', 'zapopan']))->assertOk()
            ->assertSee('Contadores Zeta de Occidente SC')->assertSee('Av Patria 100, Jardines, 45110')
            ->assertDontSee('No Me Busquen')->assertDontSee('Ya Me Fui');
        $this->get(route('directorio.municipio', ['jalisco', 'no-existe']))->assertNotFound();
        $this->get(route('sitemap'))->assertSee(route('directorio.municipio', ['jalisco', 'zapopan']));

        $this->artisan('directorio:quitar', ['despacho' => 'ZETA'])->expectsOutputToContain((string) $visible->id)->assertSuccessful();
        $this->artisan('directorio:quitar', ['despacho' => (string) $visible->id])->assertSuccessful();
        $this->get(route('directorio.municipio', ['jalisco', 'zapopan']))->assertNotFound();
    }

    public function test_los_municipios_grandes_van_por_paginas(): void
    {
        foreach (range(1, DirectorioController::POR_PAGINA + 1) as $i) {
            $this->despacho(sprintf('DESPACHO %03d', $i), 'Guadalajara', '44100');
        }
        Directorio::olvidar();

        $this->get(route('directorio.municipio', ['jalisco', 'guadalajara']))->assertOk()->assertSee('Despacho 001')->assertDontSee('Despacho 101');
        $this->get(route('directorio.municipio', ['jalisco', 'guadalajara', 'pagina' => 2]))->assertOk()->assertSee('Despacho 101')->assertSee('(página 2)', false);
        $this->get(route('directorio.municipio', ['jalisco', 'guadalajara', 'pagina' => 3]))->assertNotFound();
    }

    public function test_trae_los_despachos_del_denue_y_borra_los_que_cerraron(): void
    {
        config(['services.denue.token' => 'prueba']);
        $cerrado = $this->despacho('CERRADO SC');
        $cerrado->update(['entidad' => '01', 'estado' => 'Aguascalientes', 'visto_at' => now()->subMonth()]);
        $fila = ['CLEE' => '01001541211000001', 'Nombre' => 'DESPACHO NUEVO', 'Tipo_vialidad' => 'CALLE', 'Calle' => '5 DE MAYO', 'Num_Exterior' => '205',
            'Colonia' => 'ZONA CENTRO', 'CP' => '20000', 'Ubicacion' => 'AGUASCALIENTES,Aguascalientes,AGUASCALIENTES', 'Telefono' => '4491112222',
            'Correo_e' => 'privado@nuevo.test', 'Latitud' => '21.88', 'Longitud' => '-102.29'];
        Http::fake(['*541211/0/1/5000/0/1/*' => Http::response([$fila]), '*' => Http::response('No hay resultados.')]);

        $this->artisan('directorio:traer', ['--entidad' => ['01']])->assertSuccessful();

        $nuevo = DirectorioDespacho::where('clee', '01001541211000001')->firstOrFail();
        $this->assertSame('Aguascalientes', $nuevo->municipio);
        $this->assertSame('CALLE 5 DE MAYO 205, ZONA CENTRO, 20000', $nuevo->direccion);
        $this->assertStringNotContainsString('privado', json_encode($nuevo->getAttributes()));
        $this->assertNull($cerrado->fresh());
    }

    public function test_solicitud_de_baja_con_motivo_aviso_y_resolucion(): void
    {
        Mail::fake();
        $d = $this->despacho('CONTADORES ZETA DE OCCIDENTE SC');
        Directorio::olvidar();
        $this->get(route('directorio.municipio', ['jalisco', 'zapopan']))->assertSee(route('directorio.baja', $d->id));
        $this->get(route('directorio.baja', $d->id))->assertOk()->assertSee('Contadores Zeta de Occidente SC')->assertSee('noindex', false);

        $datos = ['tipo' => 'eliminar', 'motivo' => 'no_aparecer', 'motivo_detalle' => 'Ya no queremos salir', 'solicitante_nombre' => 'Laura Zeta',
            'solicitante_correo' => 'laura@zeta.test'];
        $this->post(route('directorio.baja.store', $d->id), $datos)->assertRedirect(route('directorio.index'));
        $this->post(route('directorio.baja.store', $d->id), $datos)->assertRedirect(); // repetida: no duplica
        $s = DirectorioSolicitud::where('directorio_despacho_id', $d->id)->sole();
        $this->assertSame('pendiente', $s->estado);
        Mail::assertSent(DirectorioSolicitudMail::class, 1);
        $this->assertTrue($s->vence()->isFuture());
        $this->assertNull($d->fresh()->oculto_at); // aún no: la revisa soporte

        // Nadie la atendió: al vencer se aplica sola, se borran los datos y se avisa
        $this->travelTo($s->vence()->addHour());
        $this->artisan('directorio:solicitudes')->assertSuccessful();
        $this->assertSame('aprobada', $s->fresh()->estado);
        $this->assertNotNull($d->fresh()->eliminado_at);
        $this->assertSame('(eliminado)', $d->fresh()->nombre);
        Mail::assertSent(DirectorioSolicitudResueltaMail::class, fn ($m) => $m->hasTo('laura@zeta.test'));
        $this->get(route('directorio.municipio', ['jalisco', 'zapopan']))->assertNotFound();
        $this->get(route('directorio.baja', $d->id))->assertNotFound();
    }

    public function test_el_superadmin_rechaza_u_oculta(): void
    {
        Mail::fake();
        $admin = \App\Models\User::where('is_superadmin', true)->firstOrFail();
        $d = $this->despacho('DESPACHO RIVAL SC');
        $s = DirectorioSolicitud::create(['directorio_despacho_id' => $d->id, 'despacho' => $d->nombre, 'tipo' => 'ocultar', 'motivo' => 'otro',
            'solicitante_nombre' => 'Competidor', 'solicitante_correo' => 'otro@rival.test']);

        $this->actingAs($admin)->get(route('superadmin.directorio'))->assertOk()->assertSee('DESPACHO RIVAL SC')->assertSee('otro@rival.test');
        $this->actingAs($admin)->post(route('superadmin.directorio.resolver', $s), ['accion' => 'rechazar'])->assertSessionHasErrors('resolucion');
        $this->actingAs($admin)->post(route('superadmin.directorio.resolver', $s), ['accion' => 'rechazar', 'resolucion' => 'No eres el titular.'])->assertRedirect();
        $this->assertSame('rechazada', $s->fresh()->estado);
        $this->assertNull($d->fresh()->oculto_at);
        Mail::assertSent(DirectorioSolicitudResueltaMail::class, fn ($m) => $m->hasTo('otro@rival.test'));

        $otra = DirectorioSolicitud::create(['directorio_despacho_id' => $d->id, 'despacho' => $d->nombre, 'tipo' => 'eliminar', 'motivo' => 'cerrado',
            'solicitante_nombre' => 'Dueño', 'solicitante_correo' => 'dueno@rival.test']);
        $this->actingAs($admin)->post(route('superadmin.directorio.resolver', $otra), ['accion' => 'ocultar'])->assertRedirect();
        $this->assertNotNull($d->fresh()->oculto_at);
        $this->assertNull($d->fresh()->eliminado_at);
    }

    public function test_estado_por_codigo_postal(): void
    {
        $this->assertSame('Ciudad de México', Directorio::estadoPorCp('03100'));
        $this->assertSame('Aguascalientes', Directorio::estadoPorCp('20230'));
        $this->assertSame('Nuevo León', Directorio::estadoPorCp('66220'));
        $this->assertNull(Directorio::estadoPorCp('1234'));
    }
}
