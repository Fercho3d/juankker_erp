@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="max-w-4xl mx-auto px-6 py-8">
    <a href="{{ route('cfdi.index') }}" class="text-sm text-gray-500 no-underline hover:underline">← {{ __('Facturación') }}</a>
    <div class="flex flex-wrap items-center justify-between gap-3 mt-2 mb-5">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('Factura :f', ['f' => $factura->serie.$factura->folio]) }} @include('cfdi._estatus', ['estatus' => $factura->estatus_cfdi])</h1>
        <div class="flex gap-2">
            <a href="{{ route('cfdi.descargar', [$factura, 'pdf']) }}" class="px-4 py-2 text-sm font-semibold rounded-lg bg-gray-900 text-white no-underline">PDF</a>
            <a href="{{ route('cfdi.descargar', [$factura, 'xml']) }}" class="px-4 py-2 text-sm font-semibold rounded-lg border border-gray-300 text-gray-800 bg-white no-underline">XML</a>
        </div>
    </div>
    @if(session('status'))<div class="px-4 py-3 mb-5 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="px-4 py-3 mb-5 text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl">{{ $errors->first() }}</div>@endif

    <div class="bg-white rounded-xl border border-gray-200 p-5 grid sm:grid-cols-2 gap-4 text-sm">
        <div><div class="text-gray-500">{{ __('Cliente') }}</div><b>{{ $factura->nombre_receptor }}</b><br>{{ $factura->rfc_receptor }} · {{ __('Régimen') }} {{ $factura->regimen_fiscal_receptor }} · CP {{ $factura->cp_receptor }}</div>
        <div><div class="text-gray-500">UUID</div><span class="font-mono break-all">{{ $factura->uuid }}</span><br>{{ __('Timbrada el :fecha', ['fecha' => $factura->fecha_timbrado?->format('d/m/Y H:i')]) }}</div>
        <div><div class="text-gray-500">{{ __('Pago') }}</div>{{ $factura->metodo_pago }} · {{ __('forma') }} {{ $factura->forma_pago }} · {{ __('uso') }} {{ $factura->uso_cfdi }}</div>
        <div><div class="text-gray-500">{{ __('Total') }}</div><b class="text-lg">${{ number_format((float) $factura->total, 2) }}</b>
            <span class="text-gray-500">({{ __('subtotal') }} ${{ number_format((float) $factura->subtotal, 2) }} + {{ __('IVA') }} ${{ number_format((float) $factura->iva_trasladado, 2) }})</span></div>
        @if($factura->sale_id)<div><div class="text-gray-500">{{ __('Venta') }}</div><a href="{{ route('sales.show', $factura->sale_id) }}">{{ __('Ver venta') }}</a></div>@endif
        @if($factura->cancelada_at || $factura->motivo_cancelacion)
            <div class="sm:col-span-2 text-rose-700">{{ __('Motivo de cancelación') }}: {{ $factura->motivo_cancelacion }} · {{ __($motivos[$factura->motivo_cancelacion] ?? '') }}
                @if($factura->folio_sustitucion) · {{ __('sustituida por') }} {{ $factura->folio_sustitucion }}@endif</div>
        @endif
    </div>

    @if($factura->estatus_cfdi === 'cancelacion_pendiente')
        <form method="POST" action="{{ route('cfdi.estatus', $factura) }}" class="mt-6 flex flex-wrap items-center gap-3">@csrf
            <span class="text-sm text-amber-700">{{ __('La cancelación se pidió; el cliente debe aceptarla (si no responde en 72 horas, el SAT la cancela).') }}</span>
            <button class="px-4 py-2 text-sm font-semibold rounded-lg border border-gray-300 bg-white cursor-pointer">{{ __('Consultar en el SAT') }}</button>
        </form>
    @endif

    @if($factura->estatus_cfdi === 'timbrada')
        <details class="mt-6 bg-white rounded-xl border border-gray-200 p-5">
            <summary class="cursor-pointer text-sm font-semibold text-rose-700">{{ __('Cancelar factura') }}</summary>
            <form method="POST" action="{{ route('cfdi.cancelar', $factura) }}" class="mt-4 grid sm:grid-cols-2 gap-4 text-sm"
                  onsubmit="return confirm({{ Js::from(__('¿Cancelar esta factura ante el SAT? No se puede deshacer.')) }})">
                @csrf
                <label>{{ __('Motivo') }}
                    <select name="motivo" required class="mt-1 w-full rounded-lg border border-gray-300 px-2.5 py-1.5">
                        @foreach($motivos as $k => $n)<option value="{{ $k }}">{{ $k }} · {{ __($n) }}</option>@endforeach
                    </select></label>
                <label>{{ __('UUID de la factura que la sustituye (sólo motivo 01)') }}
                    <input name="folio_sustitucion" class="mt-1 w-full rounded-lg border border-gray-300 px-2.5 py-1.5 font-mono" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"></label>
                <div class="sm:col-span-2"><button class="px-4 py-2 text-sm font-semibold rounded-lg bg-rose-600 text-white border-0 cursor-pointer">{{ __('Cancelar ante el SAT') }}</button></div>
            </form>
        </details>
    @endif
</div>
@endsection
