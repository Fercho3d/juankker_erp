@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="min-h-[80vh] flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-sm border border-gray-200 p-8">
        <h1 class="text-2xl font-bold text-gray-900 mb-1">{{ __('Verificación en dos pasos') }}</h1>
        <p class="text-sm text-gray-500 mb-6">{{ __('Escribe el código de 6 dígitos que muestra tu app de autenticación.') }}</p>
        <form method="POST" action="{{ route('login.dos-pasos') }}" class="space-y-4">
            @csrf
            <input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus placeholder="123456"
                   class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 outline-none tracking-widest text-lg text-center">
            @error('codigo')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <button class="w-full py-2.5 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 transition">{{ __('Entrar') }}</button>
        </form>
        <p class="text-xs text-gray-500 mt-6 text-center">{{ __('¿Perdiste tu celular? Escríbenos a :correo.', ['correo' => config('legal.correo')]) }}</p>
    </div>
</div>
@endsection
