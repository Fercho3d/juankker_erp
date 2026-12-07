<?php

namespace App\Support;

use App\Mail\RespuestaProspectoMail;
use App\Models\CrmActivity;
use App\Models\Lead;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Pasa a la bitácora los correos que los prospectos mandan al buzón de la
 * empresa, y deja la respuesta como lo primero que hay que atender.
 */
class RespuestasDeProspectos
{
    /** Dominios de correo personal: ahí un mismo dominio no identifica a una empresa. */
    private const DOMINIOS_PERSONALES = [
        'gmail.com', 'hotmail.com', 'hotmail.es', 'outlook.com', 'outlook.es', 'live.com', 'live.com.mx',
        'yahoo.com', 'yahoo.com.mx', 'icloud.com', 'msn.com', 'prodigy.net.mx', 'me.com', 'aol.com',
    ];

    /** @return bool si se registró (false si no es de un prospecto o ya estaba) */
    public static function registrar(int $organizationId, string $de, string $asunto, string $texto, string $mensajeId, CarbonInterface $fecha, string $encabezados = ''): bool
    {
        $de = Str::lower(trim($de));
        // El encabezado Date viene con la zona del remitente; la base guarda en la de la app (UTC)
        $fecha = \Illuminate\Support\Carbon::instance($fecha)->setTimezone(config('app.timezone'));
        $asunto = self::decodificar($asunto);
        $lead = self::prospectoDe($organizationId, $de);
        $yaEsta = CrmActivity::deOrganizacion($organizationId)->where('mensaje_id', $mensajeId)->exists();

        if (! $lead || $yaEsta) {
            return false;
        }

        // Si contestó otra persona de la empresa, que quede claro quién.
        $quien = Str::lower($lead->email) === $de ? '' : " (desde {$de})";
        $automatica = self::esAutomatica($de, $asunto, $texto, $encabezados);
        $limpio = self::sinCitas($texto);

        CrmActivity::create([
            'organization_id' => $organizationId,
            'lead_id' => $lead->id,
            'tipo' => 'email',
            'descripcion' => Str::limit(($automatica ? 'Respuesta automática' : 'Respondió')."{$quien}: {$asunto}\n\n".$limpio, 5000),
            'mensaje_id' => $mensajeId,
            'completada_at' => $fecha,
        ]);

        // Un fuera de oficina o un rebote queda en la bitácora, pero no pide
        // contestar ni avisa: sólo lo que escribió una persona.
        if ($automatica) {
            return true;
        }

        $lead->update([
            'ultimo_contacto_at' => $fecha,
            'proxima_accion' => 'Contestar su correo',
            'proxima_accion_at' => now(),
        ]);
        self::avisar($lead, $de, $asunto, $limpio);

        return true;
    }

    /**
     * Fuera de oficina, rebotes, tickets de mesa de ayuda y cambios de correo
     * automáticos. Primero por encabezados (RFC 3834), luego por remitente y
     * por las frases que usan los sistemas.
     */
    public static function esAutomatica(string $de, string $asunto, string $texto, string $encabezados = ''): bool
    {
        if (preg_match('/^(auto-submitted:\s*auto-|x-autoreply:|x-autorespond:|precedence:\s*(auto_reply|bulk|junk))/mi', $encabezados)) {
            return true;
        }
        if (preg_match('/^(mailer-daemon|postmaster|no-?reply|noreply|donotreply|notificaciones?|soporte|support)@/i', $de)) {
            return true;
        }

        $frases = 'fuera de (la )?oficina|respuesta autom[aá]tica|out of (the )?office|automatic reply|auto(matic)?[- ]?reply|autoreply'
            .'|undeliverable|delivery status|no (se )?(pudo|puede) entregar|mail delivery failed|returned mail'
            .'|solicitud recibida|hemos recibido su (solicitud|mensaje|correo)|ticket|comparta sus comentarios'
            .'|me encuentro (fuera|de vacaciones|ausente)|estar[eé] (fuera|ausente)|de vacaciones';

        return (bool) preg_match('/'.$frases.'/iu', $asunto.' '.Str::limit($texto, 600, ''));
    }

    /** Asuntos como "=?iso-8859-1?Q?Re:_Juancker_=B7...?=" a texto legible. */
    public static function decodificar(string $asunto): string
    {
        if (! str_contains($asunto, '=?')) {
            return $asunto;
        }
        $texto = iconv_mime_decode($asunto, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $texto === false ? $asunto : trim($texto);
    }

    /** Correo al buzón de avisos; si falla, el registro en el CRM no se pierde. */
    private static function avisar(Lead $lead, string $de, string $asunto, string $texto): void
    {
        $para = config('services.avisos.respuestas') ?: config('services.avisos.registro');

        if ($para) {
            rescue(fn () => Mail::to($para)->send(new RespuestaProspectoMail($lead, $de, $asunto, $texto)), null, true);
        }
    }

    /**
     * Primero por correo exacto. Si no, por dominio de la empresa: es común que
     * se escriba a ventas@ y conteste el dueño desde su propio correo. Sólo entre
     * prospectos ya contactados, para no atribuir correos ajenos.
     */
    private static function prospectoDe(int $organizationId, string $de): ?Lead
    {
        $exacto = Lead::deOrganizacion($organizationId)->whereRaw('LOWER(email) = ?', [$de])->first();
        if ($exacto) {
            return $exacto;
        }

        $dominio = Str::after($de, '@');
        if ($dominio === '' || $dominio === $de || in_array($dominio, self::DOMINIOS_PERSONALES, true)) {
            return null;
        }

        return Lead::deOrganizacion($organizationId)
            ->whereNotNull('ultimo_contacto_at')
            ->whereRaw('LOWER(email) LIKE ?', ['%@'.$dominio])
            ->orderByDesc('ultimo_contacto_at')
            ->first();
    }

    /** Lo que escribió el prospecto, sin el correo original que viene citado abajo. */
    public static function sinCitas(string $texto): string
    {
        $corte = preg_split('/^(>|El .+escribi[oó]:|On .+wrote:|-{2,} ?(Mensaje original|Original Message))/miu', $texto, 2);

        return trim($corte[0] ?? $texto);
    }
}
