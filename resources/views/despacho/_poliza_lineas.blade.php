{{-- Renglones de una póliza, con totales. --}}
<div class="overflow-x-auto border border-gray-100 rounded-lg">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
            <tr><th class="text-left px-3 py-1.5">{{ __('Cuenta') }}</th><th class="text-right px-3 py-1.5">{{ __('Cargo') }}</th><th class="text-right px-3 py-1.5">{{ __('Abono') }}</th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @foreach($p->movimientos as $mov)
                <tr>
                    <td class="px-3 py-1">{{ $mov->cuenta->codigo }} <span class="text-gray-600">{{ $mov->cuenta->nombre }}</span></td>
                    <td class="px-3 py-1 text-right whitespace-nowrap">{{ $mov->cargo > 0 ? $dinero($mov->cargo) : '' }}</td>
                    <td class="px-3 py-1 text-right whitespace-nowrap">{{ $mov->abono > 0 ? $dinero($mov->abono) : '' }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot class="font-semibold border-t border-gray-200">
            <tr><td class="px-3 py-1">{{ __('Total') }}</td><td class="px-3 py-1 text-right">{{ $dinero($p->movimientos->sum('cargo')) }}</td><td class="px-3 py-1 text-right">{{ $dinero($p->movimientos->sum('abono')) }}</td></tr>
        </tfoot>
    </table>
</div>
