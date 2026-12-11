<?php

namespace App\Console\Commands;

use App\Models\CrmActivity;
use App\Models\CrmBorrador;
use App\Models\Lead;
use App\Models\User;
use App\Support\Campanas;
use App\Support\CorreoEntregable;
use App\Support\EnvioDeCorreos;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class CrmEnviarDiario extends Command
{
    protected $signature = 'crm:enviar-diario
        {--campana=* : Sólo estas campañas (por omisión, todas las que tienen cupo)}
        {--simular : Sólo muestra a quién le escribiría}';

    protected $description = 'Escribe a los mejores prospectos nuevos de cada campaña activa, desde el buzón de la empresa';

    private array $resumen = [];

    public function handle(): int
    {
        // Quien firma: el usuario del buzón y, si no existe, el primero de la empresa.
        $dueno = User::where('organization_id', (int) config('services.crm_envio.organizacion'))
            ->orderByRaw('email = ? DESC', [config('services.crm_envio.remitente')])
            ->orderBy('id')
            ->first();

        $campanas = array_filter(Campanas::activas(), fn ($c, $clave) => ! $this->option('campana') || in_array($clave, $this->option('campana')), ARRAY_FILTER_USE_BOTH);

        if (! $dueno || ! EnvioDeCorreos::conBuzonPropio($dueno) || ! $campanas) {
            $this->warn('Envío diario apagado: falta el buzón propio o no hay campañas con cupo.');

            return self::SUCCESS;
        }

        foreach ($campanas as $clave => $campana) {
            $leads = $this->prospectos($dueno->organization_id, $campana);
            $this->info("Campaña {$clave}: {$leads->count()} prospectos.");
            if (! $this->escribir($clave, $leads, $dueno)) {
                break;
            }
        }

        if ($this->resumen) {
            $titulo = 'Envío diario · '.implode(', ', array_keys($campanas));
            EnvioDeCorreos::avisarResumen($dueno, $titulo, 'Hoy se les escribió a estas empresas:', $this->resumen);
        }

        return self::SUCCESS;
    }

    /** Los mejores prospectos de la campaña que nunca han recibido nada. */
    private function prospectos(int $organizationId, array $campana): Collection
    {
        return Lead::deOrganizacion($organizationId)->abiertos()
            ->conCorreoValido()
            ->when($campana['publico'] === 'sin_web', fn ($q) => $q->sinPresenciaWeb())
            ->when($campana['publico'] === 'con_web', fn ($q) => $q->conPresenciaWeb())
            // '*' en las listas: cualquier sector (los despachos no traen uno)
            ->unless(isset($campana['listas']['*']), fn ($q) => $q->whereIn('sector', array_keys($campana['listas'])))
            ->when($campana['giros'] ?? [], fn ($q, $giros) => $q->where(fn ($q) => collect($giros)->each(fn ($g) => $q->orWhere('giro', 'like', "%{$g}%"))))
            ->when($campana['excluir_giros'] ?? [], fn ($q, $giros) => $q->where(fn ($q) => $q->whereNull('giro')
                ->orWhere(fn ($q) => collect($giros)->each(fn ($g) => $q->where('giro', 'not like', "%{$g}%")))))
            ->where(fn ($q) => collect(config('crm.envio_diario.omitir_correos'))->each(fn ($p) => $q->whereRaw('LOWER(email) NOT LIKE ?', ["%{$p}%"])))
            ->whereNull('ultimo_contacto_at')
            ->whereDoesntHave('activities')
            ->whereNotExists(fn ($q) => $q->from('crm_borradores')->whereColumn('crm_borradores.lead_id', 'leads.id'))
            ->when($campana['excluir_municipios'] ?? [], fn ($q, $fuera) => $q->where(fn ($q) => $q->whereNull('municipio')->orWhereNotIn('municipio', $fuera)))
            ->when($campana['primero'] ?? [], fn ($q, $zona) => $q->orderByRaw(
                'CASE WHEN municipio IN ('.implode(',', array_fill(0, count($zona), '?')).') THEN 0 ELSE 1 END', $zona))
            ->when($campana['locales_primero'] ?? false, fn ($q) => $q->orderByRaw(
                'CASE WHEN municipio IS NULL OR municipio IN ('.implode(',', array_fill(0, count(Lead::MUNICIPIOS_LOCALES), '?')).') THEN 0 ELSE 1 END',
                Lead::MUNICIPIOS_LOCALES))
            ->mejoresPrimero($organizationId)
            // De más, por los que se descartan abajo
            ->limit($campana['por_dia'] * 3)
            ->get()
            ->filter(fn (Lead $lead) => $this->entregable($lead))
            ->take($campana['por_dia'])
            ->values();
    }

    /**
     * Un correo que rebotaría no se manda: queda una nota en la bitácora del
     * prospecto (con ella ya no vuelve a salir en ninguna campaña).
     */
    private function entregable(Lead $lead): bool
    {
        $motivo = CorreoEntregable::motivo($lead->email);
        if ($motivo === null) {
            return true;
        }

        $this->line("   omitido: {$lead->empresa} <{$lead->email}> · {$motivo}");
        if (! $this->option('simular')) {
            CrmActivity::create([
                'organization_id' => $lead->organization_id, 'lead_id' => $lead->id, 'tipo' => 'nota',
                'descripcion' => "No se le escribió: {$motivo} Si consigues el correo correcto, escríbele desde su ficha.",
                'completada_at' => now(),
            ]);
        }

        return false;
    }

    /** Manda el primer correo a cada uno; false si se acabó el cupo del día. */
    private function escribir(string $clave, Collection $leads, User $dueno): bool
    {
        foreach ($leads as $i => $lead) {
            $this->line(($i + 1).". {$lead->empresa} <".strtolower($lead->email).'>');
            if ($this->option('simular')) {
                continue;
            }
            if (! EnvioDeCorreos::cupoDelDia($lead->organization_id)) {
                $this->warn('Se llegó al tope diario de envíos.');

                return false;
            }

            $borrador = CrmBorrador::create(Campanas::primerCorreo($clave, $lead) + [
                'organization_id' => $lead->organization_id, 'lead_id' => $lead->id,
                'user_id' => $dueno->id, 'campana' => $clave,
            ]);
            // Si falla se queda en la bandeja para mandarlo a mano.
            $enviado = EnvioDeCorreos::mandar($borrador, strtolower($lead->email), true, $dueno);
            if ($enviado) {
                EnvioDeCorreos::registrarEnviado($borrador, $dueno);
            }
            $this->resumen[] = ($enviado ? '✓ ' : '✗ ')."{$lead->empresa} · {$lead->municipio} · {$clave} · {$lead->sector}\n  "
                .strtolower($lead->email)."\n  ".route('crm.leads.show', $lead);
            sleep((int) config('crm.envio_diario.pausa_segundos'));
        }

        return true;
    }
}
