@extends('layouts.app')

@push('styles')
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .viz { --serie-1: #2a78d6; --serie-2: #1baf7a; --rejilla: #e7e5e4; --tinta: #52514e; }
        html.dark .viz { --serie-1: #3987e5; --serie-2: #199e70; --rejilla: #3a3a38; --tinta: #c3c2b7; }
    </style>
@endpush

@php
    $u = auth()->user();
    $dinero = fn ($n) => '$'.number_format((float) $n, 2);
    $tarjeta = 'bg-white border border-gray-200 rounded-xl p-4';
    $panel = 'bg-white border border-gray-200 rounded-xl p-5';
    $zona = \App\Http\Controllers\DashboardController::ZONA;
    $vacio = ! $ventas && ! $stock && ! $crm && ! $facturacion && ! $clientes && ! $despacho;
@endphp

@section('content')
<div class="viz w-full px-4 sm:px-6 py-6">
    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('Hola, :nombre', ['nombre' => \Illuminate\Support\Str::before($u->name, ' ')]) }}</h1>
            <p class="text-sm text-gray-500 mt-0.5">{{ __('Así va :empresa hoy, :fecha.', ['empresa' => $u->organization->name, 'fecha' => now($zona)->translatedFormat('l j \d\e F')]) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($ventas && $u->puede('pos'))
                <a href="{{ route('pos.index') }}" class="px-4 py-2 rounded-xl text-sm font-semibold bg-indigo-600 text-white">{{ __('Nueva venta') }}</a>
            @endif
            @if($facturacion)
                <a href="{{ route('cfdi.create') }}" class="px-4 py-2 rounded-xl text-sm font-semibold bg-white text-gray-700 border border-gray-200 hover:border-gray-400">{{ __('Nueva factura') }}</a>
            @endif
            @if($crm)
                <a href="{{ route('crm.tablero') }}" class="px-4 py-2 rounded-xl text-sm font-semibold bg-white text-gray-700 border border-gray-200 hover:border-gray-400">{{ __('Ver embudo') }}</a>
            @endif
        </div>
    </div>

    {{-- Indicadores --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
        @if($ventas)
            <div class="{{ $tarjeta }}">
                <div class="text-xs text-gray-500">{{ __('Ventas de hoy') }}</div>
                <div class="text-2xl font-bold text-gray-900">{{ $dinero($ventas['hoy']) }}</div>
            </div>
            <div class="{{ $tarjeta }}">
                <div class="text-xs text-gray-500">{{ __('Ventas del mes') }}</div>
                <div class="text-2xl font-bold text-gray-900">{{ $dinero($ventas['mes']) }}</div>
                @if($ventas['cambio'] !== null)
                    <div class="text-xs mt-0.5 {{ $ventas['cambio'] >= 0 ? 'text-emerald-600' : 'text-red-600' }}">
                        {{ ($ventas['cambio'] >= 0 ? '▲ ' : '▼ ').abs($ventas['cambio']).'%' }} {{ __('contra el mes pasado') }}
                    </div>
                @endif
            </div>
            <div class="{{ $tarjeta }}">
                <div class="text-xs text-gray-500">{{ __('Ticket promedio') }}</div>
                <div class="text-2xl font-bold text-gray-900">{{ $dinero($ventas['ticket']) }}</div>
                <div class="text-xs text-gray-400 mt-0.5">{{ trans_choice(':n venta este mes|:n ventas este mes', $ventas['n_mes'], ['n' => $ventas['n_mes']]) }}</div>
            </div>
        @endif
        @if($crm)
            <a href="{{ route('crm.pendientes') }}" class="{{ $tarjeta }} hover:border-gray-400">
                <div class="text-xs text-gray-500">{{ __('Pendientes de hoy') }}</div>
                <div class="text-2xl font-bold text-gray-900">{{ $crm['hoy'] }}</div>
                @if($crm['vencidos'])<div class="text-xs text-red-600 mt-0.5">{{ trans_choice(':n atrasado|:n atrasados', $crm['vencidos'], ['n' => $crm['vencidos']]) }}</div>@endif
            </a>
            <div class="{{ $tarjeta }}">
                <div class="text-xs text-gray-500">{{ __('Prospectos abiertos') }}</div>
                <div class="text-2xl font-bold text-gray-900">{{ number_format($crm['abiertos']) }}</div>
                <div class="text-xs text-gray-400 mt-0.5">{{ __(':valor en el embudo', ['valor' => $dinero($crm['valor'])]) }}</div>
            </div>
            <div class="{{ $tarjeta }}">
                <div class="text-xs text-gray-500">{{ __('Ganados este mes') }}</div>
                <div class="text-2xl font-bold text-emerald-600">{{ $crm['ganados'] }}</div>
            </div>
        @endif
        @if($facturacion)
            <a href="{{ route('cfdi.index') }}" class="{{ $tarjeta }} hover:border-gray-400">
                <div class="text-xs text-gray-500">{{ __('Facturado este mes') }}</div>
                <div class="text-2xl font-bold text-gray-900">{{ $dinero($facturacion['total']) }}</div>
                <div class="text-xs text-gray-400 mt-0.5">{{ trans_choice(':n factura|:n facturas', $facturacion['n'], ['n' => $facturacion['n']]) }}</div>
            </a>
        @endif
        @if($stock)
            <a href="{{ route('productos.index') }}" class="{{ $tarjeta }} hover:border-gray-400">
                <div class="text-xs text-gray-500">{{ __('Existencias bajas') }}</div>
                <div class="text-2xl font-bold {{ $stock['total'] ? 'text-amber-600' : 'text-gray-900' }}">{{ $stock['total'] }}</div>
                <div class="text-xs text-gray-400 mt-0.5">{{ __('agotados o en su mínimo') }}</div>
            </a>
        @endif
        @if($clientes)
            <a href="{{ route('clientes.index') }}" class="{{ $tarjeta }} hover:border-gray-400">
                <div class="text-xs text-gray-500">{{ __('Clientes') }}</div>
                <div class="text-2xl font-bold text-gray-900">{{ number_format($clientes['total']) }}</div>
                <div class="text-xs text-gray-400 mt-0.5">{{ trans_choice(':n nuevo este mes|:n nuevos este mes', $clientes['nuevos'], ['n' => $clientes['nuevos']]) }}</div>
            </a>
        @endif
        @if($despacho)
            <a href="{{ route('despacho.index') }}" class="{{ $tarjeta }} hover:border-gray-400">
                <div class="text-xs text-gray-500">{{ __('Despacho contable') }}</div>
                <div class="text-2xl font-bold text-gray-900">{{ $despacho['clientes'] }}</div>
                <div class="text-xs {{ $despacho['pendientes'] ? 'text-amber-600' : 'text-gray-400' }} mt-0.5">{{ trans_choice(':n CFDI por clasificar|:n CFDI por clasificar', $despacho['pendientes'], ['n' => $despacho['pendientes']]) }}</div>
                @if($despacho['clientes'])
                    <div class="text-xs {{ $despacho['presentadas'] < $despacho['clientes'] ? 'text-amber-600' : 'text-emerald-600' }}">{{ __(':p de :n declaraciones de :mes', ['p' => $despacho['presentadas'], 'n' => $despacho['clientes'], 'mes' => $despacho['mes']]) }}</div>
                @endif
            </a>
        @endif
    </div>

    @if($vacio)
        <div class="{{ $panel }} text-center py-12">
            <p class="text-gray-700 font-semibold">{{ __('Bienvenido a Juancker ERP') }}</p>
            <p class="text-sm text-gray-500 mt-1">{{ __('Usa el menú de la izquierda para entrar a las secciones de tu perfil.') }}</p>
        </div>
    @endif

    <div class="grid lg:grid-cols-3 gap-4">
        @if($ventas)
            <div class="{{ $panel }} lg:col-span-2">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="font-semibold text-gray-900">{{ __('Ventas de los últimos :n días', ['n' => \App\Http\Controllers\DashboardController::DIAS]) }}</h2>
                    <a href="{{ route('sales.index') }}" class="text-sm text-indigo-600 hover:underline">{{ __('Ver ventas') }}</a>
                </div>
                @if($ventas['dias']->sum('total') > 0)
                    <div class="h-64"><canvas id="grafica-ventas" aria-label="{{ __('Ventas por día') }}" role="img"></canvas></div>
                @else
                    <div class="h-64 flex items-center justify-center text-sm text-gray-400">{{ __('Sin ventas en estos días.') }}</div>
                @endif
            </div>
            <div class="{{ $panel }}">
                <h2 class="font-semibold text-gray-900 mb-3">{{ __('Lo más vendido del mes') }}</h2>
                @php $maxProducto = max(1, (float) $ventas['productos']->max('importe')); @endphp
                @forelse($ventas['productos'] as $p)
                    <div class="mb-3">
                        <div class="flex justify-between gap-3 text-sm">
                            <span class="truncate text-gray-700">{{ $p->nombre }}</span>
                            <span class="font-semibold text-gray-900 shrink-0">{{ $dinero($p->importe) }}</span>
                        </div>
                        <div class="h-1.5 rounded-full bg-gray-100 mt-1"><div class="h-1.5 rounded-full bg-indigo-500" style="width: {{ round($p->importe / $maxProducto * 100) }}%"></div></div>
                        <div class="text-xs text-gray-400 mt-0.5">{{ __(':n vendidos', ['n' => rtrim(rtrim(number_format((float) $p->cantidad, 2), '0'), '.')]) }}</div>
                    </div>
                @empty
                    <p class="text-sm text-gray-400">{{ __('Todavía no hay ventas este mes.') }}</p>
                @endforelse
            </div>
        @endif

        @if($crm)
            <div class="{{ $panel }} lg:col-span-2">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="font-semibold text-gray-900">{{ __('Embudo por etapa') }}</h2>
                    <a href="{{ route('crm.tablero') }}" class="text-sm text-indigo-600 hover:underline">{{ __('Ver embudo') }}</a>
                </div>
                <div style="height: {{ max(140, $crm['etapas']->count() * 38) }}px"><canvas id="grafica-embudo" aria-label="{{ __('Prospectos por etapa') }}" role="img"></canvas></div>
            </div>
            <div class="{{ $panel }}">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="font-semibold text-gray-900">{{ __('Próximos pendientes') }}</h2>
                    <a href="{{ route('crm.pendientes') }}" class="text-sm text-indigo-600 hover:underline">{{ __('Ver todos') }}</a>
                </div>
                @forelse($crm['proximas'] as $a)
                    @php $cuando = $a->programada_at->copy()->tz($zona); @endphp
                    <a href="{{ route('crm.leads.show', $a->lead_id) }}" class="block py-2 border-b border-gray-100 last:border-0 hover:bg-gray-50 -mx-2 px-2 rounded">
                        <div class="text-sm text-gray-800 truncate">{{ $a->descripcion ?: ucfirst($a->tipo) }}</div>
                        <div class="text-xs {{ $cuando->lt(now($zona)->startOfDay()) ? 'text-red-600' : 'text-gray-400' }}">
                            {{ $a->lead?->empresa ?: $a->lead?->nombre }} · {{ $cuando->isSameDay(now($zona)) ? __('hoy') : $cuando->translatedFormat('j M') }}
                        </div>
                    </a>
                @empty
                    <p class="text-sm text-gray-400">{{ __('Sin pendientes. ¡Todo al día!') }}</p>
                @endforelse
            </div>
        @endif

        @if($stock && $stock['total'])
            <div class="{{ $panel }}">
                <h2 class="font-semibold text-gray-900 mb-3">{{ __('Por surtir') }}</h2>
                @foreach($stock['lista'] as $s)
                    <a href="{{ route('productos.edit', $s->product_id) }}" class="flex items-center justify-between gap-3 py-1.5 text-sm border-b border-gray-100 last:border-0">
                        <span class="truncate text-gray-700">{{ $s->nombre }} @if($s->sku)<span class="text-xs text-gray-400">{{ $s->sku }}</span>@endif</span>
                        <span class="shrink-0 text-xs font-semibold {{ $s->stock_actual <= 0 ? 'text-red-600' : 'text-amber-600' }}">
                            {{ $s->stock_actual <= 0 ? __('Agotado') : __(':n de :min', ['n' => $s->stock_actual, 'min' => $s->stock_minimo]) }}
                        </span>
                    </a>
                @endforeach
            </div>
        @endif

        @if($ventas && $ventas['recientes']->isNotEmpty())
            <div class="{{ $panel }}">
                <h2 class="font-semibold text-gray-900 mb-3">{{ __('Últimas ventas') }}</h2>
                @foreach($ventas['recientes'] as $v)
                    <a href="{{ route('sales.show', $v) }}" class="flex items-center justify-between gap-3 py-1.5 text-sm border-b border-gray-100 last:border-0">
                        <span class="truncate text-gray-700">{{ $v->folio }} · {{ $v->client?->razon_social ?? __('Público en general') }}</span>
                        <span class="shrink-0 text-gray-900 font-semibold">{{ $dinero($v->total) }}</span>
                    </a>
                @endforeach
            </div>
        @endif

        @if($facturacion && $facturacion['recientes']->isNotEmpty())
            <div class="{{ $panel }}">
                <h2 class="font-semibold text-gray-900 mb-3">{{ __('Últimas facturas') }}</h2>
                @foreach($facturacion['recientes'] as $f)
                    <a href="{{ route('cfdi.show', $f->id) }}" class="flex items-center justify-between gap-3 py-1.5 text-sm border-b border-gray-100 last:border-0">
                        <span class="truncate text-gray-700">{{ trim($f->serie.' '.$f->folio) }} · {{ $f->nombre_receptor }}</span>
                        <span class="shrink-0 {{ $f->estatus_cfdi === 'cancelada' ? 'text-red-600 line-through' : 'text-gray-900' }} font-semibold">{{ $dinero($f->total) }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection

@if($ventas || $crm)
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    (() => {
        const css = getComputedStyle(document.querySelector('.viz'));
        const color = v => css.getPropertyValue(v).trim();
        const pesos = n => '$' + Number(n).toLocaleString('es-MX', { maximumFractionDigits: 0 });
        const corto = n => n >= 1000 ? '$' + Number(n / 1000).toLocaleString('es-MX', { maximumFractionDigits: 1 }) + 'k' : pesos(n);
        const ejes = (formato) => ({
            x: { grid: { display: false }, ticks: { color: color('--tinta'), maxRotation: 0, autoSkipPadding: 12 } },
            y: { grid: { color: color('--rejilla') }, border: { display: false }, ticks: { color: color('--tinta'), callback: formato } },
        });
        @if($ventas)
        const dias = @json($ventas['dias']);
        if (document.getElementById('grafica-ventas')) new Chart(document.getElementById('grafica-ventas'), {
            type: 'bar',
            data: { labels: dias.map(d => d.dia), datasets: [{ label: @js(__('Ventas')), data: dias.map(d => d.total), backgroundColor: color('--serie-1'), borderRadius: 4, maxBarThickness: 18 }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => ' ' + pesos(c.parsed.y) } } }, scales: ejes(v => corto(v)) },
        });
        @endif
        @if($crm)
        const etapas = @json($crm['etapas']);
        new Chart(document.getElementById('grafica-embudo'), {
            type: 'bar',
            data: { labels: etapas.map(e => e.nombre), datasets: [{ label: @js(__('Prospectos')), data: etapas.map(e => e.n),
                backgroundColor: etapas.map(e => e.color || color('--serie-2')), borderRadius: 4, maxBarThickness: 22 }] },
            options: {
                indexAxis: 'y', maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => ` ${c.parsed.x} · ${pesos(etapas[c.dataIndex].valor)}` } } },
                scales: { x: { grid: { color: color('--rejilla') }, border: { display: false }, ticks: { color: color('--tinta'), precision: 0 } },
                          y: { grid: { display: false }, ticks: { color: color('--tinta') } } },
            },
        });
        @endif
    })();
</script>
@endpush
@endif
