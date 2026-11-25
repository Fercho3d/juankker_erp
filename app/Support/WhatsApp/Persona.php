<?php

namespace App\Support\WhatsApp;

use App\Models\CrmActivity;
use App\Models\CrmStage;
use App\Models\Lead;
use App\Models\WhatsappConversacion;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Cuando el asistente necesita a una persona: se calla durante la pausa de la
 * cuenta, el cliente queda como prospecto en el CRM con lo que pidió y el
 * equipo recibe un correo con el enlace para escribirle.
 */
class Persona
{
    public static function avisar(WhatsappConversacion $conversacion, string $motivo, string $resumen): string
    {
        $cuenta = $conversacion->cuenta;
        $conversacion->update(['humano_hasta' => now()->addMinutes($cuenta->pausa_minutos)]);

        if ($conversacion->esPrueba()) {
            return 'Listo: en una conversación real aquí se avisa al equipo y el cliente queda en el CRM. Dile al cliente que alguien le escribe en breve.';
        }

        $lead = self::prospecto($conversacion);
        CrmActivity::create([
            'organization_id' => $conversacion->organization_id,
            'lead_id' => $lead->id,
            'tipo' => 'whatsapp',
            'descripcion' => "El asistente de WhatsApp pidió a una persona: {$motivo}\n\n{$resumen}",
            'completada_at' => now(),
        ]);

        $para = $cuenta->aviso_email ?: $cuenta->organization?->owner?->email;
        $nombre = $conversacion->nombre ?: '+'.$conversacion->telefono;
        if ($para) {
            try {
                Mail::raw(
                    "{$nombre} necesita a una persona en WhatsApp.\n\nMotivo: {$motivo}\n\n{$resumen}\n\n"
                    ."Escríbele: https://wa.me/{$conversacion->telefono}\nEn el CRM: ".route('crm.leads.show', $lead)
                    ."\n\nEl asistente no le contestará durante las próximas ".round($cuenta->pausa_minutos / 60, 1).' horas.',
                    fn ($m) => $m->to($para)->subject("WhatsApp: {$nombre} necesita a una persona"),
                );
            } catch (Throwable $e) {
                report($e);
            }
        }

        return 'Listo, el equipo quedó avisado. Dile al cliente que alguien le escribe en breve.';
    }

    /** El prospecto de ese teléfono, o uno nuevo en la primera etapa del embudo. */
    private static function prospecto(WhatsappConversacion $conversacion): Lead
    {
        if ($conversacion->lead_id && $lead = Lead::where('organization_id', $conversacion->organization_id)->find($conversacion->lead_id)) {
            $lead->update(['proxima_accion' => 'Contestar su WhatsApp', 'proxima_accion_at' => now()]);

            return $lead;
        }

        $lead = Lead::create([
            'organization_id' => $conversacion->organization_id,
            'stage_id' => CrmStage::paraOrganizacion($conversacion->organization_id)->first()->id,
            'nombre' => $conversacion->nombre ?: 'Cliente de WhatsApp',
            'telefono' => '+'.$conversacion->telefono,
            'origen' => 'WhatsApp',
            'proxima_accion' => 'Contestar su WhatsApp',
            'proxima_accion_at' => now(),
        ]);
        $conversacion->update(['lead_id' => $lead->id]);

        return $lead;
    }
}
