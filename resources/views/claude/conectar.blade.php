@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@php($input = 'w-full px-3 py-2 rounded-xl border border-gray-200 bg-white font-mono text-xs')

@section('content')
<div class="max-w-3xl mx-auto px-4 py-8 space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">{{ __('Conectar con Claude') }}</h1>
        <p class="text-sm text-gray-600 mt-1">{{ __('Agrega Juancker como conector en Claude (web, escritorio o celular) y pregúntale por escrito por tu negocio. Usa tus mismos permisos: sólo ve los módulos de tu plan y de tu perfil.') }}</p>
    </div>

    @if (session('status'))
        <div class="rounded-xl bg-green-50 border border-green-200 text-green-800 text-sm px-4 py-3">{{ session('status') }}</div>
    @endif

    @foreach (array_filter(['erp' => $erp->isNotEmpty(), 'despacho' => $despacho]) as $clave => $_)
        @php($url = $clave === 'erp' ? url('/api/mcp') : url('/api/despacho/mcp'))
        <section class="bg-white rounded-2xl border border-gray-200 p-6 space-y-3">
            <h2 class="font-semibold text-gray-900">{{ $clave === 'erp' ? __('Tu ERP') : __('Tu despacho contable') }}</h2>
            <p class="text-sm text-gray-600">{{ $clave === 'erp'
                ? __('Ventas, productos, existencias, clientes, proveedores, facturas emitidas y CRM, según tu plan. No timbra, no cancela ni cobra.')
                : __('La contabilidad de tus clientes: pendientes, CFDI, pólizas, balanza, impuestos, reportes, cartera, DIOT y activos; con tu permiso elige cuentas y sube XML. No presenta declaraciones ni manda nada al SAT.') }}</p>
            <div class="flex gap-2">
                <input id="mcp-{{ $clave }}" readonly value="{{ $url }}" class="{{ $input }}" onclick="this.select()">
                <button type="button" class="px-3 py-2 rounded-xl border border-gray-300 text-sm"
                    onclick="navigator.clipboard.writeText(document.getElementById('mcp-{{ $clave }}').value); this.textContent = {{ Js::from(__('Copiado')) }}">{{ __('Copiar') }}</button>
            </div>
            @if ($clave === 'erp')
                <details class="text-sm">
                    <summary class="cursor-pointer text-indigo-600">{{ trans_choice('{1} Ver la herramienta que tendrá Claude|[2,*] Ver las :n herramientas que tendrá Claude', $erp->count(), ['n' => $erp->count()]) }}</summary>
                    <ul class="mt-2 space-y-1.5">
                        @foreach ($erp as [$nombre, $descripcion, $cambia])
                            <li><code class="text-xs bg-gray-100 rounded px-1">{{ $nombre }}</code>@if ($cambia) <span class="text-xs text-amber-700">· {{ __('hace cambios') }}</span>@endif <span class="text-gray-600">{{ $descripcion }}</span></li>
                        @endforeach
                    </ul>
                </details>
            @else
                <p class="text-xs text-gray-500">{{ __('También con un token de Despacho → API.') }} <a href="{{ route('despacho.api') }}" class="text-indigo-600">{{ __('Ir a la API del despacho') }}</a></p>
            @endif
        </section>
    @endforeach

    @if ($erp->isEmpty() && ! $despacho)
        <p class="text-sm text-gray-600">{{ __('Tu plan o tu perfil no incluye ningún módulo que se pueda conectar.') }}</p>
    @endif

    <section class="bg-white rounded-2xl border border-gray-200 p-6 space-y-2 text-sm text-gray-700">
        <h2 class="font-semibold text-gray-900">{{ __('Cómo se conecta') }}</h2>
        <ol class="list-decimal pl-5 space-y-1">
            <li>{{ __('En Claude: Configuración → Conectores → Agregar conector personalizado, y pega la dirección.') }}</li>
            <li>{{ __('Claude te trae aquí para que le des permiso: sólo consultar, o consultar y hacer cambios.') }}</li>
            <li>{{ __('Pregúntale, por ejemplo: "¿cuánto vendí esta semana y qué se está agotando?"') }}</li>
        </ol>
        <form method="POST" action="{{ route('claude.desconectar') }}" class="pt-2 flex items-center gap-3">
            @csrf
            <span class="text-gray-500">{{ trans_choice('{0} Claude no está conectado a tu cuenta.|{1} Hay una conexión activa de Claude.|[2,*] Hay :n conexiones activas de Claude.', $conexiones, ['n' => $conexiones]) }}</span>
            @if ($conexiones)
                <button class="px-3 py-1.5 rounded-xl border border-red-300 text-red-700">{{ __('Desconectar Claude') }}</button>
            @endif
        </form>
    </section>
</div>
@endsection
