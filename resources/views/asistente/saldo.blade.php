@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="max-w-4xl mx-auto px-4 py-8 space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('Saldo de IA') }}</h1>
            <p class="text-sm text-gray-600 mt-1">{{ __('Cada respuesta del asistente y cada tarea con IA se descuenta según lo que trabajó. Primero se usa el cupo del mes de tu plan y después tu saldo recargado, que no vence.') }}</p>
        </div>
        <a href="{{ route('asistente.index') }}" class="px-3 py-2 rounded-xl border border-gray-300 text-sm">{{ __('Ir al asistente') }}</a>
    </div>

    @if (session('status'))
        <div class="rounded-xl bg-green-50 border border-green-200 text-green-800 text-sm px-4 py-3">{{ session('status') }}</div>
    @endif

    <div class="grid sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-2xl border border-gray-200 p-5">
            <div class="text-xs text-gray-500">{{ __('Cupo del mes que queda') }}</div>
            <div class="text-2xl font-bold text-gray-900 mt-1">${{ number_format(max(0, (float) $org->ia_cupo), 2) }}</div>
            <div class="text-xs text-gray-500 mt-1">{{ __('Tu plan incluye :m al mes', ['m' => '$'.number_format($cupoPlan, 2)]) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-5">
            <div class="text-xs text-gray-500">{{ __('Saldo recargado') }}</div>
            <div class="text-2xl font-bold {{ $org->ia_saldo < 0 ? 'text-red-600' : 'text-gray-900' }} mt-1">${{ number_format((float) $org->ia_saldo, 2) }}</div>
            <div class="text-xs text-gray-500 mt-1">{{ __('No vence') }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-5">
            <div class="text-xs text-gray-500">{{ __('Gastado este mes') }}</div>
            <div class="text-2xl font-bold text-gray-900 mt-1">${{ number_format((float) $gastoMes, 2) }}</div>
            <div class="text-xs text-gray-500 mt-1">{{ __('Pesos, IVA incluido') }}</div>
        </div>
    </div>

    @if ($puedeRecargar)
        <section class="bg-white rounded-2xl border border-gray-200 p-6 space-y-3">
            <h2 class="font-semibold text-gray-900">{{ __('Recargar saldo') }}</h2>
            @if ($stripe)
                <div class="flex flex-wrap gap-3">
                    @foreach ($paquetes as $p)
                        <form method="POST" action="{{ route('asistente.saldo.recargar') }}">
                            @csrf
                            <input type="hidden" name="monto" value="{{ $p }}">
                            <button class="px-5 py-3 rounded-xl border border-indigo-200 bg-indigo-50 text-indigo-700 font-semibold hover:bg-indigo-100">${{ number_format($p) }} <span class="text-xs font-normal">MXN</span></button>
                        </form>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500">{{ __('Pago único con tarjeta, IVA incluido. El saldo se suma en cuanto se confirma el pago.') }}</p>
            @else
                <p class="text-sm text-gray-600">{{ __('Las recargas en línea no están disponibles por ahora; escríbenos para recargar.') }}</p>
            @endif
        </section>
    @endif

    <section class="bg-white rounded-2xl border border-gray-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-left">
                <tr><th class="px-4 py-2">{{ __('Fecha') }}</th><th class="px-4 py-2">{{ __('Concepto') }}</th><th class="px-4 py-2">{{ __('Usuario') }}</th><th class="px-4 py-2 text-right">{{ __('Importe') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($movimientos as $mv)
                    <tr>
                        <td class="px-4 py-2 text-gray-500 whitespace-nowrap">{{ $mv->created_at->setTimezone('America/Mexico_City')->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-2">{{ match ($mv->tipo) {
                            'cupo' => __('Cupo del mes de tu plan'),
                            'recarga' => __('Recarga'),
                            'consumo' => ($mv->origen === 'tarea' ? __('Tarea con IA') : __('Asistente')).' · '.number_format($mv->tokens_entrada + $mv->tokens_cache + $mv->tokens_salida).' tokens',
                            default => __('Ajuste'),
                        } }}</td>
                        <td class="px-4 py-2 text-gray-500">{{ $mv->user->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-right font-medium {{ $mv->monto < 0 ? 'text-gray-700' : 'text-emerald-700' }}">{{ $mv->monto < 0 ? '−' : '+' }}${{ number_format(abs($mv->monto), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-500">{{ __('Todavía no hay movimientos.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    {{ $movimientos->links() }}
</div>
@endsection
