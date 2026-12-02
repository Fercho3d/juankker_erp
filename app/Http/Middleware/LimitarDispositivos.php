<?php

namespace App\Http\Middleware;

use App\Models\SesionActiva;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cada usuario puede tener la sesión abierta en `auth.max_dispositivos`
 * dispositivos a la vez, para que una cuenta no se comparta pasando la
 * contraseña. Al entrar en uno más se cierra el que lleva más tiempo sin
 * usarse: ese dispositivo vuelve a pedir la contraseña (también se le borra
 * el "recordarme").
 *
 * No cuentan el superadmin ni el superadmin que entra como un usuario.
 */
class LimitarDispositivos
{
    public const CLAVE = 'dispositivo';

    public function handle(Request $request, Closure $next): Response
    {
        $antes = Auth::guard('web')->user();
        if ($antes && $this->aplica($request, $antes)) {
            $guardado = $request->session()->get(self::CLAVE);
            if (($guardado['user'] ?? null) === $antes->id) {
                if (! $this->sigueAbierta($antes, $guardado['token'])) {
                    return $this->sacar($request);
                }
            } else {
                $this->registrar($request, $antes);
            }
        }

        $respuesta = $next($request);

        // Acaba de iniciar sesión en esta petición: se registra ya.
        $despues = Auth::guard('web')->user();
        if (! $antes && $despues && $this->aplica($request, $despues)) {
            $this->registrar($request, $despues);
        }

        return $respuesta;
    }

    private function aplica(Request $request, User $user): bool
    {
        return ! $user->is_superadmin && ! $request->session()->has('impersonator_id');
    }

    private function sigueAbierta(User $user, string $token): bool
    {
        $sesion = SesionActiva::where('user_id', $user->id)->where('token', $token)->first();
        if ($sesion && $sesion->ultimo_uso->lt(now()->subMinute())) {
            $sesion->update(['ultimo_uso' => now()]);
        }

        return (bool) $sesion;
    }

    private function registrar(Request $request, User $user): void
    {
        $token = Str::random(40);
        SesionActiva::create(['user_id' => $user->id, 'token' => $token, 'ip' => $request->ip(),
            'navegador' => Str::limit((string) $request->userAgent(), 250, ''), 'ultimo_uso' => now()]);
        $request->session()->put(self::CLAVE, ['user' => $user->id, 'token' => $token]);

        $conservar = SesionActiva::where('user_id', $user->id)->orderByDesc('ultimo_uso')->orderByDesc('id')
            ->limit(max(1, (int) config('auth.max_dispositivos')))->pluck('id');
        SesionActiva::where('user_id', $user->id)->whereNotIn('id', $conservar)->delete();
    }

    private function sacar(Request $request): Response
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $mensaje = __('Tu sesión se cerró porque tu cuenta se abrió en otro dispositivo. Cada usuario puede tener su sesión abierta en :n dispositivos a la vez.',
            ['n' => config('auth.max_dispositivos')]);

        if ($request->expectsJson()) {
            return response()->json(['message' => $mensaje], 401);
        }

        return redirect()->route('login')->withErrors(['email' => $mensaje]);
    }

    /** Al cerrar sesión se libera el lugar de este dispositivo. */
    public static function liberar(Request $request): void
    {
        if ($token = $request->session()->get(self::CLAVE)['token'] ?? null) {
            SesionActiva::where('token', $token)->delete();
        }
    }
}
