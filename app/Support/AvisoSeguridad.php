<?php

namespace App\Support;

use App\Mail\AvisoSeguridadMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/** Correo al usuario cada vez que cambia algo sensible de su cuenta (e.firma, dos pasos). */
final class AvisoSeguridad
{
    public static function enviar(User $user, string $que): void
    {
        $texto = __("Hola :nombre:\n\n:que el :fecha (hora del centro de México) desde la dirección IP :ip.\n\nSi fuiste tú, no tienes que hacer nada. Si no, cambia tu contraseña de inmediato y escríbenos a :correo.\n\nJuancker ERP", [
            'nombre' => $user->name,
            'que' => $que,
            'fecha' => now('America/Mexico_City')->format('d/m/Y H:i'),
            'ip' => request()->ip() ?? '—',
            'correo' => config('legal.correo'),
        ]);

        rescue(fn () => Mail::to($user->email)->send(new AvisoSeguridadMail($texto)), null, true);
    }
}
