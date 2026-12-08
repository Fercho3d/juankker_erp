{{-- Estado de resultados, balance general, auxiliar de cuentas, libro diario y mayor, al mes elegido arriba. Se imprimen con el botón (el menú y los controles se ocultan). --}}
@php
    $sub = ['resultados' => __('Estado de resultados'), 'centros' => __('Por centro de costo'), 'balance' => __('Balance general'), 'auxiliar' => __('Auxiliar de cuentas'), 'diario' => __('Libro diario'), 'mayor' => __('Libro mayor'), 'cartera' => __('Cartera'), 'flujo' => __('Flujo de efectivo'), 'margenes' => __('Márgenes')];
    $mesCorto = fn (int $n) => mb_substr(__($nombresMes[$n]), 0, 3);
    $rango = isset($desde) && $desde < $periodo ? __(':a a :b', ['a' => __($nombresMes[$desde]), 'b' => $tituloMes]) : $tituloMes;
    $base = ['ver' => 'reportes', 'mes' => $mes];
    $excel = array_merge(request()->only(['reporte', 'acumulado', 'cuenta', 'desde', 'lado']), ['mes' => $mes]);
@endphp
<div class="hidden print:block mb-4">
    <p class="text-lg font-bold">{{ $sub[$reporte] }}</p>
    <p class="text-sm">@if($reporte === 'cartera'){{ $lado === 'proveedores' ? __('Cuentas por pagar') : __('Cuentas por cobrar') }} · @endif{{ in_array($reporte, ['balance', 'cartera'], true) ? __('Al cierre de :mes.', ['mes' => $tituloMes]) : ((in_array($reporte, ['resultados', 'centros'], true) && $acumulado) || in_array($reporte, ['flujo', 'margenes'], true) ? __('Acumulado de enero a :mes.', ['mes' => $tituloMes]) : $rango) }}@if($reporte === 'auxiliar' && $cuenta) · {{ $cuenta->codigo }} {{ $cuenta->nombre }}@endif</p>
</div>
<div class="flex flex-wrap items-center justify-between gap-3 mb-4 print:hidden">
    <div class="flex flex-wrap gap-1 bg-gray-100 rounded-xl p-1">
        @foreach($sub as $clave => $nombre)
            <a href="{{ route('despacho.show', [$c->id] + $base + ['reporte' => $clave]) }}"
               class="px-3 py-1.5 rounded-lg text-sm font-semibold {{ $reporte === $clave ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-800' }}">{{ $nombre }}</a>
        @endforeach
    </div>
    @if($reporte !== 'auxiliar' || $auxiliar)
        <div class="flex gap-2">
            <button type="button" onclick="window.print()" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Imprimir') }}</button>
            <a href="{{ route('despacho.exportar.reporte', [$c->id] + $excel) }}" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Excel') }}</a>
        </div>
    @endif
</div>

@if(in_array($reporte, ['resultados', 'centros'], true))
    <div class="flex flex-wrap items-center gap-3 mb-3 text-sm print:hidden">
        <span class="text-gray-500">{{ $acumulado ? __('Acumulado de enero a :mes.', ['mes' => $tituloMes]) : __('Sólo :mes.', ['mes' => $tituloMes]) }}</span>
        <a href="{{ route('despacho.show', [$c->id] + $base + ['reporte' => $reporte, 'acumulado' => $acumulado ? 0 : 1]) }}" class="text-indigo-600 hover:underline">
            {{ $acumulado ? __('Ver sólo el mes') : __('Ver acumulado del año') }}</a>
    </div>
@endif
@if($reporte === 'resultados')
    @include('despacho._tabla_resultados', ['r' => $resultados])

@elseif($reporte === 'centros')
    @php
        $cols = $porCentro['columnas'];
    @endphp
    @if(count($cols) <= 2)
        <div class="bg-white border border-gray-200 rounded-xl p-6 text-sm text-gray-500 max-w-3xl">
            {{ __('Ningún movimiento del periodo tiene centro de costo. Dalos de alta en el catálogo (Centros de costo) y márcalos al contabilizar o en la pestaña Pólizas.') }}
            <a href="{{ route('despacho.show', [$c->id, 'ver' => 'catalogo', 'mes' => $mes]) }}#centros" class="text-indigo-600 hover:underline">{{ __('Ir al catálogo') }}</a>
        </div>
    @else
        <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr><th class="text-left px-4 py-2">{{ __('Cuenta') }}</th>
                        @foreach($cols as $k => $nombre)<th class="text-right px-3 py-2 normal-case {{ $k === 'total' ? 'text-gray-700' : '' }}">{{ $nombre }}</th>@endforeach</tr>
                </thead>
                @foreach($porCentro['secciones'] as $g => $s)
                    <tbody>
                        <tr class="bg-gray-50"><td colspan="{{ count($cols) + 1 }}" class="px-4 py-2 font-semibold text-gray-700">{{ __($s['nombre']) }}</td></tr>
                        @foreach($s['cuentas'] as $fila)
                            <tr><td class="px-4 py-1.5 pl-8 text-gray-700">{{ $fila['cuenta']->codigo }} {{ $fila['cuenta']->nombre }}</td>
                                @foreach($cols as $k => $n)<td class="px-3 py-1.5 text-right whitespace-nowrap {{ $k === 'total' ? 'font-semibold' : '' }}">{{ $fila['importes'][$k] ? $dinero($fila['importes'][$k]) : '' }}</td>@endforeach</tr>
                        @endforeach
                        <tr class="font-semibold border-t border-gray-100"><td class="px-4 py-1.5">{{ __('Total :s', ['s' => mb_strtolower(__($s['nombre']))]) }}</td>
                            @foreach($cols as $k => $n)<td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $dinero($s['totales'][$k]) }}</td>@endforeach</tr>
                        @foreach(['5' => ['bruta', 'Utilidad bruta'], '6' => ['operacion', 'Utilidad de operación']] as $tras => [$clave, $etiqueta])
                            @if((string) $g === $tras)
                                <tr class="font-semibold bg-indigo-50/50"><td class="px-4 py-2">{{ __($etiqueta) }}</td>
                                    @foreach($cols as $k => $n)<td class="px-3 py-2 text-right whitespace-nowrap">{{ $dinero($porCentro[$clave][$k]) }}</td>@endforeach</tr>
                            @endif
                        @endforeach
                    </tbody>
                @endforeach
                <tfoot>
                    <tr class="font-bold border-t-2 border-gray-300"><td class="px-4 py-2.5">{{ __('Utilidad (pérdida) neta') }}</td>
                        @foreach($cols as $k => $n)<td class="px-3 py-2.5 text-right whitespace-nowrap {{ $porCentro['neta'][$k] < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $dinero($porCentro['neta'][$k]) }}</td>@endforeach</tr>
                </tfoot>
            </table>
        </div>
        <p class="text-xs text-gray-500 mt-2">{{ __('Antes de ISR y PTU. Sin la póliza de cierre del ejercicio. "Sin centro" es lo que no se ha marcado (incluye los gastos generales que no se reparten).') }}</p>
    @endif

@elseif($reporte === 'balance')
    <p class="text-sm text-gray-500 mb-3 print:hidden">{{ __('Al cierre de :mes.', ['mes' => $tituloMes]) }}</p>
    @include('despacho._tabla_balance', ['b' => $balance])

@elseif($reporte === 'flujo')
    @php
        $f = $flujo;
        $usados = collect(\App\Support\Contable\FlujoEfectivo::RUBROS)->filter(fn ($r, $k) => collect($f['meses'])->contains(fn ($m) => abs($m['rubros'][$k]) >= 0.005));
        $secciones = ['operacion' => __('De la operación'), 'inversion' => __('De inversión'), 'financiamiento' => __('De financiamiento'), 'cambiario' => __('Tipo de cambio')];
    @endphp
    <p class="text-sm text-gray-500 mb-3 print:hidden">{{ __('Acumulado de enero a :mes.', ['mes' => $tituloMes]) }} {{ __('Lo que entró y salió de caja y bancos según las pólizas, repartido por su contrapartida.') }}</p>
    <div class="viz-flujo bg-white border border-gray-200 rounded-xl p-4 mb-4 print:hidden"><div class="h-56"><canvas id="grafica-flujo"></canvas></div></div>
    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr><th class="text-left px-4 py-2">{{ __('Concepto') }}</th>
                    @foreach($f['meses'] as $n => $m)<th class="text-right px-3 py-2">{{ $mesCorto($n) }}</th>@endforeach
                    <th class="text-right px-3 py-2 text-gray-700">{{ __('Total') }}</th></tr>
            </thead>
            <tbody>
                <tr class="text-gray-500"><td class="px-4 py-1.5">{{ __('Saldo inicial de caja y bancos') }}</td>
                    @foreach($f['meses'] as $m)<td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $dinero($m['inicial']) }}</td>@endforeach
                    <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $dinero($f['inicial']) }}</td></tr>
                @foreach($secciones as $sec => $nombreSec)
                    @php
                        $rubros = $usados->filter(fn ($r) => $r[1] === $sec);
                    @endphp
                    @continue($rubros->isEmpty())
                    <tr class="bg-gray-50"><td colspan="{{ count($f['meses']) + 2 }}" class="px-4 py-1.5 font-semibold text-gray-700">{{ $nombreSec }}</td></tr>
                    @foreach($rubros as $k => [$nombre])
                        <tr><td class="px-4 py-1.5 pl-8 text-gray-700">{{ __($nombre) }}</td>
                            @foreach($f['meses'] as $m)<td class="px-3 py-1.5 text-right whitespace-nowrap {{ $m['rubros'][$k] < 0 ? 'text-red-700' : '' }}">{{ $m['rubros'][$k] ? $dinero($m['rubros'][$k]) : '' }}</td>@endforeach
                            <td class="px-3 py-1.5 text-right whitespace-nowrap font-semibold {{ $f['total'][$k] < 0 ? 'text-red-700' : '' }}">{{ $dinero($f['total'][$k]) }}</td></tr>
                    @endforeach
                @endforeach
                <tr class="font-semibold border-t border-gray-200"><td class="px-4 py-2">{{ __('Flujo del mes') }}</td>
                    @foreach($f['meses'] as $m)<td class="px-3 py-2 text-right whitespace-nowrap {{ $m['flujo'] < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $dinero($m['flujo']) }}</td>@endforeach
                    <td class="px-3 py-2 text-right whitespace-nowrap {{ $f['final'] - $f['inicial'] < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $dinero($f['final'] - $f['inicial']) }}</td></tr>
            </tbody>
            <tfoot>
                <tr class="font-bold border-t-2 border-gray-300"><td class="px-4 py-2.5">{{ __('Saldo final de caja y bancos') }}</td>
                    @foreach($f['meses'] as $m)<td class="px-3 py-2.5 text-right whitespace-nowrap">{{ $dinero($m['final']) }}</td>@endforeach
                    <td class="px-3 py-2.5 text-right whitespace-nowrap">{{ $dinero($f['final']) }}</td></tr>
            </tfoot>
        </table>
    </div>
    <p class="text-xs text-gray-500 mt-2">{{ __('Cuentas de caja y bancos: código agrupador 101 y 102. El IVA y las retenciones van con el gasto o la venta de su póliza; los traspasos entre bancos no cuentan. El saldo inicial es el del cierre del año anterior más los saldos iniciales capturados.') }}</p>
    <style>.viz-flujo { --serie-1: #1baf7a; --serie-2: #2a78d6; --rejilla: #e7e5e4; --tinta: #52514e; } html.dark .viz-flujo { --serie-1: #199e70; --serie-2: #3987e5; --rejilla: #3a3a38; --tinta: #c3c2b7; }</style>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        (() => {
            const css = getComputedStyle(document.querySelector('.viz-flujo'));
            const color = v => css.getPropertyValue(v).trim();
            const meses = {{ Js::from(collect($f['meses'])->map(fn ($m, $n) => ['mes' => $mesCorto($n), 'flujo' => $m['flujo'], 'final' => $m['final']])->values()) }};
            const pesos = n => '$' + Number(n).toLocaleString('es-MX', { maximumFractionDigits: 0 });
            new Chart(document.getElementById('grafica-flujo'), {
                data: { labels: meses.map(m => m.mes), datasets: [
                    { type: 'bar', label: @js(__('Flujo del mes')), data: meses.map(m => m.flujo), backgroundColor: meses.map(m => m.flujo < 0 ? '#dc2626' : color('--serie-1')), borderRadius: 4, maxBarThickness: 28 },
                    { type: 'line', label: @js(__('Saldo final')), data: meses.map(m => m.final), borderColor: color('--serie-2'), backgroundColor: color('--serie-2'), tension: 0.3, cubicInterpolationMode: 'monotone', pointRadius: 3 },
                ] },
                options: { maintainAspectRatio: false, plugins: { legend: { labels: { color: color('--tinta'), boxWidth: 12 } }, tooltip: { callbacks: { label: c => ' ' + c.dataset.label + ': ' + pesos(c.parsed.y) } } },
                    scales: { x: { grid: { display: false }, ticks: { color: color('--tinta') } }, y: { grid: { color: color('--rejilla') }, border: { display: false }, ticks: { color: color('--tinta'), callback: v => pesos(v) } } } },
            });
        })();
    </script>

@elseif($reporte === 'margenes')
    @php
        $g = $margenes;
        $filasMargen = [
            ['ingresos', __('Ingresos'), false], ['costos', __('− Costos'), false], ['bruta', __('Utilidad bruta'), true], ['margen_bruto', __('Margen bruto'), 'pct'],
            ['gastos', __('− Gastos'), false], ['operacion', __('Utilidad de operación'), true], ['margen_operacion', __('Margen de operación'), 'pct'],
            ['otros', __('Resultado integral de financiamiento y otros'), false], ['neta', __('Utilidad (pérdida) neta'), true], ['margen_neto', __('Margen neto'), 'pct'],
        ];
        $pct = fn ($v) => $v === null ? '—' : number_format($v, 1).'%';
    @endphp
    <p class="text-sm text-gray-500 mb-3 print:hidden">{{ __('Acumulado de enero a :mes.', ['mes' => $tituloMes]) }} {{ __('Cada margen es la utilidad entre los ingresos del mes.') }}</p>
    <div class="viz-margen bg-white border border-gray-200 rounded-xl p-4 mb-4 print:hidden"><div class="h-56"><canvas id="grafica-margenes"></canvas></div></div>
    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr><th class="text-left px-4 py-2">{{ __('Concepto') }}</th>
                    @foreach($g['meses'] as $n => $m)<th class="text-right px-3 py-2">{{ $mesCorto($n) }}</th>@endforeach
                    <th class="text-right px-3 py-2 text-gray-700">{{ __('Acumulado') }}</th></tr>
            </thead>
            <tbody>
                @foreach($filasMargen as [$k, $etiqueta, $tipo])
                    <tr class="{{ $tipo === true ? 'font-semibold border-t border-gray-100' : ($tipo === 'pct' ? 'text-indigo-700 bg-indigo-50/40' : '') }}">
                        <td class="px-4 py-1.5 {{ $tipo === false ? 'pl-8 text-gray-700' : '' }}">{{ $etiqueta }}</td>
                        @foreach(array_merge($g['meses'], ['a' => $g['acumulado']]) as $m)
                            <td class="px-3 py-1.5 text-right whitespace-nowrap {{ $tipo !== false && ($m[$k] ?? 0) < 0 ? 'text-red-700' : '' }}">{{ $tipo === 'pct' ? $pct($m[$k]) : $dinero($m[$k]) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="text-xs text-gray-500 mt-2">{{ __('Del estado de resultados de cada mes (cuentas 4 a 7), antes de ISR y PTU y sin la póliza de cierre. Sin ingresos en el mes no hay margen.') }}</p>
    <style>.viz-margen { --serie-1: #2a78d6; --serie-2: #1baf7a; --serie-3: #d97706; --rejilla: #e7e5e4; --tinta: #52514e; } html.dark .viz-margen { --serie-1: #3987e5; --serie-2: #199e70; --serie-3: #f59e0b; --rejilla: #3a3a38; --tinta: #c3c2b7; }</style>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        (() => {
            const css = getComputedStyle(document.querySelector('.viz-margen'));
            const color = v => css.getPropertyValue(v).trim();
            const meses = {{ Js::from(collect($g['meses'])->map(fn ($m, $n) => ['mes' => $mesCorto($n)] + $m)->values()) }};
            const serie = (k, label, c) => ({ label, data: meses.map(m => m[k]), borderColor: color(c), backgroundColor: color(c), tension: 0.3, cubicInterpolationMode: 'monotone', pointRadius: 3, spanGaps: false });
            new Chart(document.getElementById('grafica-margenes'), {
                type: 'line',
                data: { labels: meses.map(m => m.mes), datasets: [serie('margen_bruto', @js(__('Margen bruto')), '--serie-1'), serie('margen_operacion', @js(__('Margen de operación')), '--serie-2'), serie('margen_neto', @js(__('Margen neto')), '--serie-3')] },
                options: { maintainAspectRatio: false, plugins: { legend: { labels: { color: color('--tinta'), boxWidth: 12 } }, tooltip: { callbacks: { label: c => ' ' + c.dataset.label + ': ' + (c.parsed.y === null ? '—' : c.parsed.y.toFixed(1) + '%') } } },
                    scales: { x: { grid: { display: false }, ticks: { color: color('--tinta') } }, y: { grid: { color: color('--rejilla') }, border: { display: false }, ticks: { color: color('--tinta'), callback: v => v + '%' } } } },
            });
        })();
    </script>

@elseif($reporte !== 'cartera')
    <form method="GET" class="flex flex-wrap items-end gap-2 mb-4 print:hidden">
        <input type="hidden" name="ver" value="reportes"><input type="hidden" name="reporte" value="{{ $reporte }}"><input type="hidden" name="mes" value="{{ $mes }}">
        @if($reporte === 'auxiliar')
            <label class="text-xs text-gray-600 w-full sm:w-auto">{{ __('Cuenta') }}
                <select name="cuenta" class="{{ $input }} block mt-0.5 w-full sm:w-auto max-w-full sm:max-w-md" onchange="this.form.submit()">
                    <option value="">{{ __('Elige una cuenta') }}</option>
                    @foreach($cuentas as $cta)<option value="{{ $cta->id }}" @selected($cuenta?->id === $cta->id)>{{ str_repeat('· ', $cta->nivel - 1) }}{{ $cta->codigo }} {{ $cta->nombre }}</option>@endforeach
                </select>
            </label>
        @endif
        <label class="text-xs text-gray-600">{{ __('Desde') }}
            <select name="desde" class="{{ $input }} block mt-0.5" onchange="this.form.submit()">
                @for($n = 1; $n <= $periodo; $n++)<option value="{{ $n }}" @selected($n === $desde)>{{ __($nombresMes[$n]) }}</option>@endfor
            </select>
        </label>
        <span class="text-sm text-gray-500 pb-2">{{ __('hasta :mes', ['mes' => $tituloMes]) }}</span>
    </form>
@endif

@if($reporte === 'diario')
    @php
        $d = $diario;
    @endphp
    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto print:border-0">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="text-left px-3 py-2">{{ __('Cuenta') }}</th><th class="text-left px-3 py-2">{{ __('Concepto') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Cargo') }}</th><th class="text-right px-3 py-2">{{ __('Abono') }}</th>
                </tr>
            </thead>
            @forelse($d['polizas'] as $p)
                <tbody class="break-inside-avoid">
                    <tr class="bg-gray-50 border-t border-gray-200">
                        <td class="px-3 py-1.5 font-semibold text-gray-800 whitespace-nowrap">{{ $p->fecha->format('d/m/Y') }} · {{ $p->nombreTipo() }} {{ $p->numero }}</td>
                        <td class="px-3 py-1.5 text-gray-700" colspan="3">{{ $p->concepto }}</td>
                    </tr>
                    @foreach($p->movimientos as $m)
                        <tr>
                            <td class="px-3 py-1 pl-6 text-gray-700">{{ $m->cuenta?->codigo }} <span class="text-gray-500">{{ $m->cuenta?->nombre }}</span></td>
                            <td class="px-3 py-1 text-gray-600">{{ $m->concepto !== $p->concepto ? $m->concepto : '' }}</td>
                            <td class="px-3 py-1 text-right">{{ $m->cargo > 0 ? $dinero($m->cargo) : '' }}</td>
                            <td class="px-3 py-1 text-right">{{ $m->abono > 0 ? $dinero($m->abono) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody><tr><td colspan="4" class="px-3 py-8 text-center text-gray-500">{{ __('No hay pólizas en esos meses.') }}</td></tr></tbody>
            @endforelse
            <tfoot class="font-semibold border-t-2 border-gray-300">
                <tr><td class="px-3 py-2" colspan="2">{{ __('Totales (:n pólizas)', ['n' => $d['total']]) }}</td><td class="px-3 py-2 text-right">{{ $dinero($d['cargos']) }}</td><td class="px-3 py-2 text-right">{{ $dinero($d['abonos']) }}</td></tr>
            </tfoot>
        </table>
    </div>
    @if($d['total'] > $d['polizas']->count())<p class="text-xs text-amber-700 mt-2 print:hidden">{{ __('Se muestran las primeras :n pólizas de :total; el Excel trae todas.', ['n' => $d['polizas']->count(), 'total' => $d['total']]) }}</p>@endif

@elseif($reporte === 'mayor')
    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto print:border-0">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="text-left px-3 py-2">{{ __('Mes') }}</th><th class="text-right px-3 py-2">{{ __('Saldo inicial') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Cargos') }}</th><th class="text-right px-3 py-2">{{ __('Abonos') }}</th><th class="text-right px-3 py-2">{{ __('Saldo final') }}</th>
                </tr>
            </thead>
            @forelse($mayor as $cta)
                <tbody class="break-inside-avoid">
                    <tr class="bg-gray-50 border-t border-gray-200">
                        <td class="px-3 py-1.5 font-semibold text-gray-800" colspan="5">{{ $cta['cuenta']->codigo }} {{ $cta['cuenta']->nombre }}
                            <span class="text-xs font-normal text-gray-500">{{ $cta['cuenta']->naturaleza === 'A' ? __('acreedora') : __('deudora') }}</span></td>
                    </tr>
                    @foreach($cta['meses'] as $r)
                        <tr>
                            <td class="px-3 py-1 pl-6 text-gray-700">{{ __($nombresMes[$r['periodo']]) }}</td>
                            <td class="px-3 py-1 text-right">{{ $dinero($r['inicial']) }}</td><td class="px-3 py-1 text-right">{{ $dinero($r['cargos']) }}</td>
                            <td class="px-3 py-1 text-right">{{ $dinero($r['abonos']) }}</td><td class="px-3 py-1 text-right">{{ $dinero($r['final']) }}</td>
                        </tr>
                    @endforeach
                    @if($cta['meses']->count() > 1)
                        <tr class="font-semibold">
                            <td class="px-3 py-1 pl-6">{{ __('Total') }}</td><td class="px-3 py-1 text-right">{{ $dinero($cta['inicial']) }}</td>
                            <td class="px-3 py-1 text-right">{{ $dinero($cta['cargos']) }}</td><td class="px-3 py-1 text-right">{{ $dinero($cta['abonos']) }}</td><td class="px-3 py-1 text-right">{{ $dinero($cta['final']) }}</td>
                        </tr>
                    @endif
                </tbody>
            @empty
                <tbody><tr><td colspan="5" class="px-3 py-8 text-center text-gray-500">{{ __('No hay saldos ni movimientos en esos meses.') }}</td></tr></tbody>
            @endforelse
        </table>
    </div>
    <p class="text-xs text-gray-500 mt-2 print:hidden">{{ __('Cuentas de mayor, con sus subcuentas sumadas. Saldos en el signo de la naturaleza de la cuenta.') }}</p>

@elseif($reporte === 'auxiliar')
    @if($auxiliar)
        @php
            $a = $auxiliar;
        @endphp
        <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-3 py-2">{{ __('Fecha') }}</th><th class="text-left px-3 py-2">{{ __('Póliza') }}</th>
                        <th class="text-left px-3 py-2">{{ __('Concepto') }}</th><th class="text-right px-3 py-2">{{ __('Cargo') }}</th>
                        <th class="text-right px-3 py-2">{{ __('Abono') }}</th><th class="text-right px-3 py-2">{{ __('Saldo') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr class="text-gray-600"><td class="px-3 py-1.5" colspan="5">{{ __('Saldo inicial') }}</td><td class="px-3 py-1.5 text-right">{{ $dinero($a['inicial']) }}</td></tr>
                    @foreach($a['movimientos'] as $m)
                        <tr>
                            <td class="px-3 py-1.5 whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($m->fecha)->format('d/m/Y') }}</td>
                            <td class="px-3 py-1.5 whitespace-nowrap"><a href="{{ route('despacho.show', [$c->id, 'ver' => 'polizas', 'mes' => sprintf('%04d-%02d', $ejercicio, $m->periodo)]) }}" class="text-indigo-600 hover:underline">{{ $m->tipo }}-{{ $m->numero }}</a></td>
                            <td class="px-3 py-1.5 text-gray-700">@if($m->codigo !== $cuenta->codigo)<span class="text-xs text-gray-400">{{ $m->codigo }}</span> @endif{{ $m->concepto }}</td>
                            <td class="px-3 py-1.5 text-right">{{ $m->cargo > 0 ? $dinero($m->cargo) : '' }}</td>
                            <td class="px-3 py-1.5 text-right">{{ $m->abono > 0 ? $dinero($m->abono) : '' }}</td>
                            <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $dinero($m->saldo) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="font-semibold border-t border-gray-200">
                    <tr><td class="px-3 py-2" colspan="3">{{ __('Totales y saldo final') }}</td><td class="px-3 py-2 text-right">{{ $dinero($a['cargos']) }}</td><td class="px-3 py-2 text-right">{{ $dinero($a['abonos']) }}</td><td class="px-3 py-2 text-right">{{ $dinero($a['final']) }}</td></tr>
                </tfoot>
            </table>
        </div>
        @if($a['movimientos']->count() >= 3000)<p class="text-xs text-amber-700 mt-2">{{ __('Se muestran los primeros 3,000 movimientos; el Excel trae todos.') }}</p>@endif
    @else
        <div class="bg-white border border-gray-200 rounded-xl p-8 text-center text-sm text-gray-500">{{ __('Elige una cuenta para ver sus movimientos. Una cuenta de mayor incluye sus subcuentas.') }}</div>
    @endif
@elseif($reporte === 'cartera')
    @php
        $k = $cartera;
    @endphp
    <div class="flex flex-wrap items-center gap-3 mb-3 text-sm print:hidden">
        <div class="flex gap-1 bg-gray-100 rounded-xl p-1">
            @foreach(['clientes' => __('Por cobrar (clientes)'), 'proveedores' => __('Por pagar (proveedores)')] as $clave => $nombre)
                <a href="{{ route('despacho.show', [$c->id] + $base + ['reporte' => 'cartera', 'lado' => $clave]) }}"
                   class="px-3 py-1 rounded-lg text-sm font-semibold {{ $lado === $clave ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-800' }}">{{ $nombre }}</a>
            @endforeach
        </div>
        <span class="text-gray-500">{{ __('Al cierre de :mes.', ['mes' => $tituloMes]) }}</span>
    </div>
    @foreach($carteraAvisos as $aviso)
        <div class="mb-2 px-4 py-2 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl print:hidden">{{ $aviso }}</div>
    @endforeach
    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="text-left px-3 py-2">{{ $lado === 'proveedores' ? __('Proveedor') : __('Cliente') }}</th>
                    @foreach(array_keys(\App\Support\Contable\Cartera::TRAMOS) as $tramo)
                        <th class="text-right px-3 py-2 whitespace-nowrap">{{ __(':t días', ['t' => $tramo]) }}</th>
                    @endforeach
                    <th class="text-right px-3 py-2">{{ __('Total') }}</th>
                </tr>
            </thead>
            @forelse($k['terceros'] as $t)
                <tbody class="border-t border-gray-100">
                    <tr class="font-semibold">
                        <td class="px-3 py-2">{{ $t['nombre'] }} <span class="text-xs font-normal text-gray-400">{{ $t['rfc'] }}</span></td>
                        @foreach($t['tramos'] as $v)<td class="px-3 py-2 text-right">{{ $v ? $dinero($v) : '' }}</td>@endforeach
                        <td class="px-3 py-2 text-right">{{ $dinero($t['total']) }}</td>
                    </tr>
                    @foreach($t['documentos'] as $doc)
                        <tr class="text-xs text-gray-600">
                            <td class="px-3 py-1 pl-8" colspan="5">
                                {{ $doc['cfdi']->fecha->format('d/m/Y') }} · <span class="font-mono">{{ substr($doc['cfdi']->uuid, 0, 8) }}</span>
                                · {{ __('Factura :t', ['t' => $dinero($doc['cfdi']->total)]) }}@if($doc['cfdi']->moneda && $doc['cfdi']->moneda !== 'MXN') {{ $doc['cfdi']->moneda }}@endif
                                @if($doc['pagado']) · {{ trans_choice('{1} pagado :p (1 parcialidad)|[2,*] pagado :p (:n parcialidades)', $doc['parcialidades'], ['p' => $dinero($doc['pagado']), 'n' => $doc['parcialidades']]) }}@endif
                                @if($doc['notas']) · {{ __('notas de crédito :n', ['n' => $dinero($doc['notas'])]) }}@endif
                                · {{ trans_choice('{1} 1 día|[0,*] :n días', $doc['dias'], ['n' => $doc['dias']]) }}
                            </td>
                            <td class="px-3 py-1 text-right">{{ $dinero($doc['mxn']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody><tr><td colspan="6" class="px-3 py-8 text-center text-gray-500">{{ $lado === 'proveedores' ? __('No hay facturas PPD de proveedores con saldo.') : __('No hay facturas PPD de clientes con saldo.') }}</td></tr></tbody>
            @endforelse
            <tfoot class="font-bold border-t-2 border-gray-300">
                <tr>
                    <td class="px-3 py-2">{{ __('Total') }}</td>
                    @foreach($k['tramos'] as $v)<td class="px-3 py-2 text-right">{{ $dinero($v) }}</td>@endforeach
                    <td class="px-3 py-2 text-right">{{ $dinero($k['total']) }}</td>
                </tr>
                @if($k['contable'] !== null)
                    <tr class="font-normal text-gray-600 {{ abs($k['contable'] - $k['total']) > 0.01 ? 'text-amber-700' : '' }}">
                        <td class="px-3 py-1.5" colspan="5">{{ $lado === 'proveedores' ? __('Saldo de proveedores en la contabilidad') : __('Saldo de clientes en la contabilidad') }}
                            @if(abs($k['contable'] - $k['total']) > 0.01)<span class="text-xs">· {{ __('diferencia :d (saldos iniciales, pólizas a mano o pagos sin complemento)', ['d' => $dinero($k['contable'] - $k['total'])]) }}</span>@endif</td>
                        <td class="px-3 py-1.5 text-right">{{ $dinero($k['contable']) }}</td>
                    </tr>
                @endif
            </tfoot>
        </table>
    </div>
    <p class="text-xs text-gray-500 mt-2">{{ __('Facturas PPD menos sus complementos de pago y notas de crédito, por días desde la factura. Las PUE se dan por pagadas. En pesos, al tipo de cambio de cada factura.') }}</p>
@endif
