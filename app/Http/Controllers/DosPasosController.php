<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SatCredencial;
use App\Models\User;
use App\Support\AvisoSeguridad;
use App\Support\InicioDeSesion;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Verificación en dos pasos con una app de autenticación (TOTP). Activa, la
 * pide al entrar y antes de usar o subir la e.firma.
 */
class DosPasosController extends Controller
{
    private const INTENTOS = 5;

    public function mostrar(Request $request)
    {
        $user = Auth::user();
        $secreto = null;
        if (! $user->tieneDosPasos()) {
            $secreto = $request->session()->get('dos_pasos.nuevo') ?? tap(Totp::nuevoSecreto(), fn ($s) => $request->session()->put('dos_pasos.nuevo', $s));
        }

        return view('auth.dos-pasos', [
            'user' => $user,
            'secreto' => $secreto,
            'qr' => $secreto ? Totp::qrSvg(Totp::uri($secreto, $user->email)) : null,
            'conEfirma' => SatCredencial::where('user_id', $user->id)->exists(),
        ]);
    }

    public function activar(Request $request)
    {
        $request->validate(['codigo' => 'required|string|max:10']);
        $user = Auth::user();
        $secreto = $request->session()->get('dos_pasos.nuevo');
        $this->limitar('activar:'.$user->id);

        $paso = $secreto ? Totp::verificar($secreto, $request->codigo) : null;
        if ($paso === null) {
            $this->fallo('activar:'.$user->id);
        }

        $user->forceFill(['dos_pasos_secreto' => $secreto, 'dos_pasos_at' => now(), 'dos_pasos_paso' => $paso])->save();
        $request->session()->forget('dos_pasos.nuevo');
        AuditLog::record('dos_pasos_activado', $user);
        AvisoSeguridad::enviar($user, __('Se activó la verificación en dos pasos en tu cuenta'));

        return redirect()->intended(route('dos-pasos.mostrar'))->with('status', __('Verificación en dos pasos activada.'));
    }

    public function desactivar(Request $request)
    {
        $request->validate(['current_password' => 'required|string', 'codigo' => 'required|string|max:10']);
        $user = Auth::user();

        if (SatCredencial::where('user_id', $user->id)->exists()) {
            return back()->withErrors(['codigo' => __('Primero elimina la e.firma guardada: sin verificación en dos pasos no se puede tener guardada.')]);
        }

        $this->limitar('desactivar:'.$user->id);
        if (! Hash::check($request->current_password, $user->password) || ! $user->codigoDosPasosValido($request->codigo)) {
            $this->fallo('desactivar:'.$user->id);
        }

        $user->forceFill(['dos_pasos_secreto' => null, 'dos_pasos_at' => null, 'dos_pasos_paso' => null])->save();
        AuditLog::record('dos_pasos_desactivado', $user);
        AvisoSeguridad::enviar($user, __('Se desactivó la verificación en dos pasos de tu cuenta'));

        return redirect()->route('dos-pasos.mostrar')->with('status', __('Verificación en dos pasos desactivada.'));
    }

    /* ---------- Al entrar ---------- */

    public function formLogin(Request $request)
    {
        return $this->pendiente($request) ? view('auth.dos-pasos-login') : redirect()->route('login');
    }

    public function verificarLogin(Request $request)
    {
        $request->validate(['codigo' => 'required|string|max:10']);
        $user = $this->pendiente($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => __('Tu sesión expiró. Vuelve a entrar.')]);
        }

        $this->limitar('login:'.$user->id);
        if (! $user->codigoDosPasosValido($request->codigo)) {
            $this->fallo('login:'.$user->id);
        }

        $recordar = (bool) $request->session()->pull('dos_pasos.login.recordar');
        $request->session()->forget('dos_pasos.login');
        RateLimiter::clear('dos-pasos:login:'.$user->id);

        return InicioDeSesion::completar($request, $user, $recordar);
    }

    private function pendiente(Request $request): ?User
    {
        $p = $request->session()->get('dos_pasos.login');
        if (! $p || $p['hasta'] < now()->timestamp) {
            return null;
        }
        $user = User::find($p['id']);

        return $user && $user->activo && $user->tieneDosPasos() ? $user : null;
    }

    /* ---------- Fuerza bruta: 5 intentos cada 5 minutos por usuario ---------- */

    private function limitar(string $clave): void
    {
        if (RateLimiter::tooManyAttempts('dos-pasos:'.$clave, self::INTENTOS)) {
            throw ValidationException::withMessages(['codigo' => __('Demasiados intentos. Espera :min min.', ['min' => ceil(RateLimiter::availableIn('dos-pasos:'.$clave) / 60)])]);
        }
    }

    private function fallo(string $clave): never
    {
        RateLimiter::hit('dos-pasos:'.$clave, 300);

        throw ValidationException::withMessages(['codigo' => __('El código no es correcto o ya se usó. Usa el que muestra tu app ahora.')]);
    }
}
