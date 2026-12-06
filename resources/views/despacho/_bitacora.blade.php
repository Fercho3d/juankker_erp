{{-- Quién hizo qué en la contabilidad de este contribuyente, en el mes elegido arriba. --}}
<div class="mb-3">
    <h2 class="font-semibold text-gray-900">{{ __('Bitácora de :mes', ['mes' => __($nombresMes[min($periodo, 12)]).' '.$ejercicio]) }}</h2>
    <p class="text-xs text-gray-500">{{ __('Cada cambio que hizo alguien del despacho: XML subidos, pólizas hechas o borradas, cuentas, bancos, cierres y datos fiscales.') }}</p>
</div>
<div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
            <tr><th class="text-left px-3 py-2">{{ __('Fecha') }}</th><th class="text-left px-3 py-2">{{ __('Usuario') }}</th>
                <th class="text-left px-3 py-2">{{ __('Acción') }}</th><th class="text-left px-3 py-2">{{ __('Detalle') }}</th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($bitacora as $b)
                <tr>
                    <td class="px-3 py-1.5 whitespace-nowrap text-gray-600">{{ $b->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                    <td class="px-3 py-1.5 whitespace-nowrap">{{ $b->user?->name ?? '—' }}</td>
                    <td class="px-3 py-1.5 whitespace-nowrap font-medium text-gray-800">{{ $b->nombreAccion() }}</td>
                    <td class="px-3 py-1.5 text-gray-600">{{ $b->detalle }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-3 py-6 text-center text-gray-500">{{ __('Nadie hizo cambios en este mes.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-3">{{ $bitacora->links() }}</div>
