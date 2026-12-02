@extends('layouts.superadmin')
@section('title', __('Timbrado CFDI · :org', ['org' => $organization->name]))

@section('content')
@php($input = 'mt-1 w-full px-3 py-2 rounded-lg border border-slate-300')
<div class="max-w-4xl">
    <a href="{{ route('superadmin.show', $organization) }}" class="text-sm text-slate-500">← {{ $organization->name }}</a>
    @if(session('status'))<div class="my-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="my-4 px-4 py-3 text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl"><ul class="list-disc pl-5 m-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if($solicitud)
        <div class="my-4 p-4 rounded-2xl border {{ $solicitud->estado === 'pendiente' ? 'border-blue-200 bg-blue-50' : 'border-slate-200 bg-white' }} text-sm">
            <b>{{ $solicitud->estado === 'pendiente' ? __('Solicitud de activación pendiente') : __('Solicitud atendida el :fecha', ['fecha' => $solicitud->atendida_at?->format('d/m/Y')]) }}</b>
            <span class="text-slate-500">· {{ $solicitud->created_at->format('d/m/Y H:i') }}</span>
            <div class="grid sm:grid-cols-2 gap-x-6 gap-y-1 mt-2">
                <span>RFC: <b class="font-mono">{{ $solicitud->rfc }}</b></span><span>{{ __('Razón social') }}: <b>{{ $solicitud->razon_social }}</b></span>
                <span>{{ __('Correo') }}: {{ $solicitud->correo }}</span><span>{{ __('Teléfono') }}: {{ $solicitud->telefono }}</span>
                <span>{{ __('Encargado') }}: {{ $solicitud->encargado }}</span>
            </div>
            @if($solicitud->estado === 'pendiente')<p class="text-xs text-slate-500 mt-2 m-0">{{ __('Al marcar "Timbrado habilitado" y guardar, se cierra la solicitud y se le avisa por correo.') }}</p>@endif
        </div>
    @endif

    @if($cuenta->exists)
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 my-6">
            @foreach([[__('Timbres usados'), number_format($cuenta->timbres_usados).' / '.number_format($cuenta->timbres_contratados)], [__('Quedan'), number_format($cuenta->timbresRestantes())],
                [__('Vigencia'), $cuenta->vigencia_hasta?->format('d/m/Y') ?? '—'], [__('Estado'), $cuenta->bloqueoParaTimbrar() ? __('Bloqueado') : __('Puede timbrar')]] as [$l, $v])
                <div class="bg-white rounded-2xl p-4 shadow-sm border border-slate-200"><div class="text-sm text-slate-500">{{ $l }}</div><div class="text-xl font-bold mt-1 text-navy">{{ $v }}</div></div>
            @endforeach
        </div>
        @if($bloqueo = $cuenta->bloqueoParaTimbrar())<p class="text-sm text-amber-700 mb-4">{{ $bloqueo }}</p>@endif
    @endif

    <form method="POST" action="{{ route('superadmin.timbrado.update', $organization) }}" enctype="multipart/form-data" class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 grid md:grid-cols-2 gap-4 mt-4">
        @csrf @method('PUT')
        <h2 class="md:col-span-2 font-semibold text-navy">{{ __('Emisor (como está dado de alta en el SAT y en el PAC)') }}</h2>
        <label class="text-sm">RFC <input name="rfc" required value="{{ old('rfc', $cuenta->rfc) }}" class="{{ $input }} uppercase"></label>
        <label class="text-sm">{{ __('Razón social') }} <input name="razon_social" required value="{{ old('razon_social', $cuenta->razon_social) }}" class="{{ $input }}"></label>
        <label class="text-sm">{{ __('Régimen fiscal') }}
            <select name="regimen_fiscal" class="{{ $input }}">@foreach($regimenes as $k => $n)<option value="{{ $k }}" @selected(old('regimen_fiscal', $cuenta->regimen_fiscal) === (string) $k)>{{ $k }} · {{ __($n) }}</option>@endforeach</select></label>
        <label class="text-sm">{{ __('Código postal (lugar de expedición)') }} <input name="codigo_postal" required value="{{ old('codigo_postal', $cuenta->codigo_postal) }}" class="{{ $input }}"></label>
        <label class="text-sm">{{ __('Serie') }} <input name="serie" required value="{{ old('serie', $cuenta->serie) }}" class="{{ $input }}"></label>
        <label class="text-sm">{{ __('Siguiente folio') }} <input name="folio_siguiente" type="number" min="1" required value="{{ old('folio_siguiente', $cuenta->folio_siguiente) }}" class="{{ $input }}"></label>

        <h2 class="md:col-span-2 font-semibold text-navy mt-2">{{ __('PAC') }}</h2>
        <label class="text-sm">{{ __('Proveedor') }}
            <select name="proveedor" class="{{ $input }}">@foreach(\App\Models\PacCuenta::PROVEEDORES as $k => $n)<option value="{{ $k }}" @selected(old('proveedor', $cuenta->proveedor) === $k)>{{ $n }}</option>@endforeach</select></label>
        <label class="text-sm">{{ __('Ambiente') }}
            <select name="ambiente" class="{{ $input }}">@foreach(['pruebas' => __('Pruebas'), 'produccion' => __('Producción')] as $k => $n)<option value="{{ $k }}" @selected(old('ambiente', $cuenta->ambiente) === $k)>{{ $n }}</option>@endforeach</select></label>
        <label class="text-sm">{{ __('Modo') }}
            <select name="modo" class="{{ $input }}">@foreach(['txt' => __('TXT (el PAC sella)'), 'xml' => __('XML (sellamos con el CSD)')] as $k => $n)<option value="{{ $k }}" @selected(old('modo', $cuenta->modo) === $k)>{{ $n }}</option>@endforeach</select></label>
        <div></div>
        <label class="text-sm">{{ __('Usuario') }} <input name="usuario" autocomplete="off" placeholder="{{ $cuenta->usuario ? __('Guardado; escribe otro para cambiarlo') : '' }}" class="{{ $input }}"></label>
        <label class="text-sm">{{ __('Contraseña o token') }} <input name="secreto" type="password" autocomplete="off" placeholder="{{ $cuenta->secreto ? __('Guardado; escribe otro para cambiarlo') : '' }}" class="{{ $input }}"></label>

        <h2 class="md:col-span-2 font-semibold text-navy mt-2">{{ __('CSD (sólo si el modo lo requiere)') }}</h2>
        <p class="md:col-span-2 text-sm text-slate-500 m-0">{{ $cuenta->csd_no_certificado ? __('Guardado: certificado :n, vigente hasta :f. Sube los tres para cambiarlo.', ['n' => $cuenta->csd_no_certificado, 'f' => $cuenta->csd_vigencia?->format('d/m/Y')]) : __('Sin CSD guardado.') }}</p>
        <label class="text-sm">.cer <input name="csd_cer" type="file" accept=".cer" class="{{ $input }}"></label>
        <label class="text-sm">.key <input name="csd_key" type="file" accept=".key" class="{{ $input }}"></label>
        <label class="text-sm">{{ __('Contraseña del CSD') }} <input name="csd_password" type="password" autocomplete="off" class="{{ $input }}"></label>
        <div></div>

        <h2 class="md:col-span-2 font-semibold text-navy mt-2">{{ __('Paquete de timbres') }}</h2>
        <label class="text-sm">{{ __('Timbres contratados') }} <input name="timbres_contratados" type="number" min="0" required value="{{ old('timbres_contratados', $cuenta->timbres_contratados ?? 3001) }}" class="{{ $input }}"></label>
        <label class="text-sm">{{ __('Vigencia hasta') }} <input name="vigencia_hasta" type="date" value="{{ old('vigencia_hasta', $cuenta->vigencia_hasta?->format('Y-m-d')) }}" class="{{ $input }}"></label>

        <label class="md:col-span-2 flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="activo" value="1" @checked(old('activo', $cuenta->activo))> {{ __('Timbrado habilitado') }}</label>
        <div class="md:col-span-2"><button class="px-5 py-2.5 rounded-xl bg-brand text-white text-sm font-semibold">{{ __('Guardar') }}</button></div>
    </form>

    @if($cuenta->exists)
        <form method="POST" action="{{ route('superadmin.timbrado.probar', $organization) }}" class="mt-4">@csrf
            <button class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-sm font-semibold">{{ __('Probar conexión') }}</button>
        </form>
    @endif
</div>
@endsection
