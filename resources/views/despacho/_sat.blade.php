{{-- Contabilidad electrónica (Anexo 24, v1.3) y papel de trabajo de la DIOT del mes elegido arriba. --}}
@php
    $mesSat = sprintf('%04d-%02d', $ejercicio, min($periodo, 12));
    $selecto = $input.' w-full';
@endphp
<div class="grid lg:grid-cols-3 gap-4 mb-6">
    <form method="GET" action="{{ route('despacho.sat.catalogo', $c->id) }}" class="bg-white border border-gray-200 rounded-xl p-4 space-y-2">
        <input type="hidden" name="mes" value="{{ $mesSat }}">
        <div class="font-semibold text-gray-900 text-sm">{{ __('Catálogo de cuentas') }}</div>
        <p class="text-xs text-gray-500">{{ __('Se envía la primera vez y cada mes en que cambie el catálogo. Sale con el mes de :mes.', ['mes' => $tituloMes]) }}</p>
        @if($sinAgrupador)
            <p class="text-xs text-amber-700">{{ trans_choice('{1} 1 cuenta no tiene código agrupador: corrígela en el catálogo antes de enviarlo.|[2,*] :n cuentas no tienen código agrupador: corrígelas en el catálogo antes de enviarlo.', count($sinAgrupador), ['n' => count($sinAgrupador)]) }}</p>
        @endif
        <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Descargar XML') }}</button>
    </form>

    <form method="GET" action="{{ route('despacho.sat.balanza', $c->id) }}" class="bg-white border border-gray-200 rounded-xl p-4 space-y-2">
        <div class="font-semibold text-gray-900 text-sm">{{ __('Balanza de comprobación') }}</div>
        <div class="grid grid-cols-2 gap-2">
            <label class="text-xs text-gray-600">{{ __('Mes de :a', ['a' => $ejercicio]) }}
                <select name="mes" class="{{ $selecto }}">
                    @foreach($nombresMes as $n => $nombre)<option value="{{ sprintf('%04d-%02d', $ejercicio, $n) }}" @selected($n === $periodo)>{{ sprintf('%02d', $n) }} {{ __($nombre) }}</option>@endforeach
                </select>
            </label>
            <label class="text-xs text-gray-600">{{ __('Envío') }}
                <select name="envio" class="{{ $selecto }}" onchange="this.form.querySelector('[data-mod]').style.display = this.value === 'C' ? '' : 'none'">
                    <option value="N">{{ __('Normal') }}</option>
                    <option value="C">{{ __('Complementaria') }}</option>
                </select>
            </label>
        </div>
        <label data-mod style="display: none" class="block text-xs text-gray-600">{{ __('Fecha de la modificación') }}
            <input type="date" name="fecha_mod" class="{{ $selecto }}">
        </label>
        <p class="text-xs text-gray-500">{{ __('Mensual. La de cierre (mes 13) incluye la póliza de cierre del ejercicio.') }}</p>
        <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Descargar XML') }}</button>
    </form>

    <form method="GET" action="{{ route('despacho.sat.polizas', $c->id) }}" class="bg-white border border-gray-200 rounded-xl p-4 space-y-2">
        <input type="hidden" name="mes" value="{{ $mesSat }}">
        <div class="font-semibold text-gray-900 text-sm">{{ __('Pólizas de :mes', ['mes' => __($nombresMes[min($periodo, 12)]).' '.$ejercicio]) }}</div>
        <p class="text-xs text-gray-500">{{ __('Sólo cuando el SAT las pide: en una auditoría o para una devolución o compensación.') }}</p>
        <select name="solicitud" class="{{ $selecto }}">
            @foreach(\App\Support\Contable\ContabilidadElectronica::SOLICITUDES as $clave => $nombre)<option value="{{ $clave }}" @selected(old('solicitud') === $clave)>{{ $clave }} · {{ __($nombre) }}</option>@endforeach
        </select>
        <div class="grid grid-cols-2 gap-2">
            <input name="orden" value="{{ old('orden') }}" placeholder="{{ __('Núm. de orden (AF/FC)') }}" class="{{ $selecto }}">
            <input name="tramite" value="{{ old('tramite') }}" placeholder="{{ __('Núm. de trámite (DE/CO)') }}" class="{{ $selecto }}">
        </div>
        <div class="flex flex-wrap gap-2">
            <button name="archivo" value="PL" class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Pólizas') }}</button>
            <button name="archivo" value="XF" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Auxiliar de folios') }}</button>
            <button name="archivo" value="XC" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Auxiliar de cuentas') }}</button>
        </div>
    </form>
</div>
<a href="{{ route('despacho.descarga.index', $c->id) }}" class="flex items-center justify-between gap-3 bg-white border border-gray-200 rounded-xl p-4 mb-4 hover:border-indigo-300">
    <span>
        <span class="block font-semibold text-gray-900 text-sm">{{ __('Descarga masiva del SAT') }}</span>
        <span class="block text-xs text-gray-500">{{ $efirma ? __('e.firma guardada, vigente hasta :f.', ['f' => $efirma->vigencia?->format('d/m/Y')]) : __('Guarda su e.firma para bajar sus CFDI directo del SAT.') }}</span>
    </span>
    <span class="text-indigo-600 text-sm">→</span>
</a>
<p class="text-xs text-gray-500 mb-6">{{ __('Cada XML sale en un ZIP con el nombre que pide el SAT. Se envían sin sello: el portal de Contabilidad Electrónica los firma con la e.firma del contribuyente.') }}</p>

<div class="flex flex-wrap items-center justify-between gap-3 mb-3">
    <div>
        <h2 class="font-semibold text-gray-900">{{ __('DIOT de :mes', ['mes' => __($nombresMes[min($periodo, 12)]).' '.$ejercicio]) }}</h2>
        <p class="text-xs text-gray-500">{{ __('Lo pagado a cada proveedor en el mes, en pesos: facturas de contado, notas de crédito y complementos de pago contabilizados. Súbelo a la DIOT del SAT con el TXT (carga batch) y revisa ahí lo que marquen los avisos.') }}</p>
    </div>
    @if($diot->isNotEmpty())
        <div class="flex gap-2">
            @if($ejercicio >= \App\Support\Contable\Diot::TXT_DESDE)
                <a href="{{ route('despacho.sat.diot', [$c->id, 'mes' => $mesSat, 'formato' => 'txt']) }}" title="{{ __('Archivo de carga batch para la DIOT del SAT (layout 2025, 54 campos).') }}"
                   class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('TXT para el SAT') }}</a>
            @endif
            <a href="{{ route('despacho.sat.diot', [$c->id, 'mes' => $mesSat]) }}" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Excel') }}</a>
        </div>
    @endif
</div>
@foreach($diotAvisos as $aviso)
    <div class="mb-2 px-3 py-2 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">{{ $aviso }}</div>
@endforeach
<div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
    @if($periodo > 12)
        <div class="p-8 text-center text-sm text-gray-500">{{ __('La DIOT es mensual: elige un mes de enero a diciembre.') }}</div>
    @elseif($diot->isEmpty())
        <div class="p-8 text-center text-sm text-gray-500">{{ __('No hay pagos a proveedores contabilizados en :mes.', ['mes' => $tituloMes]) }}</div>
    @else
        @php($tot = \App\Support\Contable\Diot::totales($diot))
        @php($pesos = fn ($n) => $n ? number_format($n) : '')
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="text-left px-3 py-2">{{ __('Proveedor') }}</th>
                    <th class="text-left px-3 py-2" title="{{ __('Tipo de tercero / tipo de operación') }}">{{ __('Tipo') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Base 16%') }}</th>
                    <th class="text-right px-3 py-2">{{ __('IVA 16%') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Base 8%') }}</th>
                    <th class="text-right px-3 py-2">{{ __('IVA 8%') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Base 0%') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Exento') }}</th>
                    <th class="text-right px-3 py-2">{{ __('No objeto') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Devoluciones') }}</th>
                    <th class="text-right px-3 py-2">{{ __('IVA retenido') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($diot as $r)
                    <tr>
                        <td class="px-3 py-1.5">{{ $r['rfc'] }} <span class="block text-xs text-gray-500">{{ $r['nombre'] }}</span></td>
                        <td class="px-3 py-1.5 whitespace-nowrap">{{ $r['tercero'] }} / {{ $r['operacion'] }}</td>
                        @foreach(['base16', 'iva16', 'base8', 'iva8', 'base0', 'exento', 'no_objeto'] as $k)
                            <td class="px-3 py-1.5 text-right">{{ $pesos($r[$k]) }}</td>
                        @endforeach
                        <td class="px-3 py-1.5 text-right">{{ $pesos($r['dev_base']) }}</td>
                        <td class="px-3 py-1.5 text-right">{{ $pesos($r['iva_retenido']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="font-semibold border-t border-gray-200">
                <tr>
                    <td class="px-3 py-1.5" colspan="2">{{ __('Total') }}</td>
                    @foreach(['base16', 'iva16', 'base8', 'iva8', 'base0', 'exento', 'no_objeto', 'dev_base', 'iva_retenido'] as $k)
                        <td class="px-3 py-1.5 text-right">{{ $pesos($tot[$k]) }}</td>
                    @endforeach
                </tr>
            </tfoot>
        </table>
    @endif
</div>
<p class="text-xs text-gray-500 mt-2">{{ __('Tipo de tercero: 04 nacional, 05 extranjero, 15 global. Operación: 02 compra de bienes, 03 servicios profesionales, 06 arrendamiento, 85 otros, 87 global; sale de la cuenta del gasto (honorarios, arrendamiento, compras).') }}</p>
