<?php

namespace App\Http\Controllers;

use App\Mail\CodigoAccesoMail;
use App\Models\User;
use App\Rules\Turnstile;
use App\Support\InicioDeSesion;
use App\Support\LoginThrottle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Entrar sin contraseña: un código de 6 dígitos al correo de la cuenta.
 *
 * - El código vale 10 minutos, sólo en el navegador que lo pidió (va en su
 *   sesión, como hash) y admite 5 intentos; después hay que pedir otro.
 * - Pedirlo no revela si el correo tiene cuenta: la respuesta es la misma.
 * - Hasta 3 códigos por correo cada 15 minutos y 10 por IP cada hora, con
 *   captcha, y los fallos cuentan en el mismo bloqueo que la contraseña.
 * - Con verificación en dos pasos activa, después del código pide el de la app.
 */
class LoginCodigoController extends Controller
{
    public const MINUTOS = 10;

    public const INTENTOS = 5;

    public function form(Request $request)
    {
        return view('auth.login-codigo', ['email' => old('email', $request->session()->get('login_codigo.email'))]);
    }

    public function enviar(Request $request)
    {
        $datos = $request->validate(['email' => ['required', 'email', 'max:255'], 'cf-turnstile-response' => [new Turnstile]]);
        $email = mb_strtolower(trim($datos['email']));
        $ip = (string) $request->ip();
        if ($secs = (new LoginThrottle)->bloqueado($email, $ip)) {
            throw ValidationException::withMessages(['email' => __('Demasiados intentos. Intenta de nuevo en :min min.', ['min' => ceil($secs / 60)])]);
        }
        foreach (['login-codigo:correo:'.sha1($email) => [3, 900], 'login-codigo:ip:'.$ip => [10, 3600]] as $clave => [$max, $segundos]) {
            if (RateLimiter::tooManyAttempts($clave, $max)) {
                throw ValidationException::withMessages(['email' => __('Ya pediste varios códigos. Intenta de nuevo en :min min.', ['min' => ceil(RateLimiter::availableIn($clave) / 60)])]);
            }
            RateLimiter::hit($clave, $segundos);
        }

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $user = User::where('email', $email)->first();
        if ($user && $user->activo) {
            try {
                Mail::to($user->email)->send(new CodigoAccesoMail($codigo, self::MINUTOS));
            } catch (Throwable $e) {
                Log::error('Código de acceso: no se pudo mandar el correo', ['user' => $user->id, 'error' => $e->getMessage()]);
                throw ValidationException::withMessages(['email' => __('No pudimos mandar el correo. Intenta de nuevo o entra con tu contraseña.')]);
            }
        }
        // Sin cuenta (o desactivada) se guarda igual, para que la pantalla no lo delate; nunca coincide
        $request->session()->put('login_codigo', ['email' => $email, 'id' => $user?->activo ? $user->id : null,
            'hash' => hash_hmac('sha256', $codigo, (string) config('app.key')), 'hasta' => now()->addMinutes(self::MINUTOS)->timestamp,
            'intentos' => 0, 'recordar' => $request->boolean('remember')]);

        return redirect()->route('login.codigo.verificar')
            ->with('status', __('Si :e tiene cuenta, te mandamos un código. Revisa también la carpeta de correo no deseado.', ['e' => $email]));
    }

    public function formVerificar(Request $request)
    {
        $pendiente = $request->session()->get('login_codigo');
        if (! $pendiente) {
            return redirect()->route('login.codigo');
        }

        return view('auth.login-codigo-verificar', ['email' => $pendiente['email']]);
    }

    public function verificar(Request $request)
    {
        $request->validate(['codigo' => 'required|string|max:20']);
        $p = $request->session()->get('login_codigo');
        if (! $p) {
            return redirect()->route('login.codigo');
        }
        $ip = (string) $request->ip();
        $throttle = new LoginThrottle;
        if ($secs = $throttle->bloqueado($p['email'], $ip)) {
            throw ValidationException::withMessages(['codigo' => __('Demasiados intentos. Intenta de nuevo en :min min.', ['min' => ceil($secs / 60)])]);
        }
        if (now()->timestamp > $p['hasta'] || $p['intentos'] >= self::INTENTOS) {
            $request->session()->forget('login_codigo');

            return redirect()->route('login.codigo')->withErrors(['email' => now()->timestamp > $p['hasta']
                ? __('El código expiró. Pide uno nuevo.') : __('Demasiados intentos con ese código. Pide uno nuevo.')])->withInput(['email' => $p['email']]);
        }

        $codigo = preg_replace('/\D/', '', $request->input('codigo'));
        $user = $p['id'] ? User::find($p['id']) : null;
        if (! $user || ! $user->activo || ! hash_equals($p['hash'], hash_hmac('sha256', $codigo, (string) config('app.key')))) {
            $p['intentos']++;
            $request->session()->put('login_codigo', $p);
            $throttle->fallo($p['email'], $ip);

            throw ValidationException::withMessages(['codigo' => __('Código incorrecto.')]);
        }

        $request->session()->forget('login_codigo');
        $throttle->exito($p['email'], $ip);
        RateLimiter::clear('login-codigo:correo:'.sha1($p['email']));
        // Recibir el código prueba que el correo es suyo
        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user->tieneDosPasos()
            ? InicioDeSesion::pedirCodigo($request, $user, $p['recordar'])
            : InicioDeSesion::completar($request, $user, $p['recordar']);
    }
}
