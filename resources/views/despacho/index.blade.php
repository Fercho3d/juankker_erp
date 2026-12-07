@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@php($input = 'w-full px-3 py-2 rounded-xl border border-gray-200 bg-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500')

@section('content')
<div class="w-full px-4 sm:px-6 py-6">
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('Despacho contable') }}</h1>
            <p class="text-sm text-gray-500 mt-0.5">{{ __('Los RFC a los que les llevas la contabilidad: sube sus XML y las pólizas salen solas.') }}</p>
        </div>
    </div>

    @if(session('status'))
        <div class="mb-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
    @endif

    <div class="grid lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white border border-gray-200 rounded-xl overflow-hidden">
            @if($contribuyentes->isEmpty())
                <div class="p-8 text-center text-sm text-gray-500">{{ __('Todavía no das de alta ningún cliente. Empieza con el formulario de la derecha.') }}</div>
            @else
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                        <tr>
                            <th class="text-left px-4 py-2">{{ __('Cliente') }}</th>
                            <th class="text-right px-4 py-2">{{ __('CFDI') }}</th>
                            <th class="text-right px-4 py-2">{{ __('Por revisar') }}</th>
                            <th class="text-right px-4 py-2 hidden sm:table-cell">{{ __('Pólizas este mes') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($contribuyentes as $c)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3">
                                    <a href="{{ route('despacho.show', $c->id) }}" class="font-semibold text-indigo-600 hover:underline">{{ $c->razon_social }}</a>
                                    <div class="text-xs text-gray-500">{{ $c->rfc }}
                                        @if($efos[$c->id] ?? 0)
                                            <a href="{{ route('despacho.show', $c->id) }}" class="ml-1 px-1.5 py-0.5 rounded bg-red-600 text-white text-[11px] font-semibold">{{ trans_choice('{1} 1 proveedor en la 69-B|[2,*] :n proveedores en la 69-B', $efos[$c->id], ['n' => $efos[$c->id]]) }}</a>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right text-gray-700">{{ number_format($c->cfdis_count) }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if($c->pendientes_count)
                                        <a href="{{ route('despacho.show', [$c->id, 'estado' => 'pendiente']) }}" class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-semibold">{{ $c->pendientes_count }}</a>
                                    @else
                                        <span class="text-xs text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right text-gray-700 hidden sm:table-cell">{{ $c->polizas_mes_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <form method="POST" action="{{ route('despacho.store') }}" class="bg-white border border-gray-200 rounded-xl p-5 space-y-3 self-start">
            @csrf
            <h2 class="font-semibold text-gray-900">{{ __('Agregar cliente') }}</h2>
            <label class="block text-sm text-gray-600">{{ __('RFC') }}
                <input name="rfc" value="{{ old('rfc') }}" maxlength="13" required class="{{ $input }} uppercase mt-1">
            </label>
            @error('rfc')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <label class="block text-sm text-gray-600">{{ __('Razón social') }}
                <input name="razon_social" value="{{ old('razon_social') }}" required class="{{ $input }} mt-1">
            </label>
            @error('razon_social')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <label class="block text-sm text-gray-600">{{ __('Régimen fiscal (opcional)') }}
                <input name="regimen_fiscal" value="{{ old('regimen_fiscal') }}" maxlength="3" placeholder="612" class="{{ $input }} mt-1">
            </label>
            <p class="text-xs text-gray-500">{{ __('Arranca con un catálogo de cuentas con el código agrupador del SAT. Lo puedes cambiar o importar el tuyo.') }}</p>
            <button class="w-full py-2.5 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-700">{{ __('Agregar') }}</button>
        </form>
    </div>
</div>
@endsection
