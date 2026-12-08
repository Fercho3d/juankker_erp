@extends('layouts.superadmin')
@section('title', $organization->name)

@section('content')
    <a href="{{ route('superadmin.index') }}" class="text-sm text-brand hover:underline mb-4 inline-block">← Empresas</a>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        @php $cards = [
            ['Usuarios', $stats['usuarios'].'/'.$organization->max_users],
            ['Productos', $stats['productos'].'/'.$organization->max_products],
            ['Ventas', $stats['ventas']],
            ['Ingresos', '$'.number_format((float) $stats['ingresos'], 2)],
        ]; @endphp
        @foreach($cards as [$l,$v])
            <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200">
                <div class="text-sm text-slate-500">{{ $l }}</div>
                <div class="text-2xl font-bold mt-1 text-navy">{{ $v }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid lg:grid-cols-3 gap-6">
        {{-- Datos y acceso --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
            <h2 class="font-semibold text-navy mb-4">Cuenta</h2>
            <form method="POST" action="{{ route('superadmin.org.update', $organization) }}" class="space-y-3">
                @csrf @method('PUT')
                <label class="block text-sm">Nombre de la empresa
                    <input name="name" value="{{ $organization->name }}" required class="mt-1 w-full px-3 py-2 rounded-lg border border-slate-300">
                </label>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" @checked($organization->is_active) class="mt-1">
                    <span>Acceso activo<span class="block text-xs text-slate-500">Si lo apagas, nadie de la empresa puede usar el ERP.</span></span>
                </label>
                <button class="px-4 py-2 rounded-lg bg-navy text-white text-sm font-semibold">Guardar</button>
            </form>
            <dl class="mt-5 pt-4 border-t border-slate-100 text-sm space-y-1.5">
                <div class="flex justify-between gap-3"><dt class="text-slate-500">Alta</dt><dd>{{ $organization->created_at?->format('d/m/Y') }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">Ambiente</dt><dd>{{ $organization->environment ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">Cliente en Stripe</dt><dd>{{ $organization->stripe_id ? 'Sí' : 'No' }}</dd></div>
            </dl>
            <a href="{{ route('superadmin.timbrado', $organization) }}" class="mt-4 inline-flex text-sm font-semibold text-brand hover:underline">Timbrado CFDI →</a>
        </div>

        {{-- Suscripción --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
            <h2 class="font-semibold text-navy mb-4">Suscripción</h2>
            <form method="POST" action="{{ route('superadmin.subscription.update', $organization) }}" class="space-y-3">
                @csrf @method('PUT')
                <label class="block text-sm">Plan
                    <select name="plan" class="mt-1 w-full px-3 py-2 rounded-lg border border-slate-300">
                        @foreach(\App\Models\Plan::orderBy('orden')->get() as $p)
                            <option value="{{ $p->key }}" @selected($organization->plan===$p->key)>{{ $p->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">Estado
                    <select name="subscription_status" class="mt-1 w-full px-3 py-2 rounded-lg border border-slate-300">
                        @foreach(['trial','active','free','expired','cancelled'] as $s)
                            <option value="{{ $s }}" @selected($organization->subscription_status===$s)>{{ ucfirst($s) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">Fin de prueba
                    <input type="date" name="trial_ends_at" value="{{ optional($organization->trial_ends_at)->format('Y-m-d') }}"
                           class="mt-1 w-full px-3 py-2 rounded-lg border border-slate-300">
                </label>
                <button class="px-4 py-2 rounded-lg bg-navy text-white text-sm font-semibold">Guardar</button>
            </form>
            <form method="POST" action="{{ route('superadmin.subscription.trial', $organization) }}" class="mt-3">
                @csrf
                <button class="text-brand text-sm font-semibold hover:underline">
                    {{ $organization->inTrial() ? 'Dar '.\App\Models\Organization::TRIAL_DAYS.' días más de prueba' : 'Activar prueba de '.\App\Models\Organization::TRIAL_DAYS.' días' }}
                </button>
            </form>
            @if($organization->subscription_ends_at)
                <p class="mt-3 text-xs text-slate-500">Periodo pagado hasta el {{ $organization->subscription_ends_at->format('d/m/Y') }}.</p>
            @endif
        </div>

        {{-- Titular --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
            <h2 class="font-semibold text-navy mb-4">Titular de la cuenta</h2>
            <p class="text-sm">{{ $organization->owner?->name ?? 'Sin titular' }}</p>
            <p class="text-xs text-slate-500 mb-4">{{ $organization->owner?->email }}</p>
            @php $candidatos = $usuarios->where('activo', true)->where('is_superadmin', false)->where('id', '!=', $organization->owner_id); @endphp
            @if($candidatos->isNotEmpty())
                <form method="POST" action="{{ route('superadmin.org.titular', $organization) }}" class="space-y-3"
                      onsubmit="return confirm('¿Cambiar el titular de la cuenta?')">
                    @csrf @method('PATCH')
                    <select name="owner_id" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        @foreach($candidatos as $c)
                            <option value="{{ $c->id }}">{{ $c->name }} · {{ $c->email }}</option>
                        @endforeach
                    </select>
                    <button class="px-4 py-2 rounded-lg bg-white border border-slate-300 text-sm font-semibold text-navy">Cambiar titular</button>
                </form>
            @else
                <p class="text-xs text-slate-400">No hay otro usuario activo a quien pasarla.</p>
            @endif
        </div>
    </div>

    {{-- Usuarios --}}
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 mt-6 overflow-x-auto">
        <h2 class="font-semibold text-navy px-6 pt-5 pb-3">Usuarios</h2>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-slate-500 text-left">
                <tr><th class="px-5 py-2">Usuario</th><th class="px-5 py-2">Perfil</th><th class="px-5 py-2">Último acceso</th><th class="px-5 py-2"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($usuarios as $u)
                    <tr class="{{ $u->activo ? '' : 'bg-slate-50 text-slate-400' }}">
                        <td class="px-5 py-3">
                            {{ $u->name }}
                            @if($u->id === $organization->owner_id)<span class="ml-1 px-1.5 py-0.5 rounded bg-blue-50 text-navy text-[10px] font-bold">TITULAR</span>@endif
                            @unless($u->activo)<span class="ml-1 px-1.5 py-0.5 rounded bg-red-50 text-red-700 text-[10px] font-bold">INACTIVO</span>@endunless
                            <div class="text-xs text-slate-400">{{ $u->email }}@if($u->tieneDosPasos()) · dos pasos @endif</div>
                        </td>
                        <td class="px-5 py-3">{{ $u->isSuperadmin() ? 'Superadmin' : ($u->role?->nombre ?? 'Administrador') }}</td>
                        <td class="px-5 py-3 text-slate-500">{{ $u->last_login_at?->diffForHumans() ?? 'Nunca' }} · {{ $u->login_count ?? 0 }} accesos</td>
                        <td class="px-5 py-3 text-right">@include('superadmin._acciones-usuario')</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Actividad reciente --}}
    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 mt-6">
        <h2 class="font-semibold text-navy mb-4">Actividad reciente</h2>
        @forelse($actividad as $log)
            <div class="flex items-center justify-between text-sm py-1.5 border-b border-slate-100">
                <span>{{ $log->user->name ?? 'Sistema' }} · <span class="text-slate-500">{{ str_replace('_', ' ', $log->action) }}</span></span>
                <span class="text-xs text-slate-400">{{ $log->created_at->diffForHumans() }}</span>
            </div>
        @empty
            <p class="text-sm text-slate-400">Sin actividad registrada.</p>
        @endforelse
    </div>
@endsection
