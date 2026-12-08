@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="max-w-6xl mx-auto px-6 py-8">
    @include('partials.tabs-facturacion')
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('Facturación') }}</h1>
        @unless($bloqueo)
            <a href="{{ route('cfdi.create') }}" class="px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded-lg hover:bg-blue-700 no-underline">{{ __('Nueva factura') }}</a>
        @endunless
    </div>
    @include('cfdi._saldo')
    @if(session('status'))<div class="px-4 py-3 mb-5 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>@endif

    <div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-500"><tr>
                <th class="px-4 py-3">{{ __('Folio') }}</th><th class="px-4 py-3">{{ __('Fecha') }}</th><th class="px-4 py-3">{{ __('Cliente') }}</th>
                <th class="px-4 py-3 text-right">{{ __('Total') }}</th><th class="px-4 py-3">{{ __('Estatus') }}</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($facturas as $f)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('cfdi.show', $f) }}" class="font-semibold text-blue-600">{{ $f->serie }}{{ $f->folio }}</a></td>
                        <td class="px-4 py-3">{{ $f->fecha_timbrado?->format('d/m/Y') }}</td>
                        <td class="px-4 py-3">{{ $f->nombre_receptor }} <span class="text-xs text-gray-400">{{ $f->rfc_receptor }}</span></td>
                        <td class="px-4 py-3 text-right">${{ number_format((float) $f->total, 2) }}</td>
                        <td class="px-4 py-3">@include('cfdi._estatus', ['estatus' => $f->estatus_cfdi])</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">{{ __('Aún no has timbrado facturas.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $facturas->links() }}</div>
</div>
@endsection
