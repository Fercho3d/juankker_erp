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

{{-- Sólo el respaldo de CONTPAQi (.bak): lo migra soporte. Se sube en partes de 5 MB. --}}
@php($bakAbierta = $migracionesBak->first(fn ($m) => $m->abierta()))
<details class="bg-white border border-gray-200 rounded-xl p-4 mb-5" @if($migracionesBak->isNotEmpty()) open @endif>
    <summary class="font-semibold text-gray-900 text-sm cursor-pointer">{{ __('¿Sólo tienes el respaldo de CONTPAQi (.bak)? Nosotros lo migramos') }}</summary>
    <p class="text-xs text-gray-500 mt-2">{{ __('Si todavía puedes abrir CONTPAQi, es más rápido exportar los XML de contabilidad electrónica y subirlos arriba. Si sólo tienes el respaldo de la empresa, mándanoslo: lo restauramos y te dejamos el catálogo, los saldos y las pólizas. Te avisamos por correo.') }}</p>

    @foreach($migracionesBak as $mig)
        <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
            <span class="font-medium text-gray-800">{{ $mig->nombre_archivo }}</span>
            <span class="text-gray-500">{{ \App\Models\MigracionContpaqi::humano($mig->tamano) }} · {{ $mig->created_at->format('d/m/Y') }}</span>
            <span @class(['px-2 py-0.5 rounded-full font-semibold',
                'bg-amber-100 text-amber-800' => $mig->abierta(), 'bg-emerald-100 text-emerald-800' => $mig->estado === 'terminada',
                'bg-red-100 text-red-700' => $mig->estado === 'rechazada'])>{{ __(\App\Models\MigracionContpaqi::ESTADOS[$mig->estado]) }}</span>
            @if($mig->estado === 'recibida')
                <form method="POST" action="{{ route('despacho.contpaqi.bak.cancelar', [$c->id, $mig->id]) }}" class="inline" onsubmit="return confirm({{ Js::from(__('¿Cancelar la migración y borrar el archivo?')) }})">
                    @csrf @method('DELETE')
                    <button class="underline text-gray-500 hover:text-gray-800">{{ __('Cancelar') }}</button>
                </form>
            @endif
            @if($mig->nota)<p class="w-full text-gray-600">{{ $mig->nota }}</p>@endif
        </div>
    @endforeach

    @unless($bakAbierta)
        <form id="bak-contpaqi" data-iniciar="{{ route('despacho.contpaqi.bak.iniciar', $c->id) }}" class="mt-3 space-y-2">
            <input type="file" name="respaldo" accept=".bak,.zip,.7z,.rar" required class="text-sm w-full">
            <textarea name="comentario" rows="2" maxlength="1000" class="{{ $input }} w-full text-sm" placeholder="{{ __('Opcional: versión de CONTPAQi, nombre de la empresa en CONTPAQi, desde qué mes quieres la información…') }}"></textarea>
            <label class="flex gap-2 text-xs text-gray-600">
                <input type="checkbox" name="acepto" value="1" required class="mt-0.5">
                <span>{{ __('Autorizo usar este respaldo sólo para migrar la contabilidad de este RFC. Se guarda fuera de lo público y se borra a los :d días de terminar.', ['d' => \App\Models\MigracionContpaqi::DIAS_ARCHIVO]) }} <a href="{{ route('legal.privacidad') }}" target="_blank" class="underline">{{ __('Aviso de privacidad') }}</a></span>
            </label>
            <div class="flex items-center gap-3">
                <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Mandar respaldo') }}</button>
                <span data-progreso class="text-xs text-gray-600" aria-live="polite"></span>
            </div>
            <p data-error class="text-xs text-red-600 hidden"></p>
        </form>
        <script>
        (() => {
            const form = document.getElementById('bak-contpaqi');
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            const progreso = form.querySelector('[data-progreso]'), error = form.querySelector('[data-error]'), boton = form.querySelector('button');
            const textos = {{ Js::from(['subiendo' => __('Subiendo… :p%'), 'armando' => __('Revisando el archivo…'), 'fallo' => __('No se pudo subir. Revisa tu conexión y vuelve a intentarlo.')]) }};
            const enviar = async (url, datos) => {
                for (let intento = 0; intento < 3; intento++) {
                    try {
                        const r = await fetch(url, {method: 'POST', body: datos, headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'}});
                        const j = await r.json().catch(() => ({}));
                        if (r.ok) return j;
                        if (r.status < 500) throw new Error(j.message || Object.values(j.errors || {})[0]?.[0] || textos.fallo);
                    } catch (e) { if (intento === 2 || !(e instanceof TypeError)) throw e; }
                    await new Promise(ok => setTimeout(ok, 1500 * (intento + 1)));
                }
                throw new Error(textos.fallo);
            };
            form.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                const archivo = form.respaldo.files[0];
                if (!archivo) return;
                error.classList.add('hidden'); boton.disabled = true;
                try {
                    const inicio = new FormData();
                    inicio.append('nombre', archivo.name); inicio.append('tamano', archivo.size);
                    inicio.append('comentario', form.comentario.value); inicio.append('acepto', form.acepto.checked ? '1' : '');
                    const m = await enviar(form.dataset.iniciar, inicio);
                    const partes = Math.ceil(archivo.size / m.parte);
                    for (let i = 0; i < partes; i++) {
                        const d = new FormData();
                        d.append('indice', i); d.append('parte', archivo.slice(i * m.parte, (i + 1) * m.parte), 'parte');
                        await enviar(m.parte_url, d);
                        progreso.textContent = textos.subiendo.replace(':p', Math.floor((i + 1) * 100 / partes));
                    }
                    progreso.textContent = textos.armando;
                    const fin = await enviar(m.listo_url, new FormData());
                    window.location = fin.url;
                } catch (e) {
                    error.textContent = e.message; error.classList.remove('hidden'); progreso.textContent = ''; boton.disabled = false;
                }
            });
        })();
        </script>
    @endunless
</details>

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
