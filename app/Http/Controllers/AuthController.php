<?php

namespace App\Http\Controllers;

use App\Mail\CodigoVerificacionMail;
use App\Mail\NuevoRegistroMail;
use App\Mail\PruebaActivadaMail;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Rules\Turnstile;
use App\Support\InicioDeSesion;
use App\Support\LoginThrottle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /* ==================== REGISTRO (con OTP) ==================== */

    /**
     * Con `?plan=` (uno de pago que no es el de prueba) se recuerda el plan:
     * al verificar el correo pasa directo a pagarlo.
     */
    public function showRegisterForm(Request $request)
    {
        $plan = $this->planAContratar($request->query('plan'));
        if ($plan && Auth::check()) {
            return redirect()->route('subscription.upgrade', $plan->key);
        }
        $plan ? $request->session()->put('plan_a_contratar', $plan->key) : $request->session()->forget('plan_a_contratar');

        return view('auth.register', ['planAContratar' => $plan]);
    }

    private function planAContratar(?string $key): ?Plan
    {
        $plan = $key ? Plan::where('key', $key)->where('activo', true)->first() : null;

        return $plan && ! $plan->conPrueba() && ! $plan->isFree() ? $plan : null;
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'organization_name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => ['required', 'confirmed', Password::defaults()],
            'cf-turnstile-response' => [new Turnstile],
        ]);

        $request->session()->put('pending_registration', [
            'name' => $data['name'],
            'organization_name' => $data['organization_name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        $this->sendOtp($request, $data['email']);

        return redirect()->route('register.verify')
            ->with('status', __('Te enviamos un código de verificación a tu correo.'));
    }

    public function showVerifyForm(Request $request)
    {
        if (! $request->session()->has('pending_registration')) {
            return redirect()->route('register');
        }

        return view('auth.verify-otp');
    }

    public function verifyOtp(Request $request)
    {
        $request->validate(['code' => 'required|string']);

        $otp = $request->session()->get('otp');
        $pending = $request->session()->get('pending_registration');

        if (! $otp || ! $pending) {
            return redirect()->route('register');
        }

        if (now()->timestamp > $otp['expires']) {
            throw ValidationException::withMessages(['code' => __('El código expiró. Solicita uno nuevo.')]);
        }

        if (($otp['attempts'] ?? 0) >= 5) {
            throw ValidationException::withMessages(['code' => __('Demasiados intentos. Solicita un código nuevo.')]);
        }

        if (! hash_equals($otp['code'], trim($request->code))) {
            $otp['attempts'] = ($otp['attempts'] ?? 0) + 1;
            $request->session()->put('otp', $otp);
            throw ValidationException::withMessages(['code' => __('Código incorrecto.')]);
        }

        $user = $this->createAccount($pending);
        $request->session()->forget(['otp', 'pending_registration']);
        $plan = $this->planAContratar($request->session()->pull('plan_a_contratar'));

        Auth::login($user);
        $request->session()->regenerate();

        if ($plan) {
            return redirect()->route('subscription.upgrade', $plan->key)
                ->with('status', __('Tu cuenta está lista. Completa el pago para activar el plan :plan.', ['plan' => __($plan->name)]));
        }

        return redirect('/')->with('status', __('¡Tu prueba gratuita de 14 días está activa!'));
    }

    public function resendOtp(Request $request)
    {
        $pending = $request->session()->get('pending_registration');

        if (! $pending) {
            return redirect()->route('register');
        }

        $this->sendOtp($request, $pending['email']);

        return back()->with('status', __('Te enviamos un nuevo código.'));
    }

    private function sendOtp(Request $request, string $email): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $request->session()->put('otp', [
            'code' => $code,
            'expires' => now()->addMinutes(10)->timestamp,
            'attempts' => 0,
        ]);

        Mail::to($email)->send(new CodigoVerificacionMail($code));
    }

    /**
     * La prueba de 14 días es del plan más chico (`Organization::PLAN_PRUEBA`),
     * con sus módulos y límites; al vencer, la empresa paga para seguir. Los
     * demás planes se pagan desde el inicio. Una invitación puede traer su plan.
     */
    private function createAccount(array $pending, string $environment = 'produccion', ?string $plan = null): User
    {
        $planPrueba = Plan::where('key', $plan ?: Organization::PLAN_PRUEBA)->first() ?? Plan::where('key', 'gratis')->first();
        $organization = new Organization([
            'name' => $pending['organization_name'],
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(Organization::TRIAL_DAYS),
            'environment' => $environment,
        ]);
        $organization->applyPlan($planPrueba);
        $organization->save();

        $user = User::create([
            'name' => $pending['name'],
            'email' => $pending['email'],
            'password' => $pending['password'],
            'organization_id' => $organization->id,
        ]);

        $organization->update(['owner_id' => $user->id]);

        AuditLog::record('registro', $organization);
        NuevoRegistroMail::notificar($user, $organization);
        rescue(fn () => Mail::to($user->email)->send(new PruebaActivadaMail($user, $organization)), null, false);

        return $user;
    }

    /* ==================== LOGIN ==================== */

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
            'cf-turnstile-response' => [new Turnstile],
        ]);

        $email = $credentials['email'];
        $ip = $request->ip();
        $throttle = new LoginThrottle;

        if ($secs = $throttle->bloqueado($email, $ip)) {
            throw ValidationException::withMessages([
                'email' => __('Demasiados intentos. Intenta de nuevo en :min min.', ['min' => ceil($secs / 60)]),
            ]);
        }

        $remember = $request->boolean('remember');

        if (Auth::validate(['email' => $email, 'password' => $credentials['password']])) {
            $throttle->exito($email, $ip);
            $user = Auth::getProvider()->retrieveByCredentials(['email' => $email]);

            if (! $user->activo) {
                return back()->withErrors(['email' => __('Tu acceso a esta organización está desactivado.')])->onlyInput('email');
            }

            // Con verificación en dos pasos no entra hasta dar el código de su app.
            return $user->tieneDosPasos()
                ? InicioDeSesion::pedirCodigo($request, $user, $remember)
                : InicioDeSesion::completar($request, $user, $remember);
        }

        $throttle->fallo($email, $ip);

        return back()->withErrors([
            'email' => __('auth.failed'),
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        \App\Http\Middleware\LimitarDispositivos::liberar($request);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /* ==================== INVITACIONES BETA ==================== */

    public function showInvitation(string $token)
    {
        $invitation = Invitation::where('token', $token)->firstOrFail();

        if ($invitation->isAccepted() || $invitation->isExpired()) {
            return redirect()->route('register')
                ->withErrors(['email' => __('Esta invitación ya no es válida.')]);
        }

        return view('auth.invitation', compact('invitation'));
    }

    public function acceptInvitation(Request $request, string $token)
    {
        $invitation = Invitation::where('token', $token)->firstOrFail();

        abort_if($invitation->isAccepted() || $invitation->isExpired(), 403);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'organization_name' => 'required|string|max:255',
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $this->createAccount([
            'name' => $data['name'],
            'organization_name' => $data['organization_name'],
            'email' => $invitation->email,
            'password' => Hash::make($data['password']),
        ], $invitation->environment, $invitation->plan);

        $invitation->update(['accepted_at' => now()]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/')->with('status', __('¡Bienvenido! Tu prueba de 14 días está activa.'));
    }
}
