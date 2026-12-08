{{-- Saldo de timbres de la empresa, o por qué no puede timbrar. --}}
@if($cuenta)
    <div class="flex flex-wrap items-center gap-x-6 gap-y-1 px-4 py-3 mb-5 text-sm rounded-xl border {{ $bloqueo ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-gray-200 bg-white text-gray-700' }}">
        <span>{{ __('Timbres: quedan :n de :total', ['n' => number_format($cuenta->timbresRestantes()), 'total' => number_format($cuenta->timbres_contratados)]) }}</span>
        <span>{{ __('Vigencia: :fecha', ['fecha' => $cuenta->vigencia_hasta?->format('d/m/Y') ?? '—']) }}</span>
        <span>{{ __('RFC emisor: :rfc', ['rfc' => $cuenta->rfc]) }}</span>
        @if($cuenta->ambiente === 'pruebas')<span class="font-semibold">{{ __('Ambiente de pruebas: sin validez fiscal') }}</span>@endif
        @if($bloqueo)<span class="font-semibold">{{ $bloqueo }}</span>@endif
    </div>
@elseif(($solicitud ?? null)?->pagada())
    <div class="px-4 py-3 mb-5 text-sm text-blue-800 bg-blue-50 border border-blue-200 rounded-xl">
        {{ __('Pagaste tu facturación el :fecha para el RFC :rfc. Tarda aproximadamente :n días hábiles; te avisaremos por correo cuando esté lista.', ['fecha' => $solicitud->pagada_at->format('d/m/Y'), 'rfc' => $solicitud->rfc, 'n' => config('services.pac.dias_activacion')]) }}
        <a href="{{ route('cfdi.activar') }}" class="font-semibold">{{ __('Corregir datos') }}</a>
    </div>
@else
    @php($paquete = \App\Support\Cobro\CobroStripe::montoPaquete())
    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 mb-5 rounded-xl border border-gray-200 bg-white">
        <div><b class="text-gray-900">{{ __('Activa tu facturación') }}</b>
            <p class="text-sm text-gray-500 m-0">{{ __('Paquete de :n timbres por $:p al año, IVA incluido. Damos de alta tu RFC en aproximadamente :d días hábiles.', ['n' => number_format($paquete['timbres']), 'p' => number_format($paquete['total'], 0), 'd' => config('services.pac.dias_activacion')]) }}</p></div>
        <a href="{{ route('cfdi.activar') }}" class="px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded-lg hover:bg-blue-700 no-underline">{{ ($solicitud ?? null) ? __('Completar pago') : __('Activar facturación') }}</a>
    </div>
@endif
