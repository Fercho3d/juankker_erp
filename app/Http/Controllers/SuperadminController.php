<?php

namespace App\Http\Controllers;

use App\Mail\InvitacionMail;
use App\Models\AuditLog;
use App\Models\BetaRequest;
use App\Models\Invitation;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SuperadminController extends Controller
{
    /* ==================== DASHBOARD / KPIs ==================== */

    public function dashboard()
    {
        $kpis = [
            'orgs' => Organization::count(),
            'orgs_activas' => Organization::where('subscription_status', 'active')->count(),
            'orgs_trial' => Organization::where('subscription_status', 'trial')->count(),
            'orgs_baja' => Organization::whereIn('subscription_status', ['expired', 'cancelled'])->count(),
            'usuarios' => User::where('is_superadmin', false)->count(),
            'ingreso_mensual' => $this->mrr(),
        ];

        $porPlan = Organization::selectRaw('plan, count(*) as total')
            ->groupBy('plan')->pluck('total', 'plan');

        $porEstado = Organization::selectRaw('subscription_status, count(*) as total')
            ->groupBy('subscription_status')->pluck('total', 'subscription_status');

        return view('superadmin.dashboard', compact('kpis', 'porPlan', 'porEstado'));
    }

    /** Ingreso mensual recurrente estimado según planes activos. */
    private function mrr(): float
    {
        $precios = Plan::pluck('price', 'key');

        return Organization::where('subscription_status', 'active')->get()
            ->sum(fn ($o) => (float) ($precios[$o->plan] ?? 0));
    }

    /** Ventas de una org sin el global scope de tenant. */
    private function salesFor(int $orgId)
    {
        return \App\Models\Sale::withoutGlobalScopes()->where('organization_id', $orgId);
    }

    /* ==================== ORGANIZACIONES ==================== */

    public function index(Request $request)
    {
        $orgs = Organization::query()
            ->withCount(['users', 'products'])
            ->with('owner:id,name,email')
            // Por nombre de la empresa o por el correo / nombre de cualquiera de sus usuarios
            ->when($request->q, fn ($qq, $t) => $qq->where(fn ($w) => $w->where('name', 'like', "%{$t}%")
                ->orWhereHas('users', fn ($u) => $u->where('email', 'like', "%{$t}%")->orWhere('name', 'like', "%{$t}%"))))
            ->when($request->status, fn ($qq) => $qq->where('subscription_status', $request->status))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('superadmin.index', compact('orgs'));
    }

    public function show(Organization $organization)
    {
        $usuarios = $organization->users()->with('role:id,nombre')
            ->orderByDesc('activo')->orderByDesc('last_login_at')->get();

        $stats = [
            'usuarios' => $organization->userCount(),
            'productos' => $organization->productCount(),
            'ventas' => $this->salesFor($organization->id)->count(),
            'ingresos' => $this->salesFor($organization->id)->sum('total'),
        ];

        $actividad = AuditLog::where('organization_id', $organization->id)
            ->with('user')->latest()->limit(20)->get();

        return view('superadmin.show', compact('organization', 'usuarios', 'stats', 'actividad'));
    }

    /* ==================== ESTADÍSTICAS DE USO ==================== */

    public function uso()
    {
        $orgs = Organization::query()
            ->withCount(['users', 'products'])
            ->orderByDesc('created_at')->get()
            ->map(function ($o) {
                $o->ventas_count = $this->salesFor($o->id)->count();
                $o->ingresos = $this->salesFor($o->id)->sum('total');
                $o->ultima_actividad = AuditLog::where('organization_id', $o->id)->max('created_at');

                return $o;
            });

        $usuarios = User::where('is_superadmin', false)
            ->with('organization:id,name')
            ->orderByDesc('last_login_at')->limit(50)->get();

        return view('superadmin.uso', compact('orgs', 'usuarios'));
    }

    /* ==================== SUSCRIPCIÓN DE UNA ORG ==================== */

    public function updateSubscription(Request $request, Organization $organization)
    {
        $data = $request->validate([
            'plan' => 'required|string|exists:plans,key',
            'subscription_status' => 'required|in:trial,active,expired,cancelled,free',
            'trial_ends_at' => 'nullable|date',
        ]);

        $plan = Plan::where('key', $data['plan'])->firstOrFail();
        $organization->applyPlan($plan);
        $organization->fill([
            'subscription_status' => $data['subscription_status'],
            'trial_ends_at' => $data['trial_ends_at'] ?? $organization->trial_ends_at,
        ])->save();

        return back()->with('status', __('Suscripción actualizada.'));
    }

    public function activateTrial(Organization $organization)
    {
        // Si sigue en prueba, se suman los días a lo que le queda
        $desde = $organization->trial_ends_at?->isFuture() ? $organization->trial_ends_at : now();
        $organization->update([
            'subscription_status' => 'trial',
            'trial_ends_at' => $desde->copy()->addDays(Organization::TRIAL_DAYS),
            'is_active' => true,
        ]);

        return back()->with('status', __('Prueba activa hasta el :fecha.', ['fecha' => $organization->trial_ends_at->format('d/m/Y')]));
    }

    /* ==================== IMPERSONACIÓN ==================== */

    public function impersonate(Request $request, User $user)
    {
        abort_if($user->isSuperadmin(), 403);
        if (! $user->activo) {
            return back()->withErrors(['usuario' => __('Activa primero a :nombre para entrar como su cuenta.', ['nombre' => $user->name])]);
        }
        AuditLog::create(['organization_id' => $user->organization_id, 'user_id' => Auth::id(), 'action' => 'superadmin_entro_como',
            'subject_type' => $user->getMorphClass(), 'subject_id' => $user->id, 'ip' => $request->ip()]);
        $request->session()->put('impersonator_id', Auth::id());
        Auth::login($user);

        return redirect($user->inicio())->with('status', __('Ahora ves el ERP como :nombre.', ['nombre' => $user->name]));
    }

    /** Fuera del grupo de superadmin: quien la llama es el usuario que se está viendo. */
    public function stopImpersonating(Request $request)
    {
        $id = $request->session()->pull('impersonator_id');
        $org = Auth::user()?->organization_id;
        $admin = $id ? User::find($id) : null;
        if (! $admin?->isSuperadmin()) {
            return redirect('/');
        }
        Auth::login($admin);

        return $org ? redirect()->route('superadmin.show', $org) : redirect()->route('superadmin.index');
    }

    /* ==================== PLANES ==================== */

    public function planes()
    {
        $plans = Plan::withTrashed()->orderBy('orden')->get();

        return view('superadmin.planes', [
            'plans' => $plans,
            'showPlans' => Setting::bool('show_plans', true),
            'showPrices' => Setting::bool('show_prices', true),
        ]);
    }

    public function storePlan(Request $request)
    {
        $data = $this->validatePlan($request);
        $data['modules'] = $this->parseList($request->input('modules'));
        $data['features'] = $this->parseList($request->input('features'));
        Plan::create($data);

        return back()->with('status', __('Plan creado.'));
    }

    public function updatePlan(Request $request, Plan $plan)
    {
        $data = $this->validatePlan($request, $plan);
        $data['modules'] = $this->parseList($request->input('modules'));
        $data['features'] = $this->parseList($request->input('features'));
        $plan->update($data);

        if ($request->boolean('apply_existing')) {
            Organization::where('plan', $plan->key)->each(function ($o) use ($plan) {
                $o->applyPlan($plan);
                $o->save();
            });
        }

        return back()->with('status', __('Plan actualizado.'));
    }

    public function destroyPlan(Plan $plan)
    {
        $plan->delete();

        return back()->with('status', __('Plan desactivado.'));
    }

    public function updateSettings(Request $request)
    {
        Setting::put('show_plans', $request->boolean('show_plans') ? '1' : '0');
        Setting::put('show_prices', $request->boolean('show_prices') ? '1' : '0');

        return back()->with('status', __('Visibilidad actualizada.'));
    }

    private function validatePlan(Request $request, ?Plan $plan = null): array
    {
        $unique = $plan ? ",{$plan->id}" : '';

        $datos = $request->validate([
            'key' => "required|string|max:40|unique:plans,key{$unique}",
            'name' => 'required|string|max:80',
            'tagline' => 'nullable|string|max:120',
            'price' => 'required|numeric|min:0',
            'precio_anual' => 'nullable|numeric|min:0',
            'precio_regular' => 'nullable|numeric|min:0',
            'precio_anual_regular' => 'nullable|numeric|min:0',
            'max_users' => 'required|integer|min:1',
            'max_branches' => 'required|integer|min:1',
            'max_products' => 'required|integer|min:1',
            'max_storage_gb' => 'required|integer|min:1',
            'orden' => 'required|integer|min:0',
            'destacado' => 'boolean',
            'activo' => 'boolean',
            'visible' => 'boolean',
            'solo_anual' => 'boolean',
        ]);

        // Una casilla desmarcada no se envía: sin esto no se podría apagar.
        foreach (['destacado', 'activo', 'visible', 'solo_anual'] as $casilla) {
            $datos[$casilla] = $request->boolean($casilla);
        }

        return $datos;
    }

    private function parseList(?string $raw): array
    {
        return collect(explode("\n", (string) $raw))
            ->map(fn ($l) => trim($l))->filter()->values()->all();
    }

    /* ==================== INVITACIONES ==================== */

    public function invitations()
    {
        $invitations = Invitation::latest()->paginate(20);
        $plans = Plan::where('activo', true)->orderBy('orden')->get();

        return view('superadmin.invitations', compact('invitations', 'plans'));
    }

    public function storeInvitation(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:255',
            'organization_name' => 'nullable|string|max:255',
            'plan' => 'required|string|exists:plans,key',
            'environment' => 'required|in:beta,produccion',
        ]);

        $invitation = Invitation::create([
            ...$data,
            'token' => Str::random(48),
            'invited_by' => Auth::id(),
            'sent_at' => now(),
            'expires_at' => now()->addDays(14),
        ]);

        rescue(fn () => Mail::to($invitation->email)->send(new InvitacionMail($invitation)), null, false);

        return back()->with('status', __('Invitación enviada a :email.', ['email' => $invitation->email]));
    }

    public function resendInvitation(Invitation $invitation)
    {
        $invitation->update(['sent_at' => now(), 'expires_at' => now()->addDays(14)]);
        rescue(fn () => Mail::to($invitation->email)->send(new InvitacionMail($invitation)), null, false);

        return back()->with('status', __('Invitación reenviada.'));
    }

    public function destroyInvitation(Invitation $invitation)
    {
        $invitation->delete();

        return back()->with('status', __('Invitación eliminada.'));
    }

    /* ==================== SOLICITUDES BETA ==================== */

    public function betaRequests()
    {
        $requests = BetaRequest::latest()->paginate(20);

        return view('superadmin.beta', compact('requests'));
    }

    public function inviteBeta(BetaRequest $betaRequest)
    {
        $invitation = Invitation::create([
            'email' => $betaRequest->email,
            'organization_name' => $betaRequest->empresa,
            'plan' => Organization::PLAN_PRUEBA,
            'environment' => 'beta',
            'token' => Str::random(48),
            'invited_by' => Auth::id(),
            'sent_at' => now(),
            'expires_at' => now()->addDays(14),
        ]);

        rescue(fn () => Mail::to($invitation->email)->send(new InvitacionMail($invitation)), null, false);
        $betaRequest->update(['status' => 'invitado', 'invited_at' => now()]);

        return back()->with('status', __('Invitación enviada a :email.', ['email' => $betaRequest->email]));
    }

    public function dismissBeta(BetaRequest $betaRequest)
    {
        $betaRequest->update(['status' => 'descartado']);

        return back()->with('status', __('Solicitud descartada.'));
    }
}
