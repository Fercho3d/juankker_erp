@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="min-h-[80vh] flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-sm border border-gray-200 p-8">
        <h1 class="text-2xl font-bold text-gray-900 mb-1">{{ __('Iniciar sesión') }}</h1>
        <p class="text-sm text-gray-500 mb-6">{{ __('Accede a tu ERP de Juancker.') }}</p>

        @if(session('status'))
            <div class="mb-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('login') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Correo') }}</label>
                <input name="email" type="email" value="{{ old('email') }}" required autofocus
                       class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 outline-none">
                @error('email')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Contraseña') }}</label>
                <div class="relative">
                <input name="password" type="password" required
                       class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 outline-none pr-12">
                @include('partials.password-toggle')
                </div>
            </div>
            <div class="flex items-center justify-between text-sm">
                <label class="flex items-center gap-2 text-gray-600"><input type="checkbox" name="remember"> {{ __('Mantener sesión') }}</label>
                <a href="{{ route('password.request') }}" class="text-blue-600 hover:underline">{{ __('¿Olvidaste tu contraseña?') }}</a>
            </div>
            @include('partials.turnstile')
            <button class="w-full py-2.5 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 transition">{{ __('Entrar') }}</button>
        </form>

        <div class="flex items-center gap-3 my-5 text-xs text-gray-400"><span class="flex-1 border-t border-gray-200"></span>{{ __('o') }}<span class="flex-1 border-t border-gray-200"></span></div>
        <a href="{{ route('login.codigo') }}" class="block w-full py-2.5 rounded-xl border border-gray-300 text-center text-gray-700 font-semibold hover:border-gray-400 transition">{{ __('Entrar con un código al correo') }}</a>

        <p class="text-sm text-gray-500 mt-6 text-center">{{ __('¿No tienes cuenta?') }}
            <a href="{{ route('register') }}" class="text-blue-600 font-semibold hover:underline">{{ __('Prueba 14 días gratis') }}</a>
        </p>
    </div>
</div>
@endsection
