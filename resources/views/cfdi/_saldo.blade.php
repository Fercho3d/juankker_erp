{{-- Saldo de timbres de la empresa, o por qué no puede timbrar. --}}
@if($cuenta)
    <div class="flex flex-wrap items-center gap-x-6 gap-y-1 px-4 py-3 mb-5 text-sm rounded-xl border {{ $bloqueo ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-gray-200 bg-white text-gray-700' }}">
        <span>{{ __('Timbres: quedan :n de :total', ['n' => number_format($cuenta->timbresRestantes()), 'total' => number_format($cuenta->timbres_contratados)]) }}</span>
        <span>{{ __('Vigencia: :fecha', ['fecha' => $cuenta->vigencia_hasta?->format('d/m/Y') ?? '—']) }}</span>
        <span>{{ __('RFC emisor: :rfc', ['rfc' => $cuenta->rfc]) }}</span>
        @if($cuenta->ambiente === 'pruebas')<span class="font-semibold">{{ __('Ambiente de pruebas: sin validez fiscal') }}</span>@endif
        @if($bloqueo)<span class="font-semibold">{{ $bloqueo }}</span>@endif
    </div>
@else
    <div class="px-4 py-3 mb-5 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl">{{ $bloqueo }}</div>
@endif
