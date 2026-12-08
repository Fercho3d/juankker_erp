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

<form method="POST" action="{{ route('despacho.catalogo.giro', $c->id) }}" class="bg-white border border-gray-200 rounded-xl p-4 mb-5 space-y-2">@csrf
    <div class="font-semibold text-gray-900 text-sm">{{ __('Cuentas por giro') }}
        @if($c->giro)<span class="ml-1 text-xs font-normal text-gray-500">{{ __('Giro actual: :g', ['g' => __(\App\Support\Contable\Catalogo::GIROS[$c->giro][0] ?? $c->giro)]) }}</span>@endif
    </div>
    <p class="text-xs text-gray-500">{{ __('Agrega las cuentas propias de un giro que le falten al catálogo; las que ya existen no se tocan. En servicios profesionales y arrendamiento, los ingresos nuevos se registran desde ahora en su cuenta (401.19 o 401.22).') }}</p>
    <div class="flex flex-wrap items-center gap-2">
        <select name="giro" class="{{ $input }}">
            @foreach(\App\Support\Contable\Catalogo::GIROS as $clave => [$nombre, $para, $extra])
                @continue($extra === [])
                <option value="{{ $clave }}" @selected($c->giro === $clave)>{{ __($nombre) }} ({{ trans_choice(':n cuenta|:n cuentas', count($extra), ['n' => count($extra)]) }})</option>
            @endforeach
        </select>
        <button class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Agregar cuentas') }}</button>
    </div>
</form>

<form method="POST" action="{{ route('despacho.contpaqi.importar', $c->id) }}" enctype="multipart/form-data" class="bg-white border border-gray-200 rounded-xl p-4 mb-5 space-y-2">
    @csrf
    <div class="font-semibold text-gray-900 text-sm">{{ __('Migrar desde CONTPAQi') }}</div>
    <p class="text-xs text-gray-500">{{ __('Sube los XML (o ZIP) de contabilidad electrónica que CONTPAQi genera para el SAT: el catálogo da de alta las cuentas, la balanza del mes anterior al que empiezas aquí queda como saldos iniciales y las pólizas como históricas. Sirven los de cualquier sistema.') }}</p>
    <input type="file" name="archivos[]" multiple accept=".xml,.zip" required class="text-sm w-full">
    <label class="flex gap-2 text-xs text-gray-600">
        <input type="checkbox" name="quitar_plantilla" value="1" @checked($cuentas->sum('movimientos_count') === 0) class="mt-0.5">
        <span>{{ __('Quitar las cuentas de la plantilla que no tengan movimientos (para quedarte sólo con el catálogo de CONTPAQi).') }}</span>
    </label>
    <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Importar') }}</button>
</form>

{{-- Qué cuenta usa cada asiento automático: hace falta sobre todo con un catálogo importado. --}}
<details class="bg-white border border-gray-200 rounded-xl p-4 mb-5" @if($errors->has('roles.*') || $cuentas->whereNotNull('rol')->isEmpty()) open @endif>
    <summary class="font-semibold text-gray-900 text-sm cursor-pointer">{{ __('Cuentas de la contabilización automática y del cierre') }}</summary>
    <p class="text-xs text-gray-500 mt-2">{{ __('Cada asiento automático va a la cuenta que elijas aquí. En clientes y proveedores puedes elegir la cuenta de mayor: ahí se abre una subcuenta por RFC.') }}</p>
    <form method="POST" action="{{ route('despacho.roles', $c->id) }}" class="mt-3">
        @csrf
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-2">
            @foreach(\App\Support\Contable\Catalogo::ROLES as $rol => $etiqueta)
                @php($opciones = in_array($rol, \App\Support\Contable\Catalogo::ROLES_CON_SUBCUENTAS, true) ? $cuentas->whereNull('rfc_tercero') : $cuentas->where('afectable', true)->whereNull('rfc_tercero'))
                <label class="text-xs text-gray-600">{{ __($etiqueta) }}
                    <select name="roles[{{ $rol }}]" class="{{ $input }} w-full mt-0.5">
                        <option value="">—</option>
                        @foreach($opciones as $cta)<option value="{{ $cta->id }}" @selected($cta->rol === $rol)>{{ $cta->codigo }} {{ $cta->nombre }}</option>@endforeach
                    </select>
                </label>
            @endforeach
        </div>
        <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700 mt-3">{{ __('Guardar') }}</button>
    </form>
</details>

{{-- Centros de costo: se marcan en los movimientos de resultados y dan el estado de resultados por centro. --}}
<details class="bg-white border border-gray-200 rounded-xl p-4 mb-5" id="centros" @if($centrosCatalogo->isNotEmpty()) open @endif>
    <summary class="font-semibold text-gray-900 text-sm cursor-pointer">{{ __('Centros de costo') }} @if($centrosCatalogo->isNotEmpty())<span class="text-gray-400 font-normal">({{ $centrosCatalogo->where('activo', true)->count() }})</span>@endif</summary>
    <p class="text-xs text-gray-500 mt-2">{{ __('Sucursales, proyectos o áreas. El centro va en los movimientos de ingresos, costos y gastos: elígelo al contabilizar un CFDI pendiente (y recuérdalo con la regla) o cámbialo en la pestaña Pólizas. Reportes → Por centro de costo da el estado de resultados de cada uno.') }}</p>
    <form method="POST" action="{{ route('despacho.centros.store', $c->id) }}" class="flex flex-wrap items-end gap-2 mt-3">@csrf
        <label class="text-xs text-gray-600">{{ __('Código') }}<input name="codigo" required maxlength="20" placeholder="{{ __('p. ej. NORTE') }}" class="{{ $input }} block mt-0.5 w-32"></label>
        <label class="text-xs text-gray-600">{{ __('Nombre') }}<input name="nombre" required maxlength="120" placeholder="{{ __('Sucursal norte') }}" class="{{ $input }} block mt-0.5 w-64"></label>
        <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Guardar') }}</button>
    </form>
    @if($centrosCatalogo->isNotEmpty())
        <table class="w-full text-sm mt-3 max-w-2xl">
            <tbody class="divide-y divide-gray-100">
                @foreach($centrosCatalogo as $centro)
                    <tr class="{{ $centro->activo ? '' : 'text-gray-400' }}">
                        <td class="py-1.5 pr-3 font-mono text-xs">{{ $centro->codigo }}</td>
                        <td class="py-1.5 pr-3">{{ $centro->nombre }}@unless($centro->activo) · <span class="text-xs">{{ __('desactivado') }}</span>@endunless</td>
                        <td class="py-1.5 pr-3 text-right text-xs text-gray-500">{{ trans_choice(':n movimiento|:n movimientos', $centro->movimientos_count, ['n' => $centro->movimientos_count]) }}</td>
                        <td class="py-1.5 text-right">
                            @if($centro->activo)
                                <form method="POST" action="{{ route('despacho.centros.destroy', [$c->id, $centro->id]) }}" class="inline"
                                      onsubmit="return confirm({{ Js::from($centro->movimientos_count ? __('Se desactiva: sus movimientos lo conservan, pero ya no se ofrece.') : __('¿Borrar este centro de costo?')) }})">@csrf @method('DELETE')
                                    <button class="text-xs text-red-600 hover:underline">{{ $centro->movimientos_count ? __('Desactivar') : __('Borrar') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="text-xs text-gray-500 mt-2">{{ __('Para reactivar uno, guárdalo otra vez con el mismo código.') }}</p>
    @endif
</details>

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
