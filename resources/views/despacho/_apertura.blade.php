{{-- Saldos con los que arranca el contribuyente aquí, y el cierre del ejercicio. --}}
<div class="grid lg:grid-cols-2 gap-4">
    <section class="bg-white border border-gray-200 rounded-xl p-4 space-y-3">
        <h2 class="font-semibold text-gray-900">{{ __('Saldos iniciales') }}</h2>
        @if($apertura)
            <p class="text-sm text-gray-600">{{ $apertura->concepto }} · {{ __('póliza de diario :n de :mes', ['n' => $apertura->numero, 'mes' => __($nombresMes[$apertura->periodo]).' '.$apertura->ejercicio]) }}</p>
            @include('despacho._poliza_lineas', ['p' => $apertura])
            <form method="POST" action="{{ route('despacho.saldos.destroy', $c->id) }}" onsubmit="return confirm({{ Js::from(__('¿Borrar los saldos iniciales?')) }})">
                @csrf @method('DELETE')
                <button class="text-sm text-red-600 hover:underline">{{ __('Borrar saldos iniciales') }}</button>
            </form>
            <p class="text-xs text-gray-500">{{ __('Para corregirlos, vuelve a cargarlos abajo: reemplazan a los actuales.') }}</p>
        @else
            <p class="text-sm text-gray-600">{{ __('Sin saldos iniciales la balanza arranca en cero. Cárgalos de la balanza del sistema anterior al cierre del mes previo al primero que llevas aquí.') }}</p>
        @endif

        <form method="POST" action="{{ route('despacho.saldos.store', $c->id) }}" enctype="multipart/form-data" class="space-y-2 pt-2 border-t border-gray-100">
            @csrf
            <label class="block text-sm text-gray-700">{{ __('Primer mes que se lleva aquí') }}
                <input type="month" name="mes" value="{{ old('mes', $apertura ? sprintf('%04d-%02d', $apertura->ejercicio, $apertura->periodo) : sprintf('%04d-%02d', $ejercicio, min($periodo, 12))) }}" required class="{{ $input }} ml-2">
            </label>
            <p class="text-xs text-gray-500">{{ __('Una cuenta por renglón: el código y su saldo (positivo del lado de su naturaleza), o saldo deudor y acreedor. También sirve la balanza completa exportada a Excel: se toma el saldo final. Las cuentas de mayor se saltan.') }}</p>
            <input type="file" name="archivo" accept=".csv,.txt" class="text-sm w-full">
            <textarea name="texto" rows="5" placeholder="102-01,150000.00&#10;201-01,40000.00&#10;301-01,110000.00" class="{{ $input }} w-full font-mono text-xs">{{ old('texto') }}</textarea>
            <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Guardar saldos iniciales') }}</button>
        </form>
    </section>

    <section class="bg-white border border-gray-200 rounded-xl p-4 space-y-3">
        <h2 class="font-semibold text-gray-900">{{ __('Cierre del ejercicio :a', ['a' => $ejercicio]) }}</h2>
        <p class="text-sm text-gray-600">{{ __('Deja en cero ingresos, costos y gastos contra el resultado del ejercicio (periodo 13), y el 1 de enero lo pasa a resultado de ejercicios anteriores.') }}</p>
        @if($cierre)
            @if($desactualizado)
                <div class="px-3 py-2 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">{{ __('Hubo cambios en :a después del cierre: vuelve a generarlo.', ['a' => $ejercicio]) }}</div>
            @endif
            @include('despacho._poliza_lineas', ['p' => $cierre])
            @if($traspaso)
                <p class="text-sm text-gray-600 pt-2">{{ $traspaso->concepto }}</p>
                @include('despacho._poliza_lineas', ['p' => $traspaso])
            @endif
            <a href="{{ route('despacho.show', [$c->id, 'ver' => 'balanza', 'mes' => $ejercicio.'-13']) }}" class="text-sm text-indigo-600 hover:underline">{{ __('Ver balanza de cierre :a', ['a' => $ejercicio]) }}</a>
        @endif
        <form method="POST" action="{{ route('despacho.cierre', $c->id) }}" @if($cierre) onsubmit="return confirm({{ Js::from(__('Se reemplazan las pólizas de cierre y traspaso. ¿Seguir?')) }})" @endif>
            @csrf
            <input type="hidden" name="ejercicio" value="{{ $ejercicio }}">
            <button class="{{ $boton }} {{ $cierre && ! $desactualizado ? 'bg-white border border-gray-200 text-gray-700 hover:border-gray-400' : 'bg-indigo-600 text-white hover:bg-indigo-700' }}">
                {{ $cierre ? __('Volver a generar el cierre de :a', ['a' => $ejercicio]) : __('Generar cierre de :a', ['a' => $ejercicio]) }}
            </button>
        </form>
        <p class="text-xs text-gray-500">{{ __('Elige el año con el selector de mes de arriba.') }}</p>
    </section>
</div>

{{-- Respaldo del ejercicio para guardarlo fuera del sistema --}}
<section class="mt-4 bg-white border border-gray-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="font-semibold text-gray-900">{{ __('Respaldo del ejercicio :a', ['a' => $ejercicio]) }}</h2>
        <p class="text-xs text-gray-500 max-w-2xl">{{ __('Un ZIP que se abre sin el sistema: los XML de los CFDI por mes y, en Excel, el catálogo, las pólizas, los CFDI, los bancos, las cuotas patronales y la bitácora. La descarga queda en la bitácora.') }}</p>
    </div>
    <a href="{{ route('despacho.respaldo', [$c->id, 'ejercicio' => $ejercicio]) }}" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Descargar respaldo') }}</a>
</section>
