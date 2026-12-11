<?php

namespace Tests\Feature;

use App\Models\CrmActivity;
use App\Models\CrmBorrador;
use App\Models\CrmStage;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\User;
use App\Support\Campanas;
use App\Support\CorreoEntregable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Corre sobre la base local: DatabaseTransactions deshace todo al terminar.
 */
class CrmEnviarDiarioTest extends TestCase
{
    use DatabaseTransactions;

    private int $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = User::find(1)->organization_id;
        config([
            'services.crm_envio.organizacion' => $this->org,
            'services.crm_envio.remitente' => 'contacto@empresa.test',
            'mail.mailers.prospeccion' => ['transport' => 'array', 'password' => 'secreta'],
            'crm.envio_diario.pausa_segundos' => 0,
            'crm.campanas.software.por_dia' => 50,
            'crm.campanas.whatsapp.por_dia' => 0,
            'crm.campanas.pagina_web.por_dia' => 50,
            'crm.campanas.transporte_carga.por_dia' => 50,
            'crm.campanas.agentes_carga.por_dia' => 50,
            'crm.campanas.despachos.por_dia' => 50,
            'services.crm_envio.por_dia' => 50,
        ]);
        // La base local trae prospectos reales de la zona de Guadalajara: sin
        // enfoque, para que no les ganen a los de la prueba.
        foreach (array_keys(config('crm.campanas')) as $clave) {
            config(["crm.campanas.{$clave}.primero" => []]);
        }
        RateLimiter::clear('crm-envio:'.$this->org);
        // Sin DNS en las pruebas: todo dominio recibe, salvo los marcados.
        CorreoEntregable::$dns = fn (string $dominio) => ! str_starts_with($dominio, 'noexiste');
    }

    protected function tearDown(): void
    {
        CorreoEntregable::$dns = null;
        parent::tearDown();
    }

    private function prospecto(string $empresa): Lead
    {
        return Lead::create([
            'organization_id' => $this->org, 'stage_id' => CrmStage::paraOrganizacion($this->org)->first()->id,
            'nombre' => $empresa, 'empresa' => $empresa, 'email' => strtolower($empresa).'@prospecto.test',
            'sector' => 'Manufactura', 'personal_min' => 251, 'origen' => 'prospeccion', 'probabilidad' => 100,
        ]);
    }

    public function test_escribe_al_mejor_prospecto_nuevo_con_la_plantilla(): void
    {
        $lead = $this->prospecto('Fabrica');

        $this->artisan('crm:enviar-diario')->assertSuccessful();

        $correo = CrmBorrador::where('lead_id', $lead->id)->whereNotNull('enviado_at')->first();
        $this->assertSame('software', $correo->campana);
        $this->assertStringContainsString('compras, producción, inventario', $correo->cuerpo);
        $this->assertStringContainsString("comentarios.\n\nSaludos,\nFernando Salas", $correo->cuerpo);
    }

    public function test_a_quien_no_tiene_pagina_le_ofrece_una_y_a_quien_si_software(): void
    {
        $sinWeb = $this->prospecto('Changarro');
        $sinWeb->update(['email' => 'changarro@gmail.com', 'sector' => 'Restaurantes y hoteles']);
        $conWeb = $this->prospecto('Taller');
        $conWeb->update(['email' => 'taller@hotmail.com', 'sitio_web' => 'www.taller.mx']);

        $this->artisan('crm:enviar-diario');

        $correos = CrmBorrador::whereIn('lead_id', [$sinWeb->id, $conWeb->id])->get()->keyBy('lead_id');
        $this->assertSame('pagina_web', $correos[$sinWeb->id]->campana);
        $this->assertSame('Una página web para Changarro', $correos[$sinWeb->id]->asunto);
        $this->assertStringContainsString('su menú, sus horarios y cómo reservar', $correos[$sinWeb->id]->cuerpo);
        $this->assertSame('software', $correos[$conWeb->id]->campana);
        $this->assertStringNotContainsString('$', $correos[$sinWeb->id]->cuerpo);
    }

    public function test_cada_job_manda_solo_su_campana(): void
    {
        $sinWeb = $this->prospecto('Changarro');
        $sinWeb->update(['email' => 'changarro@gmail.com']);
        $conWeb = $this->prospecto('Fabrica');

        $this->artisan('crm:enviar-diario', ['--campana' => ['pagina_web']])->assertSuccessful();

        $this->assertSame([$sinWeb->id], CrmBorrador::whereIn('lead_id', [$sinWeb->id, $conWeb->id])->pluck('lead_id')->all());
    }

    public function test_cada_campana_respeta_su_cupo(): void
    {
        config(['crm.campanas.pagina_web.por_dia' => 1]);
        $uno = $this->prospecto('Uno');
        $uno->update(['email' => 'uno@gmail.com']);
        $dos = $this->prospecto('Dos');
        $dos->update(['email' => 'dos@gmail.com']);

        $this->artisan('crm:enviar-diario');

        $this->assertSame(1, CrmBorrador::whereIn('lead_id', [$uno->id, $dos->id])->count());
    }

    public function test_salta_los_correos_de_reclutamiento(): void
    {
        $lead = $this->prospecto('Reclutamiento');

        $this->artisan('crm:enviar-diario');

        $this->assertFalse(CrmBorrador::where('lead_id', $lead->id)->exists());
    }

    public function test_manda_el_resumen_al_buzon_de_la_empresa(): void
    {
        $this->prospecto('Resumida');

        $this->artisan('crm:enviar-diario');

        $resumen = collect(Mail::mailer('prospeccion')->getSymfonyTransport()->messages())
            ->map(fn ($m) => $m->getOriginalMessage())
            ->first(fn ($m) => str_starts_with($m->getSubject(), 'Envío diario'));
        $this->assertStringContainsString('Resumida', $resumen?->getTextBody() ?? '');
    }

    public function test_saluda_al_equipo_por_el_nombre_de_su_empresa(): void
    {
        $lead = $this->prospecto('Fabrica');
        $lead->update(['empresa' => 'ACEROS DEL NORTE S.A. DE C.V.']);

        $this->artisan('crm:enviar-diario');

        $this->assertStringStartsWith('Buen día, equipo Aceros del Norte:', CrmBorrador::where('lead_id', $lead->id)->value('cuerpo'));
    }

    public function test_no_vuelve_a_escribir_a_quien_ya_se_contacto(): void
    {
        $lead = $this->prospecto('Contactada');
        CrmActivity::create(['organization_id' => $this->org, 'lead_id' => $lead->id, 'tipo' => 'llamada', 'descripcion' => 'Ya se le llamó']);

        $this->artisan('crm:enviar-diario');

        $this->assertFalse(CrmBorrador::where('lead_id', $lead->id)->exists());
    }

    public function test_fuera_de_aguascalientes_no_promete_estar_aqui_mismo(): void
    {
        $lead = $this->prospecto('Leonesa');
        $lead->update(['municipio' => 'León']);

        $this->artisan('crm:enviar-diario');

        $cuerpo = CrmBorrador::where('lead_id', $lead->id)->value('cuerpo');
        $this->assertStringContainsString('Trabajamos con empresas de León en línea', $cuerpo);
        $this->assertStringNotContainsString('aquí mismo', $cuerpo);
    }

    public function test_software_escribe_primero_en_aguascalientes_y_no_a_vallarta(): void
    {
        config(['crm.campanas.software.por_dia' => 1]);
        $lejos = $this->prospecto('Vallarta');
        $lejos->update(['municipio' => 'Puerto Vallarta', 'personal_min' => 500]);
        $leon = $this->prospecto('Leon');
        $leon->update(['municipio' => 'León', 'personal_min' => 500]);
        $local = $this->prospecto('Local');
        $local->update(['municipio' => 'Aguascalientes', 'personal_min' => 6]);

        $this->artisan('crm:enviar-diario', ['--campana' => ['software']]);

        $this->assertSame([$local->id], CrmBorrador::whereIn('lead_id', [$lejos->id, $leon->id, $local->id])->pluck('lead_id')->all());
    }

    public function test_la_zona_de_guadalajara_va_antes_que_aguascalientes(): void
    {
        // Tonalá: de la zona, sin prospectos pendientes en la base local.
        config(['crm.campanas.software.por_dia' => 1, 'crm.campanas.software.primero' => ['Tonalá']]);
        $local = $this->prospecto('Local');
        $local->update(['municipio' => 'Aguascalientes', 'personal_min' => 500]);
        $tonala = $this->prospecto('Tonalteca');
        $tonala->update(['municipio' => 'Tonalá', 'personal_min' => 6]);

        $this->artisan('crm:enviar-diario', ['--campana' => ['software']]);

        $this->assertSame([$tonala->id], CrmBorrador::whereIn('lead_id', [$local->id, $tonala->id])->pluck('lead_id')->all());
    }

    public function test_a_cada_tipo_de_transporte_le_toca_su_oferta(): void
    {
        $base = ['organization_id' => $this->org, 'stage_id' => CrmStage::paraOrganizacion($this->org)->first()->id,
            'sector' => 'Transporte', 'personal_min' => 51, 'origen' => 'prospeccion', 'probabilidad' => 10, 'sitio_web' => 'www.ejemplo.mx'];
        $fletes = Lead::create($base + ['nombre' => 'Fletes', 'empresa' => 'FLETES PRUEBA', 'email' => 'viajes@fletesprueba.mx',
            'giro' => 'Otro autotransporte foráneo de carga general']);
        $agente = Lead::create($base + ['nombre' => 'Agente', 'empresa' => 'AGENTE PRUEBA', 'email' => 'ops@agenteprueba.mx',
            'giro' => 'Otros servicios de intermediación para el transporte de carga']);
        $camiones = Lead::create($base + ['nombre' => 'Camiones', 'empresa' => 'CAMIONES PRUEBA', 'email' => 'admin@camionesprueba.mx',
            'giro' => 'Transporte colectivo urbano y suburbano de pasajeros en autobuses de ruta fija']);
        $gmail = Lead::create($base + ['nombre' => 'Grúas', 'empresa' => 'GRUAS PRUEBA', 'email' => 'gruasprueba@gmail.com', 'sitio_web' => null,
            'giro' => 'Servicios de grúa']);

        $this->artisan('crm:enviar-diario')->assertSuccessful();

        $campana = fn (Lead $l) => CrmBorrador::where('lead_id', $l->id)->value('campana');
        $this->assertSame('transporte_carga', $campana($fletes));
        $this->assertSame('transporte_carga', $campana($gmail), 'Al transportista se le escribe aunque use Gmail.');
        $this->assertSame('agentes_carga', $campana($agente));
        $this->assertSame('software', $campana($camiones), 'Pasajeros sigue con la oferta genérica.');
        $this->assertStringContainsString('liquidación de cada operador', CrmBorrador::where('lead_id', $fletes->id)->value('cuerpo'));
        $this->assertStringContainsString('Embarques y contenedores', CrmBorrador::where('lead_id', $agente->id)->value('cuerpo'));
        // A carga se le ofrece el desarrollo a la medida, no un sistema ya hecho.
        foreach ([$fletes, $agente] as $lead) {
            $cuerpo = CrmBorrador::where('lead_id', $lead->id)->value('cuerpo');
            $this->assertStringContainsString('Desarrollamos sistemas a la medida', $cuerpo);
            $this->assertStringNotContainsString('en producción', $cuerpo);
        }
    }

    public function test_a_los_despachos_les_toca_su_oferta_con_el_precio_del_plan(): void
    {
        config(['planes.oferta_hasta' => now()->addMonth()->toDateString()]);
        Plan::updateOrCreate(['key' => 'despacho_inicial'], ['name' => 'Despacho Inicial', 'price' => 799, 'precio_regular' => 999,
            'max_users' => 2, 'max_products' => 100, 'max_rfc' => 15, 'modules' => ['despacho'], 'activo' => true]);
        $base = ['organization_id' => $this->org, 'stage_id' => CrmStage::paraOrganizacion($this->org)->first()->id,
            'personal_min' => 6, 'origen' => 'prospeccion', 'probabilidad' => 10, 'municipio' => 'Guadalajara'];
        // En el DENUE los despachos no traen sector; uno con sector y sin página tampoco va a la de páginas web.
        $sinSector = Lead::create($base + ['nombre' => 'Contadores', 'empresa' => 'CONTADORES PRUEBA', 'email' => 'contadoresprueba@gmail.com',
            'giro' => 'Servicios de contabilidad y auditoría']);
        $conSector = Lead::create($base + ['nombre' => 'Fiscal', 'empresa' => 'FISCAL PRUEBA', 'email' => 'fiscalprueba@hotmail.com',
            'sector' => 'Comercio al por menor', 'giro' => 'Otros servicios relacionados con la contabilidad']);

        $this->artisan('crm:enviar-diario')->assertSuccessful();

        $primero = CrmBorrador::where('lead_id', $sinSector->id)->first();
        $this->assertSame('despachos', $primero->campana);
        $this->assertSame('despachos', CrmBorrador::where('lead_id', $conSector->id)->value('campana'));
        $this->assertStringContainsString('llevan la contabilidad de todos sus clientes:', $primero->cuerpo);
        $this->assertStringContainsString('Desde $799 al mes con IVA incluido, hasta 15 RFC', $primero->cuerpo);
        $this->assertStringContainsString('conserva ese precio', $primero->cuerpo);
        $this->assertStringContainsString('empresas de Guadalajara en línea', $primero->cuerpo);
        $this->assertStringContainsString('concentra la contabilidad de todos sus clientes', Campanas::seguimiento($primero, 2));

        // Pasada la oferta (dos días: vence al final del día en hora de México), el correo dice el precio regular y no promete la fecha.
        config(['planes.oferta_hasta' => now()->subDays(2)->toDateString()]);
        $despues = Campanas::primerCorreo('despachos', $sinSector)['cuerpo'];
        $this->assertStringContainsString('Desde $999 al mes con IVA incluido', $despues);
        $this->assertStringNotContainsString('conserva ese precio', $despues);
    }

    public function test_no_escribe_a_correos_que_rebotarian_y_lo_anota(): void
    {
        $dedo = $this->prospecto('Dedo');
        $dedo->update(['email' => 'contador@hptmail.com']);
        $sinMx = $this->prospecto('SinMx');
        $sinMx->update(['email' => 'info@noexiste-despacho.mx']);
        $bueno = $this->prospecto('Bueno');

        $this->artisan('crm:enviar-diario')->assertSuccessful();

        $this->assertNotNull(CrmBorrador::where('lead_id', $bueno->id)->value('enviado_at'));
        foreach ([$dedo, $sinMx] as $lead) {
            $this->assertFalse(CrmBorrador::where('lead_id', $lead->id)->exists());
            $this->assertStringContainsString('No se le escribió', CrmActivity::where('lead_id', $lead->id)->value('descripcion'));
        }
        $this->assertStringContainsString('error de dedo de hotmail.com', CrmActivity::where('lead_id', $dedo->id)->value('descripcion'));

        // Al día siguiente ya no se vuelven a revisar.
        $this->artisan('crm:enviar-diario')->assertSuccessful();
        $this->assertSame(1, CrmActivity::where('lead_id', $dedo->id)->count());
    }
}
