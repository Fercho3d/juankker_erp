{{-- Balance general ($b de Estados::balance); lo usan Reportes y el portal del cliente. --}}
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
