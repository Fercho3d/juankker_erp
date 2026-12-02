<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Lo que pasa al entrar, con o sin verificación en dos pasos. */
final class InicioDeSesion
{
    /** Pendiente del código: se guarda quién y hasta cuándo, sin iniciar sesión. */
    public static function pedirCodigo(Request $request, User $user, bool $recordar): RedirectResponse
    {
        $request->session()->regenerate();
        $request->session()->put('dos_pasos.login', ['id' => $user->id, 'recordar' => $recordar, 'hasta' => now()->addMinutes(5)->timestamp]);

        return redirect()->route('login.dos-pasos');
    }

    public static function completar(Request $request, User $user, bool $recordar): RedirectResponse
    {
        Auth::login($user, $recordar);
        $request->session()->regenerate();
        $user->forceFill([
            'last_login_at' => now(),
            'login_count' => (int) $user->login_count + 1,
        ])->save();
        AuditLog::record('login');

        return redirect()->intended($user->inicio());
    }
}
