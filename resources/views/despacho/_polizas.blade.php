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
                        <td class="hidden sm:table-cell px-4 py-1.5 whitespace-nowrap text-gray-700 w-40">{{ $m->cuenta->codigo }}</td>
                        <td class="pl-3 pr-1 sm:px-2 py-1.5 text-gray-700"><span class="sm:hidden block text-xs text-gray-500">{{ $m->cuenta->codigo }}</span>{{ $m->cuenta->nombre }}
                            @if(\App\Http\Controllers\DespachoCentrosController::deResultados($m) && ($centros->isNotEmpty() || $m->centro))
                                <form method="POST" action="{{ route('despacho.movimientos.centro', [$c->id, $m->id]) }}" class="inline print:hidden">@csrf
                                    <select name="centro_costo_id" onchange="this.form.submit()" title="{{ __('Centro de costo') }}"
                                            class="ml-2 text-xs border border-gray-200 rounded-md py-0.5 pl-1.5 pr-6 {{ $m->centro ? 'text-indigo-700 bg-indigo-50' : 'text-gray-500 bg-white' }}">
                                        <option value="">{{ __('Sin centro de costo') }}</option>
                                        @if($m->centro && ! $m->centro->activo)<option value="{{ $m->centro->id }}" selected disabled>{{ $m->centro->etiqueta() }}</option>@endif
                                        @foreach($centros as $centro)<option value="{{ $centro->id }}" @selected($m->centro_costo_id === $centro->id)>{{ $centro->etiqueta() }}</option>@endforeach
                                    </select>
                                </form>
                            @endif
                        </td>
                        <td class="px-2 sm:px-4 py-1.5 text-right whitespace-nowrap sm:w-32">{{ (float) $m->cargo ? $dinero($m->cargo) : '' }}</td>
                        <td class="pl-2 pr-3 sm:px-4 py-1.5 text-right whitespace-nowrap sm:w-32">{{ (float) $m->abono ? $dinero($m->abono) : '' }}</td>
                    </tr>
                @endforeach
                <tr class="font-semibold">
                    <td class="hidden sm:table-cell"></td>
                    <td class="pl-3 pr-1 sm:px-2 py-1.5 text-xs text-gray-500 break-all">{{ $p->movimientos->first()?->uuid }}</td>
                    <td class="px-2 sm:px-4 py-1.5 text-right whitespace-nowrap">{{ $dinero($p->movimientos->sum('cargo')) }}</td>
                    <td class="pl-2 pr-3 sm:px-4 py-1.5 text-right whitespace-nowrap">{{ $dinero($p->movimientos->sum('abono')) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
@empty
    <div class="bg-white border border-gray-200 rounded-xl p-8 text-center text-sm text-gray-500">{{ __('No hay pólizas en :mes.', ['mes' => $tituloMes]) }}</div>
@endforelse
<div class="mt-4">{{ $polizas->links() }}</div>
