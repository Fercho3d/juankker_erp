@extends('layouts.app')

@push('styles')
    <script src="https://cdn.tailwindcss.com"></script>
@endpush

@php
    $meses = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    $nombre = fn ($p) => $p['mes'] ? $meses[$p['mes']].' '.$p['año'] : 'Anual '.$p['año'];
    $dinero = fn ($n) => ($n < 0 ? '-$' : '$').number_format(abs($n));
    $badges = [
        'presentada' => ['Presentada', 'bg-sky-50 text-sky-700 border-sky-200'],
        'omitida' => ['Omitida SAT', 'bg-red-50 text-red-700 border-red-200'],
        'por_presentar' => ['Por presentar', 'bg-amber-50 text-amber-700 border-amber-200'],
    ];
@endphp

@section('content')
<div class="w-full px-4 sm:px-6 py-6">
    @include('partials.tabs-facturacion')
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Declaraciones</h1>
            <p class="text-sm text-gray-500 mt-0.5">Todos tus meses y anuales. Preséntalos en orden, del más antiguo al más reciente.</p>
        </div>
        <a href="{{ route('sat.index') }}" class="px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-medium text-gray-600 hover:border-gray-400">Descarga SAT</a>
    </div>

    @if(session('success'))
        <div class="px-4 py-3 mb-5 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="px-4 py-3 mb-5 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl">{{ $errors->first() }}</div>
    @endif

    {{-- Resumen --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="text-xs text-gray-500">Omitidas ante el SAT</div>
            <div class="text-2xl font-bold text-red-600">{{ $conteo['omitida'] ?? 0 }}</div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="text-xs text-gray-500">Por presentar</div>
            <div class="text-2xl font-bold text-amber-600">{{ $conteo['por_presentar'] ?? 0 }}</div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="text-xs text-gray-500">Presentadas</div>
            <div class="text-2xl font-bold text-sky-600">{{ $conteo['presentada'] ?? 0 }}</div>
            @if($conteo['presentada'] ?? 0)
                <div class="text-xs {{ $sinPagar ? 'text-red-600' : 'text-emerald-600' }}">{{ $sinPagar ? $sinPagar.' sin pagar' : 'todas pagadas' }}</div>
            @endif
        </div>
        <div class="bg-indigo-600 text-white rounded-xl p-4">
            <div class="text-xs text-indigo-100">Sigue</div>
            @if($siguiente)
                <div class="text-lg font-bold">{{ $nombre($siguiente) }}</div>
                <a href="#p-{{ $siguiente['año'] }}-{{ $siguiente['mes'] ?? 0 }}" class="text-xs underline text-indigo-100">Ir a la fila</a>
            @else
                <div class="text-lg font-bold">¡Al corriente!</div>
            @endif
        </div>
    </div>

    {{-- Filtros --}}
    @php
        $boton = fn ($activo) => 'px-4 py-2 rounded-xl text-sm font-semibold border transition-colors '
            .($activo ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-600 border-gray-200 hover:border-gray-400');
    @endphp
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('declaraciones.index', array_filter(['estado' => request('estado')])) }}" class="{{ $boton(! request('año')) }}">Todos</a>
            @foreach($años->sort() as $a)
                <a href="{{ route('declaraciones.index', array_filter(['año' => $a, 'estado' => request('estado')])) }}" class="{{ $boton(request('año') == $a) }}">{{ $a }}</a>
            @endforeach
        </div>
        <div class="flex gap-2">
            <a href="{{ route('declaraciones.index', array_filter(['año' => request('año')])) }}" class="{{ $boton(request('estado') !== 'pendientes') }}">Todas</a>
            <a href="{{ route('declaraciones.index', array_filter(['año' => request('año'), 'estado' => 'pendientes'])) }}" class="{{ $boton(request('estado') === 'pendientes') }}">Sólo pendientes</a>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500 uppercase tracking-wide">
                <tr>
                    <th class="text-left px-4 py-3">Periodo</th>
                    <th class="hidden 2xl:table-cell text-right px-2 py-3">Ingresos</th>
                    <th class="hidden 2xl:table-cell text-right px-2 py-3">Gastos</th>
                    <th class="text-right px-2 py-3">ISR a pagar</th>
                    <th class="text-right px-2 py-3" title="Ya descuenta el saldo a favor de meses anteriores">IVA a pagar</th>
                    <th class="text-right px-2 py-3" title="Estimada con el INPC más reciente; el SAT la calcula al día en que presentas">Actualización</th>
                    <th class="text-right px-2 py-3">Total a pagar</th>
                    <th class="text-right px-2 py-3">Pagado</th>
                    <th class="text-right px-2 py-3">Por pagar</th>
                    <th class="text-left px-2 py-3">Estado</th>
                    <th class="px-2 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($periodos as $p)
                    @php
                        $d = $p['declaracion'];
                        [$etiqueta, $clase] = $badges[$p['estado']];
                        $esSiguiente = $siguiente && $siguiente['año'] === $p['año'] && $siguiente['mes'] === $p['mes'];
                        $datos = [
                            'año' => $p['año'], 'mes' => $p['mes'], 'titulo' => $nombre($p),
                            'fecha_presentacion' => $d?->fecha_presentacion?->format('Y-m-d'), 'fecha_pago' => $d?->fecha_pago?->format('Y-m-d'),
                            'isr_pagado' => $d?->isPresentada() ? $d->isr_pagado : $p['isr_cargo'],
                            'iva_pagado' => $d?->isPresentada() ? $d->iva_pagado : $p['iva_cargo'], 'notas' => $d?->notas,
                            'monto_linea_captura' => round($p['total']),
                            'presentada' => $d?->fecha_presentacion?->format('d/m/Y'), 'pagada' => $d?->fecha_pago?->format('d/m/Y'),
                            'vence_pago' => $d?->vence_pago?->format('Y-m-d'), 'vence' => $d?->vence_pago?->format('d/m/Y'),
                            'url_acuse' => $d?->acuse_path ? route('declaraciones.archivo', [$d, 'acuse']) : null,
                            'url_pago' => $d?->pago_path ? route('declaraciones.archivo', [$d, 'pago']) : null,
                        ];
                    @endphp
                    <tr id="p-{{ $p['año'] }}-{{ $p['mes'] ?? 0 }}"
                        class="border-t border-gray-100 {{ $p['mes'] ? '' : 'bg-indigo-50/60 font-semibold' }} {{ $esSiguiente ? 'ring-2 ring-inset ring-indigo-400' : '' }}">
                        <td class="px-3 py-2 whitespace-nowrap text-gray-900">{{ $nombre($p) }}</td>
                        <td class="hidden 2xl:table-cell px-2 py-2 text-right tabular-nums text-emerald-700">{{ $dinero($p['ingresos_periodo']) }}</td>
                        <td class="hidden 2xl:table-cell px-2 py-2 text-right tabular-nums text-amber-700">{{ $dinero($p['gastos_periodo']) }}</td>
                        <td class="px-2 py-2 text-right tabular-nums">{{ $dinero($p['isr_cargo']) }}</td>
                        <td class="px-2 py-2 text-right tabular-nums" title="{{ $p['iva_neto'] < 0 ? 'Saldo a favor del mes: '.$dinero(-$p['iva_neto']) : '' }}">
                            {{ $dinero($p['iva_cargo']) }}@if($p['mes'] && $p['iva_neto'] < 0)<span class="text-emerald-700 text-xs"> (a favor)</span>@endif
                        </td>
                        <td class="px-2 py-2 text-right tabular-nums text-gray-500">{{ $p['actualizacion'] ? $dinero($p['actualizacion']) : '—' }}</td>
                        <td class="px-2 py-2 text-right tabular-nums font-semibold text-gray-900" title="{{ $d?->monto_linea_captura !== null ? 'Monto de tu línea de captura' : 'Estimado' }}">{{ $dinero($p['total']) }}</td>
                        <td class="px-2 py-2 text-right tabular-nums text-emerald-700">{{ $p['pagado'] ? $dinero($p['pagado']) : '—' }}</td>
                        <td class="px-2 py-2 text-right tabular-nums font-semibold {{ $p['por_pagar'] > 0 ? 'text-red-700' : 'text-gray-400' }}">{{ $p['por_pagar'] > 0 ? $dinero($p['por_pagar']) : '—' }}</td>
                        <td class="px-2 py-2"><div class="flex flex-wrap gap-1">
                            <span class="inline-block px-2 py-0.5 text-xs font-semibold border rounded-full {{ $clase }}" title="{{ $d?->notas }}">
                                {{ $etiqueta }}{{ $d?->fecha_presentacion ? ' '.$d->fecha_presentacion->format('d/m/Y') : '' }}
                            </span>
                            @if($d?->isPagada())
                                <span class="inline-block px-2 py-0.5 text-xs font-semibold border rounded-full bg-emerald-50 text-emerald-700 border-emerald-200">Pagada {{ $d->fecha_pago->format('d/m/Y') }}</span>
                            @elseif($p['estado'] === 'presentada')
                                <span class="inline-block px-2 py-0.5 text-xs font-semibold border rounded-full bg-red-50 text-red-700 border-red-200">Sin pagar</span>
                                @if($d->vence_pago)
                                    <span class="inline-block px-2 py-0.5 text-xs border rounded-full {{ $d->vence_pago->isPast() ? 'bg-red-600 text-white border-red-600' : ($d->vence_pago->diffInDays(now(), true) <= 5 ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-white text-gray-600 border-gray-200') }}">
                                        {{ $d->vence_pago->isPast() ? 'Venció' : 'Pagar antes del' }} {{ $d->vence_pago->format('d/m/Y') }}
                                    </span>
                                @endif
                            @endif
                            </div>
                            @if($d?->acuse_path || $d?->pago_path)
                                <div class="text-xs mt-1">
                                    @if($d->acuse_path)<a href="{{ route('declaraciones.archivo', [$d, 'acuse']) }}" target="_blank" class="text-indigo-600 hover:underline">Acuse</a>@endif
                                    @if($d->pago_path)<a href="{{ route('declaraciones.archivo', [$d, 'pago']) }}" target="_blank" class="text-indigo-600 hover:underline ml-2">Pago</a>@endif
                                </div>
                            @endif
                        </td>
                        <td class="px-2 py-2 whitespace-nowrap text-right">
                            @if($p['mes'])
                                <a href="{{ route('declaraciones.hoja', ['año' => $p['año'], 'mes' => $p['mes']]) }}"
                                   class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-indigo-200 text-indigo-700 hover:bg-indigo-50 mr-1">Hoja SAT</a>
                            @else
                                <a href="{{ route('facturas.reporte-anual', ['año' => $p['año']]) }}" class="text-xs text-gray-500 hover:text-gray-900 mr-2">Detalle</a>
                            @endif
                            <button type="button"
                                    class="px-3 py-1.5 text-xs font-semibold rounded-lg {{ $p['estado'] === 'presentada' && $d->isPagada() ? 'border border-gray-200 text-gray-600' : 'bg-indigo-600 text-white hover:bg-indigo-700' }}"
                                    onclick='abrirDeclaracion(@json($datos))'>
                                {{ $p['estado'] !== 'presentada' ? 'Registrar' : ($d->isPagada() ? 'Editar' : 'Registrar pago') }}
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="px-4 py-10 text-center text-gray-400">No hay periodos con este filtro.</td></tr>
                @endforelse
            </tbody>
            @php
                // Sólo meses: las filas anuales ya son la suma de sus meses
                $meses_ = collect($periodos)->whereNotNull('mes');
            @endphp
            @if($meses_->isNotEmpty())
                <tfoot class="border-t-2 border-gray-200 bg-gray-50 font-semibold">
                    <tr>
                        <td class="px-4 py-3 text-gray-900">Total ({{ $meses_->count() }} meses)</td>
                        <td class="hidden 2xl:table-cell px-2 py-3 text-right tabular-nums text-emerald-700">{{ $dinero($meses_->sum('ingresos_periodo')) }}</td>
                        <td class="hidden 2xl:table-cell px-2 py-3 text-right tabular-nums text-amber-700">{{ $dinero($meses_->sum('gastos_periodo')) }}</td>
                        <td class="px-2 py-3 text-right tabular-nums">{{ $dinero($meses_->sum('isr_cargo')) }}</td>
                        <td class="px-2 py-3 text-right tabular-nums">{{ $dinero($meses_->sum('iva_cargo')) }}</td>
                        <td class="px-2 py-3 text-right tabular-nums text-gray-500">{{ $dinero($meses_->sum('actualizacion')) }}</td>
                        <td class="px-2 py-3 text-right tabular-nums text-gray-900">{{ $dinero($meses_->sum('total')) }}</td>
                        <td class="px-2 py-3 text-right tabular-nums text-emerald-700">{{ $dinero($meses_->sum('pagado')) }}</td>
                        <td class="px-2 py-3 text-right tabular-nums text-red-700">{{ $dinero($meses_->sum('por_pagar')) }}</td>
                        <td colspan="2"></td>
                    </tr>
                    <tr><td colspan="11" class="px-4 py-2 text-xs font-normal text-gray-500">Actualización estimada con el INPC de {{ \Illuminate\Support\Str::of(\App\Support\Contable\Inpc::ultimo()) }}; el SAT la calcula al día en que presentas. No incluye recargos: en 2024 y anteriores se perdonan con el estímulo de regularización; en 2025 y 2026 sí se pagan.</td></tr>
                </tfoot>
            @endif
        </table>
    </div>
    <p class="text-xs text-gray-400 mt-3">Montos calculados con tus facturas del SAT (sin complementos de pago; las notas de crédito restan), régimen de Actividad Empresarial y Profesional. El ISR es el pago provisional acumulado del año; en las filas anuales es la suma de los pagos provisionales.</p>
</div>

{{-- Registrar presentación y pago --}}
<dialog id="dlg-declaracion" class="rounded-2xl p-0 w-full max-w-lg backdrop:bg-black/40">
    <form method="POST" action="{{ route('declaraciones.guardar', ['volver' => request()->getQueryString()]) }}" enctype="multipart/form-data" class="p-6 space-y-4">
        @csrf
        <input type="hidden" name="año">
        <input type="hidden" name="mes">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-bold text-gray-900" data-titulo></h2>
            <button type="button" onclick="this.closest('dialog').close()" class="text-gray-400 hover:text-gray-700 text-xl leading-none">&times;</button>
        </div>
        {{-- Estado actual y archivos ya subidos --}}
        <div class="grid grid-cols-2 gap-3">
            <div class="rounded-xl border p-3" data-caja="presentada">
                <div class="text-xs text-gray-500">Presentación</div>
                <div class="font-semibold" data-estado="presentada"></div>
                <a target="_blank" class="text-sm text-indigo-600 hover:underline" data-archivo="acuse">Ver acuse</a>
            </div>
            <div class="rounded-xl border p-3" data-caja="pagada">
                <div class="text-xs text-gray-500">Pago</div>
                <div class="font-semibold" data-estado="pagada"></div>
                <div class="text-xs" data-vence></div>
                <a target="_blank" class="text-sm text-indigo-600 hover:underline" data-archivo="pago">Ver comprobante</a>
            </div>
        </div>
        <label class="block">
            <span class="text-sm font-medium text-gray-700" data-subir="acuse">Acuse de la declaración (PDF o imagen)</span>
            <input type="file" name="acuse" accept=".pdf,image/*" class="mt-1 block w-full text-sm">
            <span class="text-xs text-gray-400">Al subirlo se marca como presentada.</span>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700" data-subir="pago">Comprobante de pago</span>
            <input type="file" name="pago" accept=".pdf,image/*" class="mt-1 block w-full text-sm">
        </label>
        <div class="grid grid-cols-2 gap-3">
            <label class="block"><span class="text-sm text-gray-700">Fecha presentación</span>
                <input type="date" name="fecha_presentacion" class="mt-1 w-full px-3 py-2 border border-gray-200 rounded-lg text-sm"></label>
            <label class="block"><span class="text-sm text-gray-700">Fecha pago</span>
                <input type="date" name="fecha_pago" class="mt-1 w-full px-3 py-2 border border-gray-200 rounded-lg text-sm"></label>
            <label class="block col-span-2"><span class="text-sm font-medium text-gray-700">Fecha límite de pago</span>
                <input type="date" name="vence_pago" class="mt-1 w-full px-3 py-2 border border-gray-200 rounded-lg text-sm">
                <span class="text-xs text-gray-400">La vigencia de la línea de captura; viene en tu acuse.</span></label>
            <label class="block col-span-2"><span class="text-sm font-medium text-gray-700">Total de la línea de captura</span>
                <input type="number" step="1" min="0" name="monto_linea_captura" class="mt-1 w-full px-3 py-2 border border-gray-200 rounded-lg text-sm">
                <span class="text-xs text-gray-400">Lo que pagas en el banco (con actualización). Viene estimado; ajústalo al de tu acuse.</span></label>
            <label class="block"><span class="text-sm text-gray-700">ISR a cargo (sin actualización)</span>
                <input type="number" step="0.01" min="0" name="isr_pagado" class="mt-1 w-full px-3 py-2 border border-gray-200 rounded-lg text-sm"></label>
            <label class="block"><span class="text-sm text-gray-700">IVA a cargo (sin actualización)</span>
                <input type="number" step="0.01" min="0" name="iva_pagado" class="mt-1 w-full px-3 py-2 border border-gray-200 rounded-lg text-sm"></label>
        </div>
        <label class="block"><span class="text-sm text-gray-700">Notas</span>
            <input type="text" name="notas" maxlength="300" class="mt-1 w-full px-3 py-2 border border-gray-200 rounded-lg text-sm"></label>
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" onclick="this.closest('dialog').close()" class="px-4 py-2 border border-gray-200 rounded-xl text-sm">Cancelar</button>
            <button class="px-5 py-2 bg-indigo-600 text-white rounded-xl text-sm font-semibold hover:bg-indigo-700">Guardar</button>
        </div>
    </form>
</dialog>
@endsection

@push('scripts')
<script>
    function abrirDeclaracion(d) {
        const dlg = document.getElementById('dlg-declaracion');
        const f = dlg.querySelector('form');
        f.reset();
        dlg.querySelector('[data-titulo]').textContent = d.titulo;
        for (const [k, url, si, no] of [['presentada', d.url_acuse, 'Presentada', 'Sin presentar'], ['pagada', d.url_pago, 'Pagada', 'Sin pagar']]) {
            const hecho = Boolean(d[k]);
            dlg.querySelector(`[data-estado="${k}"]`).textContent = hecho ? `${si} el ${d[k]}` : no;
            dlg.querySelector(`[data-caja="${k}"]`).className = 'rounded-xl border p-3 ' + (hecho ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800');
            const a = dlg.querySelector(`[data-archivo="${k === 'presentada' ? 'acuse' : 'pago'}"]`);
            a.hidden = ! url;
            a.href = url || '#';
        }
        dlg.querySelector('[data-vence]').textContent = ! d.pagada && d.vence ? `Fecha límite: ${d.vence}` : '';
        dlg.querySelector('[data-subir="acuse"]').textContent = d.url_acuse ? 'Reemplazar acuse (PDF o imagen)' : 'Acuse de la declaración (PDF o imagen)';
        dlg.querySelector('[data-subir="pago"]').textContent = d.url_pago ? 'Reemplazar comprobante de pago' : 'Comprobante de pago';
        for (const k of ['año', 'mes', 'fecha_presentacion', 'fecha_pago', 'vence_pago', 'iva_pagado', 'isr_pagado', 'monto_linea_captura', 'notas']) {
            f.elements[k].value = d[k] ?? '';
        }
        dlg.showModal();
    }
</script>
@endpush
