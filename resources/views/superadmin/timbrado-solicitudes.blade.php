@extends('layouts.superadmin')
@section('title', __('Solicitudes de facturación'))

@section('content')
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto max-w-5xl">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-slate-500"><tr>
            <th class="px-5 py-3">{{ __('Fecha') }}</th><th class="px-5 py-3">{{ __('Empresa') }}</th><th class="px-5 py-3">RFC</th>
            <th class="px-5 py-3">{{ __('Encargado') }}</th><th class="px-5 py-3">{{ __('Contacto') }}</th><th class="px-5 py-3">{{ __('Pago') }}</th><th></th>
        </tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse($solicitudes as $s)
                <tr>
                    <td class="px-5 py-3">{{ $s->created_at->format('d/m/Y') }}</td>
                    <td class="px-5 py-3">{{ $s->organization?->name }}<div class="text-xs text-slate-400">{{ $s->razon_social }}</div></td>
                    <td class="px-5 py-3 font-mono">{{ $s->rfc }}</td>
                    <td class="px-5 py-3">{{ $s->encargado }}</td>
                    <td class="px-5 py-3">{{ $s->correo }}<div class="text-xs text-slate-400">{{ $s->telefono }}</div></td>
                    <td class="px-5 py-3">@if($s->pagada())<span class="text-emerald-700 font-semibold">{{ __('Pagada') }}</span><div class="text-xs text-slate-400">{{ $s->pagada_at->format('d/m/Y') }} · ${{ number_format((float) $s->monto, 2) }}</div>@else<span class="text-slate-400">{{ __('Sin pagar') }}</span>@endif</td>
                    <td class="px-5 py-3 text-right"><a href="{{ route('superadmin.timbrado', $s->organization_id) }}" class="text-xs font-semibold">{{ __('Dar de alta') }} →</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-5 py-10 text-center text-slate-500">{{ __('No hay solicitudes pendientes.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
