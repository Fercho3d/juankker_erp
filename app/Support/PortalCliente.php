<?php

namespace App\Support;

use App\Mail\PortalEnlaceMail;
use App\Models\PortalAcceso;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Entrada al portal del cliente sin contraseña: un enlace de un solo uso al
 * correo que el despacho dio de alta. En la sesión sólo queda el correo; cada
 * página vuelve a revisar que ese correo tenga acceso al contribuyente.
 */
class PortalCliente
{
    public const SESION = 'portal.email';

    public const DESDE = 'portal.desde';

    /** Minutos que vale el enlace que se pide desde el portal, y el de la invitación. */
    public const VIGENCIA = 20;

    public const VIGENCIA_INVITACION = 60 * 72;

    /** Horas que dura la sesión del portal. */
    public const HORAS = 12;

    /** Manda el enlace si el correo tiene algún acceso; no dice si lo tiene. */
    public static function enviarEnlace(string $email, ?PortalAcceso $invitacion = null): void
    {
        $email = Str::lower(trim($email));
        $accesos = self::accesos($email);
        if ($accesos->isEmpty()) {
            return;
        }
        $token = Str::random(64);
        DB::table('portal_enlaces')->insert(['email' => $email, 'token_hash' => hash('sha256', $token), 'ip' => request()->ip(),
            'expira_at' => now()->addMinutes($invitacion ? self::VIGENCIA_INVITACION : self::VIGENCIA)]);

        Mail::to($email)->send(new PortalEnlaceMail(route('portal.entrar', $token), $invitacion, $invitacion ? 72 : self::VIGENCIA));
    }

    /** El correo del enlace, si es válido; lo deja usado. */
    public static function canjear(string $token): ?string
    {
        return DB::transaction(function () use ($token) {
            $enlace = DB::table('portal_enlaces')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if (! $enlace || $enlace->usado_at || now()->gt($enlace->expira_at)) {
                return null;
            }
            DB::table('portal_enlaces')->where('id', $enlace->id)->update(['usado_at' => now()]);

            return self::accesos($enlace->email)->isNotEmpty() ? $enlace->email : null;
        });
    }

    /** @return Collection<int, PortalAcceso> */
    public static function accesos(?string $email): Collection
    {
        return $email ? PortalAcceso::where('email', Str::lower($email))->with('contribuyente', 'organization:id,name')->get()
            ->filter(fn ($a) => $a->contribuyente && $a->organization) : collect();
    }
}
