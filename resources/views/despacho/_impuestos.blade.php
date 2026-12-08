{{-- Papel de trabajo de ISR (pago provisional) e IVA (pago definitivo) del mes elegido arriba, con los CFDI contabilizados. --}}
@php
    $mesImp = min($periodo, 12);
    $tituloImp = __($nombresMes[$mesImp]).' '.$ejercicio;
    $pesos = fn ($n) => $n === null ? '—' : '$'.number_format((float) $n);
    $i = $hoja['isr'];
    $v = $hoja['iva'];
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h2 class="font-semibold text-gray-900">{{ __('Papel de trabajo de :mes', ['mes' => $tituloImp]) }}</h2>
        <p class="text-xs text-gray-500 max-w-2xl">{{ __('Con los CFDI contabilizados, en pesos. Ingresos y gastos cobrados y pagados en el mes (las personas morales del régimen general acumulan lo facturado). Compáralo con el prellenado del SAT antes de presentar.') }}</p>
    </div>
    <div class="flex gap-2 print:hidden">
        <button type="button" onclick="window.print()" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Imprimir') }}</button>
        <a href="{{ route('despacho.impuestos.exportar', [$c->id, 'mes' => sprintf('%04d-%02d', $ejercicio, $mesImp)]) }}" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Excel') }}</a>
    </div>
</div>

{{-- Declaración del mes: presentada o no (tablero de pendientes del despacho) --}}
@php
    $venceImp = \App\Models\DeclaracionDespacho::vence($ejercicio, $mesImp);
@endphp
<div class="mb-4 flex flex-wrap items-center gap-3 px-4 py-3 rounded-xl border print:hidden {{ $declaracion ? 'bg-emerald-50 border-emerald-200' : 'bg-white border-gray-200' }}">
    @if($declaracion)
        <div class="text-sm text-emerald-900">
            <strong>{{ __('Declaración presentada el :f', ['f' => $declaracion->presentada_el->format('d/m/Y')]) }}</strong>
            @if($declaracion->operacion)· {{ __('Operación :n', ['n' => $declaracion->operacion]) }}@endif
            <span class="text-emerald-800/80">· {{ __('ISR') }} {{ $pesos($declaracion->isr) }} · {{ __('IVA') }} {{ $pesos($declaracion->iva) }}@if($declaracion->user) · {{ $declaracion->user->name }}@endif</span>
        </div>
        <form method="POST" action="{{ route('despacho.declaracion.destroy', $c->id) }}" class="ml-auto" onsubmit="return confirm({{ Js::from(__('¿Regresar la declaración de este mes a pendiente?')) }})">
            @csrf @method('DELETE')<input type="hidden" name="mes" value="{{ sprintf('%04d-%02d', $ejercicio, $mesImp) }}">
            <button class="text-xs text-gray-600 hover:underline">{{ __('Regresar a pendiente') }}</button>
        </form>
    @else
        <div class="text-sm text-gray-700">
            <strong>{{ __('Declaración de :mes', ['mes' => $tituloImp]) }}</strong>
            <span class="text-gray-500">· {{ __('vence el :f', ['f' => $venceImp->format('d/m/Y')]) }}</span>
        </div>
        <form method="POST" action="{{ route('despacho.declaracion.store', $c->id) }}" class="ml-auto flex flex-wrap items-center gap-2">
            @csrf <input type="hidden" name="mes" value="{{ sprintf('%04d-%02d', $ejercicio, $mesImp) }}">
            <input type="date" name="presentada_el" value="{{ now('America/Mexico_City')->toDateString() }}" max="{{ now('America/Mexico_City')->toDateString() }}" required class="{{ $input }} !w-auto !py-1 text-xs" aria-label="{{ __('Fecha de presentación') }}">
            <input name="operacion" maxlength="40" placeholder="{{ __('Núm. de operación (opcional)') }}" class="{{ $input }} !w-48 !py-1 text-xs">
            <button class="{{ $boton }} bg-emerald-600 text-white hover:bg-emerald-700">{{ __('Marcar como presentada') }}</button>
        </form>
    @endif
</div>
@error('presentada_el')<p class="-mt-2 mb-3 text-xs text-red-600">{{ $message }}</p>@enderror

@foreach($avisosImpuestos as $aviso)
    <div class="mb-2 px-3 py-2 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">{{ $aviso }}</div>
@endforeach

<div class="grid lg:grid-cols-3 gap-4 mt-3 mb-6">
    {{-- ISR --}}
    <div class="bg-white border border-gray-200 rounded-xl p-4 self-start">
        <h3 class="font-semibold text-gray-900">{{ __('ISR, pago provisional') }}</h3>
        <p class="text-xs text-gray-500 mb-3">{{ $regimenIsr ? $regimenIsr.' '.__(\App\Support\Contable\PapelTrabajo::REGIMENES[$regimenIsr]) : __('Sin régimen para calcular') }}</p>
        @if($i['tipo'] === null)
            <p class="text-sm text-gray-500">{{ __('Elige el régimen del contribuyente en sus datos fiscales.') }}</p>
        @else
            @php
                $renglones = match ($i['tipo']) {
                    '601' => [[__('Ingresos nominales de enero a la fecha'), $i['ingresos']]] + ($i['a_cargo'] === null ? [] : [
                        1 => [__('× Coeficiente de utilidad (:c)', ['c' => $i['coeficiente']]), $i['utilidad']],
                        [__('− PTU pagada (octavos de mayo a diciembre)'), $i['ptu']],
                        [__('− Pérdidas fiscales por amortizar'), $i['perdidas']], [__('= Base'), $i['base']], [__('ISR causado (30%)'), $i['causado']],
                        [__('− Pagos provisionales anteriores'), $i['pagos_anteriores']], [__('− ISR retenido'), $i['retenido']]]),
                    '612' => [[__('Ingresos cobrados de enero a la fecha'), $i['ingresos']], [__('− Deducciones pagadas de enero a la fecha'), $i['deducciones']],
                        [__('− Deducción de inversiones de enero a la fecha'), $i['inversiones']],
                        [__('− PTU pagada en el ejercicio'), $i['ptu']],
                        [__('− Pérdidas fiscales por amortizar'), $i['perdidas']], [__('= Base gravable'), $i['base']],
                        [__('ISR según tarifa acumulada a :n meses', ['n' => $hoja['mes']]), $i['causado']],
                        [__('− Pagos provisionales anteriores'), $i['pagos_anteriores']], [__('− ISR retenido de enero a la fecha'), $i['retenido']]],
                    '626M' => [[__('Ingresos cobrados de enero a la fecha'), $i['ingresos']], [__('− Deducciones pagadas de enero a la fecha'), $i['deducciones']],
                        [__('− Deducción de inversiones de enero a la fecha'), $i['inversiones']], [__('− PTU pagada en el ejercicio'), $i['ptu']],
                        [__('− Pérdidas fiscales por amortizar'), $i['perdidas']], [__('= Utilidad fiscal'), $i['base']], [__('ISR causado (30%)'), $i['causado']],
                        [__('− Pagos provisionales anteriores'), $i['pagos_anteriores']], [__('− ISR retenido de enero a la fecha'), $i['retenido']]],
                    '626' => [[__('Ingresos cobrados del mes'), $i['ingresos']], [__('Tasa'), $i['tasa'] === null ? null : $i['tasa'].'%'],
                        [__('ISR del mes'), $i['causado']], [__('− ISR retenido por personas morales'), $i['retenido']]],
                    '606' => [[__('Ingresos cobrados del mes'), $i['ingresos']], [$i['ciega'] ? __('− Deducción ciega (35%)') : __('− Gastos pagados del mes'), $i['deducciones']],
                        [__('= Base'), $i['base']], [__('ISR según tarifa mensual'), $i['causado']], [__('− ISR retenido'), $i['retenido']]],
                };
                if (! empty($i['otros_ingresos'])) {
                    array_splice($renglones, 1, 0, [[__('Incluye otros ingresos (productos financieros y otros productos)'), $i['otros_ingresos']]]);
                }
            @endphp
            <table class="w-full text-sm">
                @foreach($renglones as [$etiqueta, $valor])
                    <tr><td class="py-1 text-gray-700">{{ $etiqueta }}</td><td class="py-1 pl-3 text-right whitespace-nowrap">{{ is_string($valor) ? $valor : $pesos($valor) }}</td></tr>
                @endforeach
                <tr class="border-t-2 border-gray-300 font-bold"><td class="py-2">{{ __('ISR a cargo') }}</td><td class="py-2 pl-3 text-right">{{ $pesos($i['a_cargo']) }}</td></tr>
            </table>
        @endif
    </div>

    {{-- IVA --}}
    <div class="bg-white border border-gray-200 rounded-xl p-4 self-start">
        <h3 class="font-semibold text-gray-900 mb-3">{{ __('IVA del mes') }}</h3>
        <table class="w-full text-sm">
            <tr><td class="py-1 text-gray-700">{{ __('Actos cobrados al 16%') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($v['actos16']) }}</td></tr>
            @if($v['actos8'])<tr><td class="py-1 text-gray-700">{{ __('Actos cobrados al 8%') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($v['actos8']) }}</td></tr>@endif
            <tr><td class="py-1 text-gray-700">{{ __('Actos cobrados al 0%') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($v['actos0']) }}</td></tr>
            <tr><td class="py-1 text-gray-700">{{ __('Actos exentos') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($v['actos_exentos']) }}</td></tr>
            <tr class="border-t border-gray-100"><td class="py-1 text-gray-700">{{ __('IVA cobrado') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($v['cobrado']) }}</td></tr>
            <tr><td class="py-1 text-gray-700">{{ __('− IVA que le retuvieron') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($v['retenido']) }}</td></tr>
            @if($v['factor'] !== null || $v['solo_gravados'] || $v['solo_exentos'])
                <tr><td class="py-1 text-gray-500 pl-3">{{ __('IVA pagado en gastos e inversiones') }}</td><td class="py-1 pl-3 text-right text-gray-500">{{ $pesos($v['pagado']) }}</td></tr>
                @if($v['solo_gravados'])<tr><td class="py-1 text-gray-500 pl-3">{{ __('De gastos sólo para actos gravados (completo)') }}</td><td class="py-1 pl-3 text-right text-gray-500">{{ $pesos($v['solo_gravados']) }}</td></tr>@endif
                @if($v['solo_exentos'])<tr><td class="py-1 text-gray-500 pl-3">{{ __('De gastos sólo para actos exentos (no se acredita)') }}</td><td class="py-1 pl-3 text-right text-gray-500">{{ $pesos($v['solo_exentos']) }}</td></tr>@endif
                @if($v['factor'] !== null)<tr><td class="py-1 text-gray-500 pl-3">{{ $v['solo_gravados'] || $v['solo_exentos'] ? __('× Proporción acreditable (al resto)') : __('× Proporción acreditable') }}</td><td class="py-1 pl-3 text-right text-gray-500">{{ number_format($v['factor'], 4) }}</td></tr>@endif
            @endif
            <tr><td class="py-1 text-gray-700">{{ __('− IVA acreditable pagado') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($v['acreditable']) }}</td></tr>
            @if($v['reintegro_5a'])<tr><td class="py-1 text-gray-700">{{ __('+ Reintegro por ajuste de inversiones (art. 5-A)') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($v['reintegro_5a']) }}</td></tr>@endif
            @if($v['incremento_5a'])<tr><td class="py-1 text-gray-700">{{ __('− Acreditamiento adicional de inversiones (art. 5-A)') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($v['incremento_5a']) }}</td></tr>@endif
            <tr><td class="py-1 text-gray-700">{{ __('− Saldo a favor de meses anteriores') }} <span class="text-xs text-gray-400">({{ $pesos($v['saldo_anterior']) }})</span></td><td class="py-1 pl-3 text-right">{{ $pesos($v['acredita_saldo']) }}</td></tr>
            <tr class="border-t-2 border-gray-300 font-bold">
                <td class="py-2">{{ $v['a_favor'] ? __('IVA a favor') : __('IVA a cargo') }}</td><td class="py-2 pl-3 text-right">{{ $pesos($v['a_favor'] ?: $v['a_cargo']) }}</td>
            </tr>
        </table>
        @if($v['detalle_5a'])
            <details class="mt-3 text-xs">
                <summary class="cursor-pointer text-indigo-600">{{ __('Detalle del ajuste del art. 5-A') }}</summary>
                <p class="text-gray-500 mt-1">{{ __('IVA de la inversión × tasa máxima ÷ 12 × (proporción del mes en que se acreditó − la de este mes) × actualización. Positivo se reintegra; negativo se puede acreditar.') }}</p>
                <table class="w-full mt-2">
                    <thead class="text-gray-500"><tr><th class="text-left py-1">{{ __('Inversión') }}</th><th class="text-right py-1">{{ __('IVA') }}</th><th class="text-right py-1">{{ __('Tasa') }}</th>
                        <th class="text-right py-1">{{ __('Proporción') }}</th><th class="text-right py-1">{{ __('Actualización') }}</th><th class="text-right py-1">{{ __('Ajuste') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($v['detalle_5a'] as $x)
                            <tr><td class="py-1 pr-2">{{ $x['activo'] }} <span class="text-gray-400">({{ __('acreditado en :m', ['m' => $x['acreditado']]) }})</span></td>
                                <td class="py-1 text-right">{{ $pesos($x['iva']) }}</td><td class="py-1 text-right">{{ $x['tasa'] + 0 }}%</td>
                                <td class="py-1 text-right whitespace-nowrap">{{ number_format($x['proporcion_entonces'], 4) }} → {{ number_format($x['proporcion_mes'], 4) }}</td>
                                <td class="py-1 text-right">{{ number_format($x['factor'], 4) }}</td><td class="py-1 text-right">{{ number_format($x['monto'], 2) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        @endif
    </div>

    <div class="space-y-4">
        {{-- Retenciones a enterar --}}
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <h3 class="font-semibold text-gray-900">{{ __('Retenciones a enterar') }}</h3>
            <p class="text-xs text-gray-500 mb-2">{{ __('Lo que el contribuyente retuvo al pagar sueldos, honorarios, arrendamiento o fletes.') }}</p>
            <table class="w-full text-sm">
                <tr><td class="py-1 text-gray-700">{{ __('ISR retenido por sueldos') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($hoja['retenciones']['isr_salarios']) }}</td></tr>
                <tr><td class="py-1 text-gray-700">{{ __('ISR retenido a terceros') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($hoja['retenciones']['isr']) }}</td></tr>
                <tr><td class="py-1 text-gray-700">{{ __('IVA retenido') }}</td><td class="py-1 pl-3 text-right">{{ $pesos($hoja['retenciones']['iva']) }}</td></tr>
            </table>
        </div>

        {{-- Datos fiscales --}}
        <form method="POST" action="{{ route('despacho.impuestos.parametros', $c->id) }}" class="bg-white border border-gray-200 rounded-xl p-4 space-y-2 print:hidden">@csrf
            <input type="hidden" name="ejercicio" value="{{ $ejercicio }}">
            <h3 class="font-semibold text-gray-900">{{ __('Datos fiscales de :a', ['a' => $ejercicio]) }}</h3>
            <label class="block text-xs text-gray-600">{{ __('Régimen') }}
                <select name="regimen_fiscal" class="{{ $input }} block w-full mt-0.5">
                    <option value="">{{ __('Otro') }}</option>
                    @foreach(\App\Support\Contable\PapelTrabajo::REGIMENES as $clave => $nombre)
                        <option value="{{ $clave }}" @selected($c->regimen_fiscal === $clave)>{{ $clave }} {{ __($nombre) }}</option>
                    @endforeach
                    @if($c->regimen_fiscal && ! isset(\App\Support\Contable\PapelTrabajo::REGIMENES[$c->regimen_fiscal]))<option value="{{ $c->regimen_fiscal }}" selected>{{ $c->regimen_fiscal }}</option>@endif
                </select>
            </label>
            @if(strlen($c->rfc) === 12)
                <label class="block text-xs text-gray-600">{{ __('Coeficiente de utilidad') }}
                    <input type="number" name="coeficiente" step="0.0001" min="0" max="1" value="{{ $parametros['coeficiente'] }}" class="{{ $input }} block w-full mt-0.5" placeholder="0.0000">
                </label>
            @endif
            <label class="block text-xs text-gray-600">{{ __('Pérdidas fiscales por amortizar') }}
                <input type="number" name="perdidas" step="1" min="0" value="{{ $parametros['perdidas'] ?: '' }}" class="{{ $input }} block w-full mt-0.5" placeholder="0">
            </label>
            <label class="block text-xs text-gray-600">{{ __('Saldo a favor de IVA al 1 de enero') }}
                <input type="number" name="saldo_iva" step="1" min="0" value="{{ $parametros['saldo_iva'] ?: '' }}" class="{{ $input }} block w-full mt-0.5" placeholder="0">
            </label>
            <div class="grid grid-cols-3 gap-2">
                <label class="col-span-2 block text-xs text-gray-600">{{ __('PTU pagada sin recibo de nómina') }}
                    <input type="number" name="ptu_otra" step="1" min="0" value="{{ $parametros['ptu_otra'] ?: '' }}" class="{{ $input }} block w-full mt-0.5" placeholder="0">
                </label>
                <label class="block text-xs text-gray-600">{{ __('Mes') }}
                    <select name="ptu_otra_mes" class="{{ $input }} block w-full mt-0.5">
                        @for($m = 1; $m <= 12; $m++)<option value="{{ $m }}" @selected($parametros['ptu_otra_mes'] === $m)>{{ __($nombresMes[$m]) }}</option>@endfor
                    </select>
                </label>
            </div>
            <label class="block text-xs text-gray-600">{{ __('Proporción de IVA fija (art. 5-B, opcional)') }}
                <input type="number" name="factor_iva" step="0.0001" min="0" max="1" value="{{ $parametros['factor_iva'] }}" class="{{ $input }} block w-full mt-0.5" placeholder="{{ __('Se calcula cada mes') }}">
            </label>
            @if($c->regimen_fiscal === '606')
                <label class="flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" name="deduccion_ciega" value="1" @checked($parametros['deduccion_ciega'])> {{ __('Deducción ciega del 35%') }}</label>
            @else
                <input type="hidden" name="deduccion_ciega" value="{{ $parametros['deduccion_ciega'] ? 1 : 0 }}">
            @endif
            <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Guardar') }}</button>
        </form>
    </div>
</div>

{{-- Cuotas patronales e impuesto sobre nóminas del mes: no vienen en los recibos --}}
@php
    $mesCuotas = sprintf('%04d-%02d', $ejercicio, $mesImp);
    $valorCuota = fn (string $k) => old($k, $cuota?->{$k} ?? $sugerenciaCuotas[$k] ?? null);
@endphp
<div class="bg-white border border-gray-200 rounded-xl p-4 mb-6 print:hidden">
    <div class="flex flex-wrap items-start justify-between gap-2 mb-3">
        <div>
            <h3 class="font-semibold text-gray-900">{{ __('Cuotas patronales e impuesto sobre nóminas de :mes', ['mes' => $tituloImp]) }}</h3>
            <p class="text-xs text-gray-500 max-w-3xl">{{ __('Del resumen de liquidación del SUA y de la declaración estatal. Se hace la póliza de provisión al cierre del mes y, con la fecha de pago, la póliza de pago contra bancos. Las cuotas de SAR e INFONAVIT son bimestrales: captúralas en el mes en que se pagan.') }}</p>
        </div>
        @if($cuota)
            <div class="text-xs text-gray-600 text-right">
                @foreach(array_filter([$cuota->poliza, $cuota->polizaPago]) as $p)
                    <div>{{ __('Póliza :t :n', ['t' => $p->nombreTipo(), 'n' => $p->numero]) }}</div>
                @endforeach
            </div>
        @endif
    </div>
    @error('cuotas')<div class="mb-2 px-3 py-2 text-sm text-red-700 bg-red-50 border border-red-200 rounded-lg">{{ $message }}</div>@enderror
    <form method="POST" action="{{ route('despacho.cuotas.store', $c->id) }}" class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">@csrf
        <input type="hidden" name="mes" value="{{ $mesCuotas }}">
        @foreach([
            'imss' => __('IMSS patronal (sin retiro ni cesantía)'), 'rcv' => __('Retiro, cesantía y vejez patronal'),
            'infonavit' => __('INFONAVIT patronal (5%)'), 'isn_base' => __('Base del impuesto sobre nóminas'),
            'isn_tasa' => __('Tasa del impuesto sobre nóminas (%)'), 'cuota_obrera' => __('IMSS retenido a los trabajadores'),
            'credito_infonavit' => __('Crédito INFONAVIT retenido'),
        ] as $campo => $etiqueta)
            <label class="block text-xs text-gray-600">{{ $etiqueta }}
                <input type="number" name="{{ $campo }}" step="{{ $campo === 'isn_tasa' ? '0.001' : '0.01' }}" min="0" value="{{ $valorCuota($campo) ?: '' }}" class="{{ $input }} block w-full mt-0.5" placeholder="0">
            </label>
        @endforeach
        <label class="block text-xs text-gray-600">{{ __('Fecha de pago') }}
            <input type="date" name="fecha_pago" value="{{ old('fecha_pago', $cuota?->fecha_pago?->toDateString()) }}" class="{{ $input }} block w-full mt-0.5">
        </label>
        <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap items-center gap-3">
            <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ $cuota ? __('Guardar y rehacer pólizas') : __('Guardar y hacer pólizas') }}</button>
            @if($cuota)
                <span class="text-sm text-gray-600">{{ __('Impuesto sobre nóminas: :m', ['m' => '$'.number_format($cuota->isn, 2)]) }}</span>
            @endif
            <span class="text-xs text-gray-400">{{ __('La base y lo retenido se llenan con los recibos de nómina del mes.') }}</span>
        </div>
    </form>
    @if($cuota)
        <form method="POST" action="{{ route('despacho.cuotas.destroy', $c->id) }}" class="mt-2" onsubmit="return confirm({{ Js::from(__('¿Borrar las cuotas del mes y sus pólizas?')) }})">@csrf @method('DELETE')
            <input type="hidden" name="mes" value="{{ $mesCuotas }}">
            <button class="text-xs text-red-600 hover:underline">{{ __('Borrar las cuotas del mes') }}</button>
        </form>
    @endif
</div>

{{-- El año, mes por mes --}}
<h3 class="font-semibold text-gray-900 mb-2">{{ __('Ejercicio :a, de enero a :mes', ['a' => $ejercicio, 'mes' => __($nombresMes[$mesImp])]) }}</h3>
<div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
            <tr>
                <th class="text-left px-3 py-2">{{ __('Mes') }}</th><th class="text-right px-3 py-2">{{ __('Ingresos para ISR') }}</th>
                <th class="text-right px-3 py-2">{{ __('Base') }}</th><th class="text-right px-3 py-2">{{ __('ISR a cargo') }}</th>
                <th class="text-right px-3 py-2">{{ __('IVA cobrado') }}</th><th class="text-right px-3 py-2">{{ __('IVA acreditable') }}</th>
                <th class="text-right px-3 py-2">{{ __('IVA a cargo') }}</th><th class="text-right px-3 py-2">{{ __('IVA a favor') }}</th>
                <th class="text-right px-3 py-2">{{ __('Retenciones') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @foreach($hojas as $h)
                <tr class="{{ $h['mes'] === $mesImp ? 'font-semibold' : '' }}">
                    <td class="px-3 py-1.5"><a href="{{ route('despacho.show', [$c->id, 'ver' => 'impuestos', 'mes' => sprintf('%04d-%02d', $ejercicio, $h['mes'])]) }}" class="text-indigo-600 hover:underline">{{ __($nombresMes[$h['mes']]) }}</a></td>
                    <td class="px-3 py-1.5 text-right">{{ $pesos($h['isr']['ingresos'] ?? null) }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $pesos($h['isr']['base'] ?? null) }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $pesos($h['isr']['a_cargo']) }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $pesos($h['iva']['cobrado']) }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $pesos($h['iva']['acreditable']) }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $pesos($h['iva']['a_cargo']) }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $h['iva']['a_favor'] ? $pesos($h['iva']['a_favor']) : '' }}</td>
                    <td class="px-3 py-1.5 text-right">{{ $pesos($h['retenciones']['isr'] + $h['retenciones']['iva'] + $h['retenciones']['isr_salarios']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
