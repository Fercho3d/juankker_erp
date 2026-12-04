{{-- Balanza de comprobación del mes. --}}
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <p class="text-sm text-gray-500">{{ __('Balanza de comprobación de :mes. Los saldos van con el signo de la naturaleza de cada cuenta.', ['mes' => $tituloMes]) }}</p>
    @if($cierre && $periodo !== 13)
        <a href="{{ route('despacho.show', [$c->id, 'ver' => 'balanza', 'mes' => $ejercicio.'-13']) }}" class="text-sm text-indigo-600 hover:underline">{{ __('Ver balanza de cierre :a', ['a' => $ejercicio]) }}</a>
    @elseif($periodo === 13)
        <a href="{{ route('despacho.show', [$c->id, 'ver' => 'balanza', 'mes' => $ejercicio.'-12']) }}" class="text-sm text-indigo-600 hover:underline">{{ __('Ver diciembre sin el cierre') }}</a>
    @endif
    @if($balanza->isNotEmpty())
        <a href="{{ route('despacho.exportar.balanza', [$c->id, 'mes' => $mes]) }}" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Excel') }}</a>
    @endif
</div>

<div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
    @if($balanza->isEmpty())
        <div class="p-8 text-center text-sm text-gray-500">{{ __('Sin movimientos hasta :mes.', ['mes' => $tituloMes]) }}</div>
    @else
        @php($mayores = $balanza->filter(fn ($r) => $r->cuenta->padre_id === null))
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="text-left px-3 py-2">{{ __('Cuenta') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Saldo inicial') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Cargos') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Abonos') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Saldo final') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($balanza as $r)
                    <tr class="{{ $r->cuenta->afectable ? '' : 'font-semibold' }}">
                        <td class="px-3 py-1.5" style="padding-left: {{ 0.75 + ($r->cuenta->nivel - 1) * 1.25 }}rem">{{ $r->cuenta->codigo }} <span class="text-gray-600 font-normal">{{ $r->cuenta->nombre }}</span></td>
                        <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $dinero($r->inicial) }}</td>
                        <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $dinero($r->cargos) }}</td>
                        <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $dinero($r->abonos) }}</td>
                        <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $dinero($r->final) }}</td>
                    </tr>
                @endforeach
                <tr class="font-bold bg-gray-50">
                    <td class="px-3 py-2">{{ __('Sumas') }}</td>
                    <td></td>
                    <td class="px-3 py-2 text-right">{{ $dinero($mayores->sum('cargos')) }}</td>
                    <td class="px-3 py-2 text-right">{{ $dinero($mayores->sum('abonos')) }}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>
    @endif
</div>
