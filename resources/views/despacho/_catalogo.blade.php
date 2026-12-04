{{-- Catálogo de cuentas: alta, importación y para qué usa cada una la contabilización automática. --}}
<div class="grid md:grid-cols-2 gap-4 mb-5">
    <form method="POST" action="{{ route('despacho.cuentas.store', $c->id) }}" class="bg-white border border-gray-200 rounded-xl p-4 space-y-2">
        @csrf
        <div class="font-semibold text-gray-900 text-sm">{{ __('Agregar cuenta') }}</div>
        <div class="grid grid-cols-2 gap-2">
            <input name="codigo" value="{{ old('codigo') }}" placeholder="{{ __('Código, p. ej. 601-50') }}" required class="{{ $input }}">
            <input name="codigo_agrupador" value="{{ old('codigo_agrupador') }}" placeholder="{{ __('Agrupador SAT, p. ej. 601.50') }}" class="{{ $input }}">
        </div>
        <input name="nombre" value="{{ old('nombre') }}" placeholder="{{ __('Nombre') }}" required class="{{ $input }} w-full">
        <select name="padre_id" class="{{ $input }} w-full">
            <option value="">{{ __('Cuenta de mayor (sin padre)') }}</option>
            @foreach($cuentas->whereNull('rfc_tercero') as $cta)<option value="{{ $cta->id }}" @selected(old('padre_id') == $cta->id)>{{ __('Subcuenta de') }} {{ $cta->codigo }} {{ $cta->nombre }}</option>@endforeach
        </select>
        <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Agregar') }}</button>
    </form>
    <form method="POST" action="{{ route('despacho.catalogo.importar', $c->id) }}" enctype="multipart/form-data" class="bg-white border border-gray-200 rounded-xl p-4 space-y-2">
        @csrf
        <div class="font-semibold text-gray-900 text-sm">{{ __('Importar catálogo') }}</div>
        <p class="text-xs text-gray-500">{{ __('Un renglón por cuenta: código, nombre, código agrupador y código de la cuenta padre (opcional), separados por coma o tabulador. Sirve el que exportas de CONTPAQi a Excel. Las cuentas que ya existen sólo se corrigen.') }}</p>
        <input type="file" name="archivo" accept=".csv,.txt" class="text-sm w-full">
        <textarea name="texto" rows="3" placeholder="10201001,Banamex 1234,102.01,10201000" class="{{ $input }} w-full font-mono text-xs"></textarea>
        <button class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Importar') }}</button>
    </form>
</div>

<div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
            <tr>
                <th class="text-left px-3 py-2">{{ __('Código') }}</th>
                <th class="text-left px-3 py-2">{{ __('Nombre') }}</th>
                <th class="text-left px-3 py-2">{{ __('Agrupador SAT') }}</th>
                <th class="text-left px-3 py-2">{{ __('Nat.') }}</th>
                <th class="text-left px-3 py-2 hidden md:table-cell">{{ __('La usa la contabilización para') }}</th>
                <th class="text-right px-3 py-2">{{ __('Movimientos') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @foreach($cuentas as $cta)
                <tr class="{{ $cta->afectable ? '' : 'font-semibold' }}">
                    <td class="px-3 py-1.5 whitespace-nowrap" style="padding-left: {{ 0.75 + ($cta->nivel - 1) * 1.25 }}rem">{{ $cta->codigo }}</td>
                    <td class="px-3 py-1.5 text-gray-800">{{ $cta->nombre }}</td>
                    <td class="px-3 py-1.5 text-gray-600">{{ $cta->codigo_agrupador ?: '—' }}</td>
                    <td class="px-3 py-1.5 text-gray-600">{{ $cta->naturaleza }}</td>
                    <td class="px-3 py-1.5 text-xs text-gray-500 hidden md:table-cell">{{ $cta->rol ? __(\App\Support\Contable\Catalogo::ROLES[$cta->rol] ?? $cta->rol) : '' }}</td>
                    <td class="px-3 py-1.5 text-right text-gray-600">{{ $cta->movimientos_count ?: '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
