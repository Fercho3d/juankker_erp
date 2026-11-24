<?php

namespace Tests\Feature;

use App\Models\CrmActivity;
use App\Models\CrmStage;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CrmReclasificarRespuestasTest extends TestCase
{
    use DatabaseTransactions;

    private function respuesta(string $descripcion): CrmActivity
    {
        $org = User::find(1)->organization_id;
        $lead = Lead::create([
            'organization_id' => $org, 'stage_id' => CrmStage::paraOrganizacion($org)->first()->id,
            'nombre' => 'Prueba', 'empresa' => 'PRUEBA RECLASIFICAR', 'email' => 'ventas@prueba-reclasificar.mx', 'origen' => 'prospeccion',
            'proxima_accion' => 'Contestar su correo', 'proxima_accion_at' => now()->subDay(),
        ]);

        return CrmActivity::create(['organization_id' => $org, 'lead_id' => $lead->id, 'tipo' => 'email',
            'descripcion' => $descripcion, 'mensaje_id' => '<'.uniqid().'@x>', 'completada_at' => now()]);
    }

    public function test_marca_la_automatica_decodifica_el_asunto_y_quita_el_pendiente(): void
    {
        $actividad = $this->respuesta("Respondió: =?iso-8859-1?Q?Respuesta_autom=E1tica:_Juancker_=B7_Desarrollo?=\n\nEstoy fuera.");

        $this->artisan('crm:reclasificar-respuestas')->assertSuccessful();

        $this->assertSame("Respuesta automática: Respuesta automática: Juancker · Desarrollo\n\nEstoy fuera.", $actividad->fresh()->descripcion);
        $this->assertNull($actividad->lead->fresh()->proxima_accion);
    }

    public function test_una_respuesta_de_persona_sólo_cambia_el_asunto(): void
    {
        $actividad = $this->respuesta("Respondió: =?UTF-8?Q?Re=3A_Juancker_=C2=B7_Desarrollo?=\n\nSí me interesa, llámenme.");

        $this->artisan('crm:reclasificar-respuestas')->assertSuccessful();

        $this->assertSame("Respondió: Re: Juancker · Desarrollo\n\nSí me interesa, llámenme.", $actividad->fresh()->descripcion);
        $this->assertSame('Contestar su correo', $actividad->lead->fresh()->proxima_accion);
    }

    public function test_simular_no_cambia_nada(): void
    {
        $original = "Respondió: =?iso-8859-1?Q?Respuesta_autom=E1tica?=\n\nFuera de oficina.";
        $actividad = $this->respuesta($original);

        $this->artisan('crm:reclasificar-respuestas', ['--simular' => true])->assertSuccessful();

        $this->assertSame($original, $actividad->fresh()->descripcion);
    }
}
