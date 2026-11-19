<?php

namespace Tests\Feature;

use App\Models\CrmActivity;
use App\Models\CrmBorrador;
use App\Models\CrmStage;
use App\Models\Lead;
use App\Models\User;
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
            'services.crm_envio.por_dia' => 50,
        ]);
        RateLimiter::clear('crm-envio:'.$this->org);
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
}
