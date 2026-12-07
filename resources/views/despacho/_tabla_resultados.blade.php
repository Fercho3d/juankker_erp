{{-- Estado de resultados ($r de Estados::resultados); lo usan Reportes y el portal del cliente. --}}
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
