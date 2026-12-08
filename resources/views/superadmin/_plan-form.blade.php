{{-- Formulario de plan: crear ($plan null) o editar. Las casillas desmarcadas
     también se guardan (el controlador las lee con $request->boolean()). --}}
@php($v = fn ($campo, $defecto = null) => old($campo, $plan?->{$campo} ?? $defecto))
@php($input = 'mt-1 w-full px-3 py-2 rounded-lg border border-slate-300')
<form method="POST" action="{{ $plan ? route('superadmin.planes.update', $plan) : route('superadmin.planes.store') }}" class="grid md:grid-cols-2 gap-4">
    @csrf
    @if($plan) @method('PUT') @endif
    <label class="text-sm">{{ __('Clave') }} <input name="key" required value="{{ $v('key') }}" class="{{ $input }}" placeholder="pro"></label>
    <label class="text-sm">{{ __('Nombre') }} <input name="name" required value="{{ $v('name') }}" class="{{ $input }}" placeholder="Profesional"></label>
    <label class="text-sm">{{ __('Tagline') }} <input name="tagline" value="{{ $v('tagline') }}" class="{{ $input }}"></label>
    <label class="text-sm">{{ __('Precio mensual') }} <input name="price" type="number" step="0.01" required value="{{ $v('price', 0) }}" class="{{ $input }}"></label>
    <label class="text-sm">{{ __('Precio anual') }} <input name="precio_anual" type="number" step="0.01" value="{{ $v('precio_anual') }}" class="{{ $input }}"></label>
    <label class="text-sm">{{ __('Precio regular mensual') }} <input name="precio_regular" type="number" step="0.01" value="{{ $v('precio_regular') }}" class="{{ $input }}"
        title="{{ __('Se cobra al terminar la oferta de lanzamiento. Vacío: sin oferta.') }}"></label>
    <label class="text-sm">{{ __('Precio regular anual') }} <input name="precio_anual_regular" type="number" step="0.01" value="{{ $v('precio_anual_regular') }}" class="{{ $input }}"></label>
    <label class="text-sm">{{ __('Orden') }} <input name="orden" type="number" required value="{{ $v('orden', 0) }}" class="{{ $input }}"></label>
    <label class="text-sm">{{ __('Máx. usuarios') }} <input name="max_users" type="number" required value="{{ $v('max_users', 5) }}" class="{{ $input }}"></label>
    <label class="text-sm">{{ __('Máx. sucursales') }} <input name="max_branches" type="number" required value="{{ $v('max_branches', 1) }}" class="{{ $input }}"></label>
    <label class="text-sm">{{ __('Máx. productos') }} <input name="max_products" type="number" required value="{{ $v('max_products', 500) }}" class="{{ $input }}"></label>
    <label class="text-sm">{{ __('Máx. RFC en el despacho (vacío = sin tope)') }} <input name="max_rfc" type="number" min="1" value="{{ $v('max_rfc', '') }}" class="{{ $input }}"></label>
    <label class="text-sm">{{ __('Almacenamiento (GB)') }} <input name="max_storage_gb" type="number" required value="{{ $v('max_storage_gb', 5) }}" class="{{ $input }}"></label>
    <label class="text-sm md:col-span-2">{{ __('Módulos (uno por línea)') }} <textarea name="modules" rows="3" class="{{ $input }}" placeholder="finanzas&#10;cfdi&#10;inventario">{{ old('modules', implode("\n", $plan?->modules ?? [])) }}</textarea></label>
    <label class="text-sm md:col-span-2">{{ __('Features / bullets (uno por línea)') }} <textarea name="features" rows="3" class="{{ $input }}">{{ old('features', implode("\n", $plan?->features ?? [])) }}</textarea></label>
    <div class="md:col-span-2 flex flex-wrap gap-5 text-sm">
        <label class="flex items-center gap-2"><input type="checkbox" name="destacado" value="1" @checked($v('destacado', false))> {{ __('Destacado') }}</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="activo" value="1" @checked($v('activo', true))> {{ __('Activo') }}</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="visible" value="1" @checked($v('visible', true))> {{ __('Visible') }}</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="solo_anual" value="1" @checked($v('solo_anual', false))> {{ __('Sólo anual (no se ofrece el mensual)') }}</label>
        @if($plan)
            <label class="flex items-center gap-2"><input type="checkbox" name="apply_existing" value="1"> {{ __('Aplicar los límites a las empresas que ya tienen este plan') }}</label>
        @endif
    </div>
    <div class="md:col-span-2"><button class="px-5 py-2.5 rounded-xl bg-brand text-white text-sm font-semibold">{{ $plan ? __('Guardar cambios') : __('Crear plan') }}</button></div>
</form>
