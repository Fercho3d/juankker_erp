{{-- Estado de resultados, balance general, auxiliar de cuentas, libro diario y mayor, al mes elegido arriba. Se imprimen con el botón (el menú y los controles se ocultan). --}}
@php
    $sub = ['resultados' => __('Estado de resultados'), 'balance' => __('Balance general'), 'auxiliar' => __('Auxiliar de cuentas'), 'diario' => __('Libro diario'), 'mayor' => __('Libro mayor'), 'cartera' => __('Cartera')];
    $rango = isset($desde) && $desde < $periodo ? __(':a a :b', ['a' => __($nombresMes[$desde]), 'b' => $tituloMes]) : $tituloMes;
    $base = ['ver' => 'reportes', 'mes' => $mes];
    $excel = array_merge(request()->only(['reporte', 'acumulado', 'cuenta', 'desde', 'lado']), ['mes' => $mes]);
@endphp
<div class="hidden print:block mb-4">
    <p class="text-lg font-bold">{{ $sub[$reporte] }}</p>
    <p class="text-sm">@if($reporte === 'cartera'){{ $lado === 'proveedores' ? __('Cuentas por pagar') : __('Cuentas por cobrar') }} · @endif{{ in_array($reporte, ['balance', 'cartera'], true) ? __('Al cierre de :mes.', ['mes' => $tituloMes]) : ($reporte === 'resultados' && $acumulado ? __('Acumulado de enero a :mes.', ['mes' => $tituloMes]) : $rango) }}@if($reporte === 'auxiliar' && $cuenta) · {{ $cuenta->codigo }} {{ $cuenta->nombre }}@endif</p>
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

@if($reporte === 'resultados')
    <div class="flex flex-wrap items-center gap-3 mb-3 text-sm print:hidden">
        <span class="text-gray-500">{{ $acumulado ? __('Acumulado de enero a :mes.', ['mes' => $tituloMes]) : __('Sólo :mes.', ['mes' => $tituloMes]) }}</span>
        <a href="{{ route('despacho.show', [$c->id] + $base + ['reporte' => 'resultados', 'acumulado' => $acumulado ? 0 : 1]) }}" class="text-indigo-600 hover:underline">
            {{ $acumulado ? __('Ver sólo el mes') : __('Ver acumulado del año') }}</a>
    </div>
    @php($r = $resultados)
    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto max-w-3xl">
        <table class="w-full text-sm">
            @foreach($r['secciones'] as $g => $s)
                <tbody>
                    <tr class="bg-gray-50"><td colspan="2" class="px-4 py-2 font-semibold text-gray-700">{{ __($s['nombre']) }}</td></tr>
                    @forelse($s['cuentas'] as $fila)
                        <tr><td class="px-4 py-1.5 pl-8 text-gray-700">{{ $fila['cuenta']->codigo }} {{ $fila['cuenta']->nombre }}</td><td class="px-4 py-1.5 text-right">{{ $dinero($fila['importe']) }}</td></tr>
                    @empty
                        <tr><td class="px-4 py-1.5 pl-8 text-gray-400" colspan="2">—</td></tr>
                    @endforelse
                    <tr class="font-semibold border-t border-gray-100"><td class="px-4 py-1.5">{{ __('Total :s', ['s' => mb_strtolower(__($s['nombre']))]) }}</td><td class="px-4 py-1.5 text-right">{{ $dinero($s['total']) }}</td></tr>
                    @if((string) $g === '5')<tr class="font-semibold bg-indigo-50/50"><td class="px-4 py-2">{{ __('Utilidad bruta') }}</td><td class="px-4 py-2 text-right">{{ $dinero($r['bruta']) }}</td></tr>@endif
                    @if((string) $g === '6')<tr class="font-semibold bg-indigo-50/50"><td class="px-4 py-2">{{ __('Utilidad de operación') }}</td><td class="px-4 py-2 text-right">{{ $dinero($r['operacion']) }}</td></tr>@endif
                </tbody>
            @endforeach
            <tfoot>
                <tr class="font-bold border-t-2 border-gray-300 {{ $r['neta'] < 0 ? 'text-red-700' : 'text-emerald-700' }}">
                    <td class="px-4 py-2.5">{{ $r['neta'] < 0 ? __('Pérdida neta') : __('Utilidad neta') }}</td><td class="px-4 py-2.5 text-right">{{ $dinero($r['neta']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="text-xs text-gray-500 mt-2">{{ __('Antes de ISR y PTU. Sin la póliza de cierre del ejercicio.') }}</p>

@elseif($reporte === 'balance')
    @php($b = $balance)
    <p class="text-sm text-gray-500 mb-3 print:hidden">{{ __('Al cierre de :mes.', ['mes' => $tituloMes]) }}</p>
    @unless($b['cuadra'])
        <div class="mb-3 px-3 py-2 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">{{ __('El activo no es igual al pasivo más el capital: revisa que todas las cuentas tengan código agrupador.') }}</div>
    @endunless
    <div class="grid lg:grid-cols-2 gap-4">
        @foreach([['1'], ['2', '3']] as $columna)
            <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto self-start">
                <table class="w-full text-sm">
                    @foreach($columna as $g)
                        @php($s = $b['secciones'][$g])
                        <tbody>
                            <tr class="bg-gray-50"><td colspan="2" class="px-4 py-2 font-semibold text-gray-700">{{ __($s['nombre']) }}</td></tr>
                            @foreach($s['cuentas'] as $fila)
                                <tr><td class="px-4 py-1.5 pl-8 text-gray-700">{{ $fila['cuenta']->codigo }} {{ $fila['cuenta']->nombre }}</td><td class="px-4 py-1.5 text-right">{{ $dinero($fila['importe']) }}</td></tr>
                            @endforeach
                            @if($g === '3' && round($b['resultado'], 2) != 0)
                                <tr><td class="px-4 py-1.5 pl-8 text-gray-700">{{ __('Resultado del ejercicio (sin cerrar)') }}</td><td class="px-4 py-1.5 text-right">{{ $dinero($b['resultado']) }}</td></tr>
                            @endif
                            @if(count($columna) > 1)
                                <tr class="font-semibold border-t border-gray-100"><td class="px-4 py-1.5">{{ __('Total :s', ['s' => mb_strtolower(__($s['nombre']))]) }}</td><td class="px-4 py-1.5 text-right">{{ $dinero($g === '3' ? $b['capital'] : $s['total']) }}</td></tr>
                            @endif
                        </tbody>
                    @endforeach
                    <tfoot>
                        <tr class="font-bold border-t-2 border-gray-300">
                            <td class="px-4 py-2.5">{{ $columna === ['1'] ? __('Total activo') : __('Pasivo más capital') }}</td>
                            <td class="px-4 py-2.5 text-right">{{ $dinero($columna === ['1'] ? $b['secciones']['1']['total'] : $b['secciones']['2']['total'] + $b['capital']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endforeach
    </div>

@elseif($reporte !== 'cartera')
    <form method="GET" class="flex flex-wrap items-end gap-2 mb-4 print:hidden">
        <input type="hidden" name="ver" value="reportes"><input type="hidden" name="reporte" value="{{ $reporte }}"><input type="hidden" name="mes" value="{{ $mes }}">
        @if($reporte === 'auxiliar')
            <label class="text-xs text-gray-600">{{ __('Cuenta') }}
                <select name="cuenta" class="{{ $input }} block mt-0.5 max-w-md" onchange="this.form.submit()">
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
    @php($d = $diario)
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
        @php($a = $auxiliar)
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
    @php($k = $cartera)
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
