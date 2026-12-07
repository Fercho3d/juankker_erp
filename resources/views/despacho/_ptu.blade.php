{{-- PTU del ejercicio elegido arriba: renta gravable, 10% y reparto por trabajador. --}}
@php
    $dinero = fn ($n) => $n === null ? '—' : '$'.number_format((float) $n, 2);
    $limite = \Illuminate\Support\Carbon::parse($ptu['limite']);
    $motivos = ['excluido' => __('No participa (director, administrador o gerente general)'), 'eventual' => __('Eventual con menos de 60 días')];
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h2 class="font-semibold text-gray-900">{{ __('PTU del ejercicio :a', ['a' => $ejercicio]) }}</h2>
        <p class="text-xs text-gray-500 max-w-3xl">{{ __('10% de la renta gravable, mitad por días trabajados y mitad por sueldos, con los recibos de nómina del año. Se paga a más tardar el :f. La que se pague se resta en los pagos provisionales de ese año (en personas morales del régimen general, por octavos de mayo a diciembre).', ['f' => $limite->format('d/m/Y')]) }}</p>
    </div>
    <button type="button" onclick="window.print()" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400 print:hidden">{{ __('Imprimir') }}</button>
</div>

<form method="POST" action="{{ route('despacho.ptu', $c->id) }}" id="form-ptu">@csrf
    <input type="hidden" name="ejercicio" value="{{ $ejercicio }}">
    <div class="grid lg:grid-cols-3 gap-4 mb-6">
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <table class="w-full text-sm">
                <tr><td class="py-1 text-gray-700">{{ __('Renta gravable') }}
                    <div class="text-xs text-gray-400">{{ $ptu['capturada'] ? __('De la declaración anual') : ($ptu['estimada'] !== null ? __('Estimada con el papel de trabajo') : __('Captúrala de la declaración anual')) }}</div></td>
                    <td class="py-1 pl-3 text-right">{{ $dinero($ptu['renta_gravable']) }}</td></tr>
                <tr><td class="py-1 text-gray-700">{{ __('PTU (10%)') }}</td><td class="py-1 pl-3 text-right">{{ $dinero($ptu['ptu']) }}</td></tr>
                @if($ptu['por_tope'] > 0)
                    <tr><td class="py-1 text-gray-700">{{ __('− No se reparte por el tope de tres meses') }}</td><td class="py-1 pl-3 text-right">{{ $dinero($ptu['por_tope']) }}</td></tr>
                @endif
                <tr class="border-t-2 border-gray-300 font-bold"><td class="py-2">{{ __('A pagar a los trabajadores') }}</td><td class="py-2 pl-3 text-right">{{ $dinero($ptu['a_pagar']) }}</td></tr>
            </table>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-4 space-y-2 print:hidden">
            <label class="block text-xs text-gray-600">{{ __('Renta gravable de la declaración anual') }}
                <input type="number" name="renta_gravable" step="0.01" value="{{ $ptu['capturada'] ? $ptu['renta_gravable'] : '' }}" class="{{ $input }} block w-full mt-0.5"
                    placeholder="{{ $ptu['estimada'] !== null ? number_format($ptu['estimada'], 2, '.', '') : __('De la declaración anual') }}">
            </label>
            <p class="text-xs text-gray-500">{{ __('Vacía, se usa la estimada (612 y RESICO de personas morales). En el régimen general de personas morales sale de la declaración anual.') }}</p>
            <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Guardar y recalcular') }}</button>
        </div>
        <div class="text-xs text-gray-500 space-y-2">
            <p>{{ __('El tope es de tres meses de salario (sueldo pagado entre días pagados, por 90). Si el promedio de PTU que el trabajador recibió en los últimos tres años es mayor, ese es su tope: ajústalo al pagar.') }}</p>
            <p>{{ __('Los trabajadores de confianza tienen otro tope (el salario del trabajador sindicalizado o de base de más salario, más 20%): revísalo si aplica.') }}</p>
        </div>
    </div>

    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
        @if(empty($ptu['trabajadores']))
            <p class="p-6 text-sm text-gray-500 text-center">{{ __('No hay recibos de nómina de sueldos de :a.', ['a' => $ejercicio]) }}</p>
        @else
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-3 py-2">{{ __('Trabajador') }}</th><th class="text-right px-3 py-2">{{ __('Días') }}</th>
                        <th class="text-right px-3 py-2">{{ __('Sueldos') }}</th><th class="text-right px-3 py-2">{{ __('Por días') }}</th>
                        <th class="text-right px-3 py-2">{{ __('Por sueldos') }}</th><th class="text-right px-3 py-2">{{ __('Tope') }}</th>
                        <th class="text-right px-3 py-2">{{ __('A pagar') }}</th><th class="text-center px-3 py-2 print:hidden">{{ __('No participa') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($ptu['trabajadores'] as $t)
                        <tr class="{{ $t['motivo'] ? 'text-gray-400' : '' }}">
                            <td class="px-3 py-2"><div class="{{ $t['motivo'] ? '' : 'text-gray-900' }}">{{ $t['nombre'] ?: $t['rfc'] }}</div>
                                <div class="text-xs text-gray-500">{{ $t['rfc'] }}@if($t['motivo']) · {{ $motivos[$t['motivo']] }}@endif</div></td>
                            <td class="px-3 py-2 text-right">{{ $t['dias'] + 0 }}</td>
                            <td class="px-3 py-2 text-right">{{ $dinero($t['sueldo']) }}</td>
                            <td class="px-3 py-2 text-right">{{ $dinero($t['por_dias']) }}</td>
                            <td class="px-3 py-2 text-right">{{ $dinero($t['por_sueldo']) }}</td>
                            <td class="px-3 py-2 text-right">{{ $dinero($t['tope']) }}</td>
                            <td class="px-3 py-2 text-right font-semibold">{{ $dinero($t['a_pagar']) }}</td>
                            <td class="px-3 py-2 text-center print:hidden">
                                @if($t['motivo'] !== 'eventual')
                                    <input type="checkbox" name="excluidos[]" value="{{ $t['rfc'] }}" @checked($t['motivo'] === 'excluido') onchange="this.form.submit()" title="{{ __('Director, administrador o gerente general') }}">
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</form>
