@extends('layouts.superadmin')
@section('title', 'Inicio')

@php
    $dinero = fn ($n) => '$'.number_format((float) $n, 0);
    $tarjeta = 'bg-white rounded-2xl p-5 shadow-sm border border-slate-200';
    $estados = ['active' => 'Pagando', 'trial' => 'En prueba', 'free' => 'Gratis', 'expired' => 'Vencida', 'cancelled' => 'Cancelada'];
    $cambio = $kpis['nuevas_antes'] > 0 ? round(($kpis['nuevas_mes'] - $kpis['nuevas_antes']) / $kpis['nuevas_antes'] * 100) : null;
@endphp

@section('content')
<div class="viz">
    <style>
        .viz { --s1: #2563eb; --s2: #10b981; --s3: #f59e0b; --s4: #ef4444; --s5: #8b5cf6; --s6: #64748b; --rejilla: #e2e8f0; --tinta: #64748b; }
        html.dark .viz { --s1: #3b82f6; --s2: #10b981; --rejilla: #263042; --tinta: #8d97a8; }
    </style>

    {{-- Indicadores --}}
    <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-6">
        <div class="{{ $tarjeta }}">
            <div class="text-sm text-slate-500">Ingreso mensual</div>
            <div class="text-2xl font-bold text-navy mt-1">{{ $dinero($kpis['ingreso_mensual']) }}</div>
            <div class="text-xs text-slate-400 mt-0.5">{{ $dinero($kpis['ingreso_mensual'] * 12) }} al año (estimado)</div>
        </div>
        <a href="{{ route('superadmin.index', ['status' => 'active']) }}" class="{{ $tarjeta }} hover:border-slate-300">
            <div class="text-sm text-slate-500">Pagando</div>
            <div class="text-2xl font-bold text-emerald-600 mt-1">{{ $kpis['pagando'] }}</div>
            <div class="text-xs text-slate-400 mt-0.5">de {{ $kpis['orgs'] }} empresas</div>
        </a>
        <a href="{{ route('superadmin.index', ['status' => 'trial']) }}" class="{{ $tarjeta }} hover:border-slate-300">
            <div class="text-sm text-slate-500">En prueba</div>
            <div class="text-2xl font-bold text-navy mt-1">{{ $kpis['orgs_trial'] }}</div>
            <div class="text-xs {{ $porVencer->isNotEmpty() ? 'text-amber-600' : 'text-slate-400' }} mt-0.5">{{ $porVencer->count() }} vencen esta semana</div>
        </a>
        <div class="{{ $tarjeta }}">
            <div class="text-sm text-slate-500">Altas del mes</div>
            <div class="text-2xl font-bold text-navy mt-1">{{ $kpis['nuevas_mes'] }}</div>
            <div class="text-xs mt-0.5 {{ $cambio === null ? 'text-slate-400' : ($cambio >= 0 ? 'text-emerald-600' : 'text-red-600') }}">
                {{ $cambio === null ? $kpis['nuevas_antes'].' el mes pasado a esta fecha' : ($cambio >= 0 ? '▲ ' : '▼ ').abs($cambio).'% contra el mes pasado' }}
            </div>
        </div>
        <a href="{{ route('superadmin.usuarios', ['estado' => 'activos']) }}" class="{{ $tarjeta }} hover:border-slate-300">
            <div class="text-sm text-slate-500">Usuarios activos</div>
            <div class="text-2xl font-bold text-navy mt-1">{{ $kpis['activos_7'] }}</div>
            <div class="text-xs text-slate-400 mt-0.5">entraron en 7 días, de {{ $kpis['usuarios'] }}</div>
        </a>
        <a href="{{ route('superadmin.index', ['status' => 'expired']) }}" class="{{ $tarjeta }} hover:border-slate-300">
            <div class="text-sm text-slate-500">Bajas</div>
            <div class="text-2xl font-bold {{ $kpis['orgs_baja'] ? 'text-red-600' : 'text-navy' }} mt-1">{{ $kpis['orgs_baja'] }}</div>
            <div class="text-xs text-slate-400 mt-0.5">vencidas o canceladas</div>
        </a>
    </div>

    {{-- Gráficas --}}
    <div class="grid lg:grid-cols-2 gap-6 mb-6">
        <div class="{{ $tarjeta }}">
            <h2 class="font-semibold text-navy">Crecimiento</h2>
            <p class="text-xs text-slate-500 mb-3">Altas por mes y total de empresas, últimos 12 meses</p>
            <div class="h-64"><canvas id="g-altas" role="img" aria-label="Altas por mes"></canvas></div>
        </div>
        <div class="{{ $tarjeta }}">
            <h2 class="font-semibold text-navy">Uso diario</h2>
            <p class="text-xs text-slate-500 mb-3">Inicios de sesión y personas distintas, últimos 30 días</p>
            <div class="h-64"><canvas id="g-accesos" role="img" aria-label="Accesos por día"></canvas></div>
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-6 mb-6">
        <div class="{{ $tarjeta }}">
            <h2 class="font-semibold text-navy mb-3">Por plan</h2>
            <div class="h-52"><canvas id="g-planes" role="img" aria-label="Empresas por plan"></canvas></div>
        </div>
        <div class="{{ $tarjeta }}">
            <h2 class="font-semibold text-navy mb-3">Por estado</h2>
            <div class="h-52"><canvas id="g-estados" role="img" aria-label="Empresas por estado"></canvas></div>
        </div>
        <div class="{{ $tarjeta }}">
            <h2 class="font-semibold text-navy mb-3">Pruebas que vencen esta semana</h2>
            @forelse($porVencer as $o)
                <a href="{{ route('superadmin.show', $o) }}" class="flex items-center justify-between gap-3 py-2 border-b border-slate-100 last:border-0 text-sm">
                    <span class="truncate">{{ $o->name }}<span class="block text-xs text-slate-400 truncate">{{ $o->owner?->email }}</span></span>
                    <span class="shrink-0 text-xs font-semibold text-amber-600">{{ $o->trial_ends_at->isToday() ? 'hoy' : 'en '.$o->trialDaysRemaining().' d' }}</span>
                </a>
            @empty
                <p class="text-sm text-slate-400">Ninguna prueba vence en los próximos 7 días.</p>
            @endforelse
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-6">
        <div class="{{ $tarjeta }}">
            <h2 class="font-semibold text-navy mb-3">Altas recientes</h2>
            @forelse($recientes as $o)
                <a href="{{ route('superadmin.show', $o) }}" class="flex items-center justify-between gap-3 py-2 border-b border-slate-100 last:border-0 text-sm">
                    <span class="truncate">{{ $o->name }}<span class="block text-xs text-slate-400 truncate">{{ $o->owner?->email ?? 'sin titular' }}</span></span>
                    <span class="shrink-0 text-right text-xs text-slate-500">{{ $estados[$o->subscription_status] ?? $o->subscription_status }}<span class="block text-slate-400">{{ $o->created_at?->diffForHumans() }}</span></span>
                </a>
            @empty
                <p class="text-sm text-slate-400">Sin empresas todavía.</p>
            @endforelse
        </div>
        <div class="{{ $tarjeta }}">
            <h2 class="font-semibold text-navy mb-3">Más activas (30 días)</h2>
            @php $maxEventos = max(1, (int) $masActivas->max('eventos')); @endphp
            @forelse($masActivas as $o)
                <a href="{{ route('superadmin.show', $o->id) }}" class="block py-1.5 text-sm">
                    <div class="flex justify-between gap-3"><span class="truncate">{{ $o->name }}</span><span class="text-xs text-slate-500 shrink-0">{{ number_format($o->eventos) }} acciones</span></div>
                    <div class="h-1.5 rounded-full bg-slate-100 mt-1"><div class="h-1.5 rounded-full bg-brand" style="width: {{ round($o->eventos / $maxEventos * 100) }}%"></div></div>
                </a>
            @empty
                <p class="text-sm text-slate-400">Sin actividad en los últimos 30 días.</p>
            @endforelse
        </div>
        <div class="{{ $tarjeta }}">
            <h2 class="font-semibold text-navy mb-3">Últimos accesos</h2>
            @forelse($ultimosAccesos as $u)
                <div class="flex items-center justify-between gap-3 py-2 border-b border-slate-100 last:border-0 text-sm">
                    <span class="truncate">{{ $u->name }}<span class="block text-xs text-slate-400 truncate">{{ $u->organization?->name }}</span></span>
                    <span class="shrink-0 text-xs text-slate-500">{{ $u->last_login_at->diffForHumans() }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-400">Nadie ha entrado todavía.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    (() => {
        const css = getComputedStyle(document.querySelector('.viz'));
        const c = v => css.getPropertyValue(v).trim();
        const paleta = ['--s1', '--s2', '--s3', '--s5', '--s4', '--s6'].map(c);
        Chart.defaults.color = c('--tinta');
        Chart.defaults.font.family = 'ui-sans-serif, system-ui, sans-serif';
        const rejilla = { grid: { color: c('--rejilla') }, border: { display: false }, ticks: { precision: 0 } };
        const sinRejilla = { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 10 } };

        const altas = @json($altas);
        new Chart(document.getElementById('g-altas'), {
            data: {
                labels: altas.map(a => a.mes),
                datasets: [
                    { type: 'bar', label: 'Altas', data: altas.map(a => a.altas), backgroundColor: c('--s1'), borderRadius: 4, maxBarThickness: 26, yAxisID: 'y' },
                    { type: 'line', label: 'Total de empresas', data: altas.map(a => a.total), borderColor: c('--s2'), backgroundColor: c('--s2'), borderWidth: 2, pointRadius: 3, tension: 0.3, cubicInterpolationMode: 'monotone', yAxisID: 'y2' },
                ],
            },
            options: {
                maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10 } } },
                scales: { x: sinRejilla, y: { ...rejilla, position: 'left' }, y2: { ...rejilla, position: 'right', grid: { display: false } } },
            },
        });

        const accesos = @json($accesos);
        new Chart(document.getElementById('g-accesos'), {
            type: 'line',
            data: {
                labels: accesos.map(a => a.dia),
                datasets: [
                    { label: 'Inicios de sesión', data: accesos.map(a => a.accesos), borderColor: c('--s1'), backgroundColor: c('--s1') + '22', fill: true, borderWidth: 2, pointRadius: 0, cubicInterpolationMode: 'monotone' },
                    { label: 'Personas', data: accesos.map(a => a.personas), borderColor: c('--s3'), backgroundColor: c('--s3'), borderWidth: 2, pointRadius: 0, cubicInterpolationMode: 'monotone' },
                ],
            },
            options: {
                maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10 } } },
                scales: { x: sinRejilla, y: { ...rejilla, beginAtZero: true } },
            },
        });

        const dona = (id, datos, colores) => new Chart(document.getElementById(id), {
            type: 'doughnut',
            data: { labels: Object.keys(datos), datasets: [{ data: Object.values(datos), backgroundColor: colores, borderWidth: 0 }] },
            options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'right', labels: { boxWidth: 10, boxHeight: 10 } } } },
        });
        dona('g-planes', @json($porPlan), paleta);
        const estados = @json($porEstado);
        const nombres = @json($estados);
        const colorEstado = { active: c('--s2'), trial: c('--s1'), free: c('--s6'), expired: c('--s3'), cancelled: c('--s4') };
        dona('g-estados', Object.fromEntries(Object.entries(estados).map(([k, v]) => [nombres[k] ?? k, v])), Object.keys(estados).map(k => colorEstado[k] ?? c('--s5')));
    })();
</script>
@endpush
