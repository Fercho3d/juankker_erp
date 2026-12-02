@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="max-w-xl mx-auto px-4 py-10">
    <h1 class="text-2xl font-bold text-gray-900 mb-1">{{ __('Verificación en dos pasos') }}</h1>
    <p class="text-sm text-gray-500 mb-6">{{ __('Además de tu contraseña, te pedimos un código de 6 dígitos de una app en tu celular. Si alguien obtiene tu contraseña, sin tu celular no puede entrar.') }}</p>

    @if(session('status'))
        <div class="mb-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
    @endif

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
    @if($user->tieneDosPasos())
        <p class="text-sm font-semibold text-emerald-700 mb-1">✓ {{ __('Activa desde el :fecha', ['fecha' => $user->dos_pasos_at->format('d/m/Y')]) }}</p>
        <p class="text-sm text-gray-500 mb-6">{{ __('Cada vez que entres te pediremos el código de tu app, y también antes de usar tu e.firma.') }}</p>

        <h2 class="text-sm font-bold text-gray-900 mb-2">{{ __('Desactivar') }}</h2>
        @if($conEfirma)
            <p class="text-sm text-gray-500">{{ __('Tienes una e.firma guardada. Para desactivar la verificación en dos pasos primero elimínala desde Descarga SAT.') }}</p>
        @else
            <form method="POST" action="{{ route('dos-pasos.desactivar') }}" class="space-y-3">
                @csrf @method('DELETE')
                <input name="current_password" type="password" required placeholder="{{ __('Contraseña actual') }}" autocomplete="current-password"
                       class="w-full px-4 py-2.5 rounded-xl border border-gray-300 outline-none">
                <input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required placeholder="{{ __('Código de 6 dígitos') }}"
                       class="w-full px-4 py-2.5 rounded-xl border border-gray-300 outline-none tracking-widest">
                @error('codigo')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                @error('current_password')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                <button class="px-4 py-2 rounded-xl border border-red-300 text-red-600 text-sm font-semibold hover:bg-red-50">{{ __('Desactivar verificación en dos pasos') }}</button>
            </form>
        @endif
    @else
        <ol class="text-sm text-gray-600 space-y-2 mb-5 list-decimal pl-5">
            <li>{{ __('Instala en tu celular Google Authenticator, Microsoft Authenticator o Authy.') }}</li>
            <li>{{ __('En la app, agrega una cuenta y escanea este código:') }}</li>
        </ol>
        <div class="flex flex-col items-center gap-2 mb-5">
            <div class="bg-white p-2 rounded-xl border border-gray-200">{!! $qr !!}</div>
            <p class="text-xs text-gray-500">{{ __('¿No puedes escanear? Escribe esta clave:') }}</p>
            <code class="text-sm font-mono text-gray-900 break-all text-center">{{ trim(chunk_split($secreto, 4, ' ')) }}</code>
        </div>
        <form method="POST" action="{{ route('dos-pasos.activar') }}" class="space-y-3">
            @csrf
            <label class="block text-sm font-medium text-gray-700">{{ __('3. Escribe el código que muestra la app') }}</label>
            <input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus placeholder="123456"
                   class="w-full px-4 py-2.5 rounded-xl border border-gray-300 outline-none tracking-widest text-lg">
            @error('codigo')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <button class="w-full py-2.5 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700">{{ __('Activar') }}</button>
        </form>
        <p class="text-xs text-gray-500 mt-4">{{ __('Si cambias o pierdes tu celular, escríbenos a :correo para restablecerla después de confirmar tu identidad.', ['correo' => config('legal.correo')]) }}</p>
    @endif
    </div>
</div>
@endsection
