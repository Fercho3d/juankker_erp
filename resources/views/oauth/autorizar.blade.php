@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="min-h-[80vh] flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-sm border border-gray-200 p-8">
        <h1 class="text-2xl font-bold text-gray-900 mb-1">{{ __('Conectar :app con tu CRM', ['app' => $cliente->nombre]) }}</h1>
        <p class="text-sm text-gray-500 mb-6">
            {{ __('Entraste como :nombre. :app podrá usar el CRM de tu empresa con tus mismos permisos.', ['nombre' => auth()->user()->name, 'app' => $cliente->nombre]) }}
        </p>

        <form method="POST" action="{{ route('oauth.decidir') }}" class="space-y-5">
            @csrf
            @foreach($parametros as $clave => $valor)
                <input type="hidden" name="{{ $clave }}" value="{{ $valor }}">
            @endforeach

            <fieldset class="space-y-3">
                <label class="flex gap-3 p-3 rounded-xl border border-gray-200 cursor-pointer has-[:checked]:border-blue-500 has-[:checked]:bg-blue-50">
                    <input type="radio" name="alcance" value="crm" @checked($alcance === 'crm') class="mt-1">
                    <span>
                        <span class="block text-sm font-medium text-gray-900">{{ __('Consultar y hacer cambios') }}</span>
                        <span class="block text-xs text-gray-500">{{ __('Ver prospectos y respuestas, anotar actividades, mover de etapa, dejar borradores y armar muestras web.') }}</span>
                    </span>
                </label>
                <label class="flex gap-3 p-3 rounded-xl border border-gray-200 cursor-pointer has-[:checked]:border-blue-500 has-[:checked]:bg-blue-50">
                    <input type="radio" name="alcance" value="crm:leer" @checked($alcance === 'crm:leer') class="mt-1">
                    <span>
                        <span class="block text-sm font-medium text-gray-900">{{ __('Sólo consultar') }}</span>
                        <span class="block text-xs text-gray-500">{{ __('Ver el embudo, los prospectos y las respuestas, sin cambiar nada.') }}</span>
                    </span>
                </label>
            </fieldset>

            <p class="text-xs text-gray-500">{{ __('Nunca manda correos. Al terminar te regresa a :destino.', ['destino' => $destino]) }}</p>

            <div class="flex gap-3">
                <button name="decision" value="cancelar" class="flex-1 px-4 py-2.5 rounded-xl border border-gray-300 text-gray-700 font-medium">{{ __('Cancelar') }}</button>
                <button name="decision" value="permitir" class="flex-1 px-4 py-2.5 rounded-xl bg-blue-600 text-white font-medium">{{ __('Permitir') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
