@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
@php
    use App\Support\Pac\CatalogosSat;
    $filas = old('conceptos', $conceptos ?: [['clave_prod_serv' => '', 'cantidad' => 1, 'clave_unidad' => 'H87', 'unidad' => '', 'descripcion' => '', 'valor_unitario' => '', 'objeto_imp' => '02', 'tasa_iva' => 0.16]]);
    $input = 'w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm';
@endphp
<div class="max-w-6xl mx-auto px-6 py-8">
    <h1 class="text-2xl font-bold text-gray-900 mb-1">{{ __('Nueva factura') }}</h1>
    <p class="text-sm text-gray-500 mb-5">{{ $venta ? __('A partir de la venta :folio. Revisa la clave SAT de cada concepto antes de timbrar.', ['folio' => $venta->folio]) : __('CFDI 4.0 de ingreso. Los precios van sin IVA.') }}</p>

    @if($bloqueo)<div class="px-4 py-3 mb-5 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl">{{ $bloqueo }}</div>@endif
    @if($errors->any())
        <div class="px-4 py-3 mb-5 text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl"><ul class="list-disc pl-5 m-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('cfdi.store') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="sale_id" value="{{ old('sale_id', $venta?->id) }}">
        <div class="bg-white rounded-xl border border-gray-200 p-5 grid md:grid-cols-4 gap-4">
            <label class="text-sm md:col-span-2">{{ __('Cliente') }}
                <select name="client_id" required class="{{ $input }} mt-1">
                    <option value="">{{ __('Elige un cliente') }}</option>
                    @foreach($clientes as $c)
                        <option value="{{ $c->id }}" @selected(old('client_id', $venta?->client_id) == $c->id)>{{ $c->razon_social }} · {{ $c->rfc ?: __('sin RFC') }}</option>
                    @endforeach
                </select>
                <span class="text-xs text-gray-500">{{ __('El cliente necesita RFC, razón social, régimen fiscal y código postal exactamente como en su constancia.') }}</span>
            </label>
            <label class="text-sm">{{ __('Uso del CFDI') }}
                <select name="uso_cfdi" class="{{ $input }} mt-1">@foreach(CatalogosSat::USOS_CFDI as $k => $n)<option value="{{ $k }}" @selected(old('uso_cfdi', 'G03') === $k)>{{ $k }} · {{ __($n) }}</option>@endforeach</select>
            </label>
            <label class="text-sm">{{ __('Método de pago') }}
                <select name="metodo_pago" class="{{ $input }} mt-1">@foreach(CatalogosSat::METODOS_PAGO as $k => $n)<option value="{{ $k }}" @selected(old('metodo_pago', 'PUE') === $k)>{{ $k }} · {{ __($n) }}</option>@endforeach</select>
            </label>
            <label class="text-sm">{{ __('Forma de pago') }}
                <select name="forma_pago" class="{{ $input }} mt-1">@foreach(CatalogosSat::FORMAS_PAGO as $k => $n)<option value="{{ $k }}" @selected(old('forma_pago', '03') === $k)>{{ $k }} · {{ __($n) }}</option>@endforeach</select>
            </label>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-5 overflow-x-auto">
            <table class="w-full text-sm min-w-[860px]">
                <thead class="text-left text-gray-500"><tr>
                    <th class="pb-2 w-28">{{ __('Clave SAT') }}</th><th class="pb-2 w-20">{{ __('Cantidad') }}</th><th class="pb-2 w-20">{{ __('Unidad SAT') }}</th>
                    <th class="pb-2">{{ __('Descripción') }}</th><th class="pb-2 w-28">{{ __('Precio sin IVA') }}</th><th class="pb-2 w-24">{{ __('IVA') }}</th><th></th>
                </tr></thead>
                <tbody id="conceptos">
                    @foreach($filas as $i => $c)
                        <tr class="concepto align-top">
                            <td class="pr-2 pb-2"><input name="conceptos[{{ $i }}][clave_prod_serv]" value="{{ $c['clave_prod_serv'] }}" required maxlength="8" inputmode="numeric" class="{{ $input }}" placeholder="01010101"></td>
                            <td class="pr-2 pb-2"><input name="conceptos[{{ $i }}][cantidad]" value="{{ $c['cantidad'] }}" required type="number" step="any" min="0" class="{{ $input }}"></td>
                            <td class="pr-2 pb-2"><input name="conceptos[{{ $i }}][clave_unidad]" value="{{ $c['clave_unidad'] }}" required maxlength="3" class="{{ $input }} uppercase">
                                <input type="hidden" name="conceptos[{{ $i }}][unidad]" value="{{ $c['unidad'] ?? '' }}"></td>
                            <td class="pr-2 pb-2"><input name="conceptos[{{ $i }}][descripcion]" value="{{ $c['descripcion'] }}" required class="{{ $input }}"></td>
                            <td class="pr-2 pb-2"><input name="conceptos[{{ $i }}][valor_unitario]" value="{{ $c['valor_unitario'] }}" required type="number" step="0.01" min="0" class="{{ $input }}"></td>
                            <td class="pr-2 pb-2"><select name="conceptos[{{ $i }}][tasa_iva]" class="{{ $input }}">
                                @foreach(['0.16' => '16%', '0.08' => '8%', '0' => '0%'] as $t => $n)<option value="{{ $t }}" @selected((string) (float) ($c['tasa_iva'] ?? 0.16) === (string) (float) $t)>{{ $n }}</option>@endforeach
                            </select><input type="hidden" name="conceptos[{{ $i }}][objeto_imp]" value="{{ $c['objeto_imp'] ?? '02' }}"></td>
                            <td class="pb-2"><button type="button" class="quitar text-gray-400 hover:text-rose-600 bg-transparent border-0 cursor-pointer" title="{{ __('Quitar') }}">✕</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <button type="button" id="agregar" class="mt-2 text-sm font-semibold text-blue-600 bg-transparent border-0 cursor-pointer">+ {{ __('Agregar concepto') }}</button>
            <p class="text-xs text-gray-500 mt-2">{{ __('Clave SAT de 8 dígitos (catálogo de productos y servicios). Unidad: H87 pieza, E48 servicio, KGM kilo, LTR litro.') }}</p>
        </div>

        <div class="flex items-center gap-3">
            <button @disabled($bloqueo) class="px-5 py-2.5 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 border-0 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">{{ __('Timbrar factura') }}</button>
            <span class="text-xs text-gray-500">{{ __('Al timbrar se usa un timbre de tu paquete.') }}</span>
        </div>
    </form>
</div>
<script>
(() => {
    const cuerpo = document.getElementById('conceptos');
    const renumerar = () => cuerpo.querySelectorAll('tr.concepto').forEach((tr, i) =>
        tr.querySelectorAll('[name^="conceptos["]').forEach((el) => el.name = el.name.replace(/conceptos\[\d+\]/, `conceptos[${i}]`)));
    document.getElementById('agregar').addEventListener('click', () => {
        const nueva = cuerpo.querySelector('tr.concepto').cloneNode(true);
        nueva.querySelectorAll('input:not([type=hidden])').forEach((el) => el.value = el.name.includes('cantidad') ? 1 : (el.name.includes('clave_unidad') ? 'H87' : ''));
        cuerpo.appendChild(nueva);
        renumerar();
    });
    cuerpo.addEventListener('click', (e) => {
        if (e.target.closest('.quitar') && cuerpo.querySelectorAll('tr.concepto').length > 1) { e.target.closest('tr').remove(); renumerar(); }
    });
})();
</script>
@endsection
