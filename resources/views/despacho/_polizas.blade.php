{{-- Pólizas del mes, con lo que se descarga para CONTPAQi y Excel. --}}
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <p class="text-sm text-gray-500">{{ __('Pólizas de :mes.', ['mes' => $tituloMes]) }}</p>
    @if($polizas->total())
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('despacho.exportar.contpaqi', [$c->id, 'mes' => $mes]) }}" class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700"
               title="{{ __('Archivo de texto para Pólizas → Cargar pólizas en CONTPAQi Contabilidad. Las cuentas tienen que existir con el mismo código.') }}">{{ __('Descargar para CONTPAQi') }}</a>
            <a href="{{ route('despacho.exportar.polizas', [$c->id, 'mes' => $mes]) }}" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Excel') }}</a>
        </div>
    @endif
</div>

@forelse($polizas as $p)
    <div id="poliza-{{ $p->id }}" class="bg-white border border-gray-200 rounded-xl mb-3 overflow-x-auto">
        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2 bg-gray-50 border-b border-gray-200">
            <div class="text-sm">
                <span class="font-semibold text-gray-900">{{ $p->nombreTipo() }} {{ $p->numero }}</span>
                <span class="text-gray-500">· {{ $p->fecha->format('d/m/Y') }} · {{ $p->concepto }}</span>
            </div>
            <form method="POST" action="{{ route('despacho.polizas.destroy', [$c->id, $p->id]) }}" onsubmit="return confirm({{ Js::from(__('¿Borrar esta póliza? Su CFDI vuelve a pendientes.')) }})">
                @csrf @method('DELETE')
                <button class="text-xs text-red-600 hover:underline">{{ __('Borrar') }}</button>
            </form>
        </div>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-gray-100">
                @foreach($p->movimientos as $m)
                    <tr>
                        <td class="px-4 py-1.5 whitespace-nowrap text-gray-700 w-40">{{ $m->cuenta->codigo }}</td>
                        <td class="px-2 py-1.5 text-gray-700">{{ $m->cuenta->nombre }}</td>
                        <td class="px-4 py-1.5 text-right whitespace-nowrap w-32">{{ (float) $m->cargo ? $dinero($m->cargo) : '' }}</td>
                        <td class="px-4 py-1.5 text-right whitespace-nowrap w-32">{{ (float) $m->abono ? $dinero($m->abono) : '' }}</td>
                    </tr>
                @endforeach
                <tr class="font-semibold">
                    <td colspan="2" class="px-4 py-1.5 text-xs text-gray-500">{{ $p->movimientos->first()?->uuid }}</td>
                    <td class="px-4 py-1.5 text-right">{{ $dinero($p->movimientos->sum('cargo')) }}</td>
                    <td class="px-4 py-1.5 text-right">{{ $dinero($p->movimientos->sum('abono')) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
@empty
    <div class="bg-white border border-gray-200 rounded-xl p-8 text-center text-sm text-gray-500">{{ __('No hay pólizas en :mes.', ['mes' => $tituloMes]) }}</div>
@endforelse
<div class="mt-4">{{ $polizas->links() }}</div>
