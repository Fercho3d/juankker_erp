@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="min-h-[80vh] flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-sm border border-gray-200 p-8">
        @php($opciones = $producto === 'despacho'
            ? ['despacho' => [__('Consultar y contabilizar'), __('Ver clientes, CFDI, pólizas, balanza, impuestos y reportes; elegir la cuenta de los CFDI pendientes, dejar reglas y subir XML.')],
               'despacho:leer' => [__('Sólo consultar'), __('Ver la contabilidad de tus clientes sin cambiar nada.')]]
            : ['crm' => [__('Consultar y hacer cambios'), __('Ver ventas, productos, existencias, clientes, proveedores, facturas y prospectos; dar de alta clientes y, en el CRM, anotar actividades, mover de etapa y dejar borradores.')],
               'crm:leer' => [__('Sólo consultar'), __('Ver tus ventas, inventario, clientes, facturas y el embudo, sin cambiar nada.')]])
        <h1 class="text-2xl font-bold text-gray-900 mb-1">{{ $producto === 'despacho' ? __('Conectar :app con tu despacho contable', ['app' => $cliente->nombre]) : __('Conectar :app con tu ERP', ['app' => $cliente->nombre]) }}</h1>
        <p class="text-sm text-gray-500 mb-6">
            {{ $producto === 'despacho'
                ? __('Entraste como :nombre. :app podrá usar la contabilidad de los clientes de tu despacho con tus mismos permisos.', ['nombre' => auth()->user()->name, 'app' => $cliente->nombre])
                : __('Entraste como :nombre. :app podrá usar el ERP de tu empresa con tus mismos permisos: sólo los módulos de tu plan y tu perfil.', ['nombre' => auth()->user()->name, 'app' => $cliente->nombre]) }}
        </p>

        @if($sinAcceso)
            <p class="text-sm text-red-600 mb-4">{{ $producto === 'despacho' ? __('Tu cuenta no tiene el despacho contable (revisa tu plan o tu perfil).') : __('Tu plan o tu perfil no incluye ningún módulo que se pueda conectar.') }}</p>
        @endif

        <form method="POST" action="{{ route('oauth.decidir') }}" class="space-y-5">
            @csrf
            @foreach($parametros as $clave => $valor)
                <input type="hidden" name="{{ $clave }}" value="{{ $valor }}">
            @endforeach

            <fieldset class="space-y-3" @disabled($sinAcceso)>
                @foreach($opciones as $valor => [$titulo, $detalle])
                    <label class="flex gap-3 p-3 rounded-xl border border-gray-200 cursor-pointer has-[:checked]:border-blue-500 has-[:checked]:bg-blue-50">
                        <input type="radio" name="alcance" value="{{ $valor }}" @checked($alcance === $valor) class="mt-1">
                        <span>
                            <span class="block text-sm font-medium text-gray-900">{{ $titulo }}</span>
                            <span class="block text-xs text-gray-500">{{ $detalle }}</span>
                        </span>
                    </label>
                @endforeach
            </fieldset>

            <p class="text-xs text-gray-500">{{ $producto === 'despacho'
                ? __('No presenta declaraciones ni manda nada al SAT. Al terminar te regresa a :destino.', ['destino' => $destino])
                : __('No timbra, no cancela ni cobra, y sólo manda un correo del CRM si se lo pides. Al terminar te regresa a :destino.', ['destino' => $destino]) }}</p>

            <div class="flex gap-3">
                <button name="decision" value="cancelar" class="flex-1 px-4 py-2.5 rounded-xl border border-gray-300 text-gray-700 font-medium">{{ __('Cancelar') }}</button>
                <button name="decision" value="permitir" @disabled($sinAcceso) class="flex-1 disabled:opacity-50 px-4 py-2.5 rounded-xl bg-blue-600 text-white font-medium">{{ __('Permitir') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
