@php($e = ['timbrada' => [__('Vigente'), 'text-emerald-700 bg-emerald-50 border-emerald-200'], 'cancelada' => [__('Cancelada'), 'text-rose-700 bg-rose-50 border-rose-200'],
    'cancelacion_pendiente' => [__('Cancelación pendiente'), 'text-amber-700 bg-amber-50 border-amber-200']][$estatus] ?? [$estatus, 'text-gray-600 bg-gray-50 border-gray-200'])
<span class="inline-block px-2 py-0.5 text-xs font-semibold rounded-full border {{ $e[1] }}">{{ $e[0] }}</span>
