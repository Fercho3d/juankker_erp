<?php

namespace App\Support;

use App\Http\Controllers\CrmController;
use App\Models\CrmActivity;
use App\Models\CrmBorrador;
use App\Models\CrmStage;
use App\Models\User;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/**
 * Envío de correos a prospectos, desde la bandeja o desde el envío diario.
 */
class EnvioDeCorreos
{
    public const LLAMAR = 'Llamar si no contestó el correo';

    /**
     * Con `CRM_MAIL_*` el correo sale del buzón de la empresa; sin eso sale por
     * el mailer del sistema, a nombre del vendedor y con respuesta a su correo.
     */
    public static function conBuzonPropio(User $usuario): bool
    {
        return config('services.crm_envio.remitente') && config('mail.mailers.prospeccion.password')
            && (string) $usuario->organization_id === (string) config('services.crm_envio.organizacion');
    }

    /**
     * Sin buzón propio sale del correo del vendedor si es del dominio que el
     * mailer del sistema tiene verificado; si no, del remitente del sistema.
     */
    public static function remitente(User $usuario): string
    {
        $sistema = config('mail.from.address');

        return match (true) {
            self::conBuzonPropio($usuario) => config('services.crm_envio.remitente'),
            Str::after($usuario->email, '@') === Str::after($sistema, '@') => $usuario->email,
            default => $sistema,
        };
    }

    /**
     * Cada correo abre su propia conexión: el SMTP cierra las que se quedan
     * quietas entre un envío y otro ("421 Idle timeout").
     */
    public static function mailer(User $usuario): Mailer
    {
        $mailer = Mail::mailer(self::conBuzonPropio($usuario) ? 'prospeccion' : config('mail.default'));
        $transporte = $mailer->getSymfonyTransport();
        if ($transporte instanceof SmtpTransport) {
            $transporte->stop();
        }

        return $mailer;
    }

    /**
     * Toma un lugar del cupo diario de envíos (`CRM_ENVIOS_POR_DIA`), que
     * comparten el envío diario, el seguimiento y la bandeja. Cuenta por día
     * calendario en hora de México: con una ventana de 24 h, el cupo lleno de
     * ayer a las 9:30 seguía vigente hoy a las 9:30 y bloqueaba el envío.
     *
     * Lo que se manda a mano (bandeja o enviar_borrador) tiene además unos
     * lugares de reserva (`CRM_ENVIOS_MANUALES`): las campañas llenaban el cupo
     * temprano y ya no se podía contestar a un prospecto que sí pidió algo.
     */
    public static function cupoDelDia(int $organizationId, bool $manual = false): bool
    {
        $hoy = now('America/Mexico_City');
        $clave = 'crm-envio:'.$organizationId.':'.$hoy->toDateString();
        $tope = (int) config('services.crm_envio.por_dia')
            + ($manual ? (int) config('services.crm_envio.reserva_manual') : 0);

        return RateLimiter::attempt($clave, $tope, fn () => true, $hoy->secondsUntilEndOfDay() + 60);
    }

    /**
     * Sin copia al buzón propio: gastaba un lugar del cupo por cada correo. El
     * correo completo queda en la bitácora del prospecto y el resumen del día
     * llega por `avisarResumen`. Con `$definitivo` en false sale como prueba.
     */
    public static function mandar(CrmBorrador $borrador, string $para, bool $definitivo, User $usuario): bool
    {
        $propio = self::conBuzonPropio($usuario);
        $remitente = self::remitente($usuario);
        $nombre = $propio ? config('services.crm_envio.nombre') : $usuario->name;

        // Con la tarjeta de servicios sale también en HTML; el texto plano va igual.
        $vista = self::conTarjeta($borrador, $definitivo)
            ? ['html' => 'emails.prospecto', 'raw' => $borrador->cuerpo]
            : ['raw' => $borrador->cuerpo];

        try {
            self::mailer($usuario)->send($vista, ['texto' => $borrador->cuerpo, 'tarjeta' => true], function ($m) use ($borrador, $para, $definitivo, $remitente, $nombre, $usuario, $propio) {
                $borrador->message_id = SeguimientoDeProspectos::encabezadosDeHilo($m, $borrador, $remitente);
                $m->from($remitente, $nombre)
                    ->replyTo($propio ? $remitente : $usuario->email, $nombre)
                    ->to($para)
                    ->subject($definitivo ? $borrador->asunto : __('[Prueba] :asunto', ['asunto' => $borrador->asunto]));
            });
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        if ($borrador->exists && $borrador->isDirty('message_id')) {
            $borrador->save();
        }

        return true;
    }

    /**
     * La tarjeta de servicios (estilo flyer) va sólo en el primer correo y no en
     * las campañas de `crm.tarjeta.sin`. Apagada (`CRM_TARJETA`), sólo sale en
     * las pruebas, para poder verla antes de encenderla.
     */
    public static function conTarjeta(CrmBorrador $borrador, bool $definitivo): bool
    {
        $primero = (int) ($borrador->toque ?: 1) === 1;
        $campana = $borrador->campana ?: 'software';

        return $primero && ! in_array($campana, config('crm.tarjeta.sin', []), true)
            && (! $definitivo || config('crm.tarjeta.activa'));
    }

    /**
     * Resumen al buzón de la empresa de lo que salió en un envío automático:
     * a quién se le escribió y qué falló.
     */
    public static function avisarResumen(User $dueno, string $titulo, string $intro, array $lineas): void
    {
        $buzon = self::remitente($dueno);
        $fallidos = count(array_filter($lineas, fn ($l) => str_starts_with($l, '✗')));
        $texto = $intro."\n\n".implode("\n\n", $lineas)
            .($fallidos ? "\n\n✗ = no se pudo enviar; quedó en ".route('crm.correos').' para mandarlo a mano.' : '')
            ."\n\nEmbudo: ".route('crm.tablero');

        try {
            self::mailer($dueno)->raw($texto, fn ($m) => $m->from($buzon, 'ERP Juancker')->to($buzon)
                ->subject($titulo.': '.(count($lineas) - $fallidos).' correos a prospectos'));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Ya salió: queda en la bitácora y se agenda el seguimiento para que el
     * prospecto no se enfríe.
     */
    public static function registrarEnviado(CrmBorrador $borrador, ?User $usuario): void
    {
        $lead = $borrador->lead;

        CrmActivity::create([
            'organization_id' => $lead->organization_id,
            'lead_id' => $lead->id,
            'user_id' => $usuario?->id,
            'tipo' => 'email',
            'descripcion' => $borrador->asunto."\n\n".$borrador->cuerpo,
            'completada_at' => now(),
        ]);
        // Sólo a quien vale la pena llamar se le agenda, y ya que salieron los 3
        // correos: si no, se juntan cientos de llamadas vencidas.
        $llamar = config('crm.llamadas.activas') && ! $lead->proxima_accion_at && $lead->esParaLlamar();
        $lead->update(['ultimo_contacto_at' => now()] + (! $llamar ? [] : [
            'proxima_accion' => self::LLAMAR,
            'proxima_accion_at' => AgendaDeLlamadas::primerDiaDesde(now()->addWeekdays((int) config('crm.llamadas.dias_habiles_despues'))),
        ]));
        $borrador->update(['enviado_at' => now()]);

        // Del primer paso del embudo ("Nuevo") pasa al siguiente ("Contactado").
        [$primera, $siguiente] = CrmStage::paraOrganizacion($lead->organization_id)->take(2)->pad(2, null)->all();
        if ($siguiente && $lead->stage_id === $primera?->id) {
            CrmController::aplicarEtapa($lead, $siguiente, $primera->nombre);
        }
    }
}
