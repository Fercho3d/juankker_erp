@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="min-h-[80vh] flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-sm border border-gray-200 p-8">
        <h1 class="text-2xl font-bold text-gray-900 mb-1">{{ __('Escribe tu código') }}</h1>
        <p class="text-sm text-gray-500 mb-6">{{ __('El de 6 dígitos que llegó a :e. Vence en :m minutos.', ['e' => $email, 'm' => \App\Http\Controllers\LoginCodigoController::MINUTOS]) }}</p>

        @if(session('status'))
            <div class="mb-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('login.codigo.verificar') }}" class="space-y-4">
            @csrf
            <input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus placeholder="123456"
                   class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 outline-none tracking-widest text-lg text-center">
            @error('codigo')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <button class="w-full py-2.5 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 transition">{{ __('Entrar') }}</button>
        </form>

        <p class="text-sm text-gray-500 mt-6 text-center">{{ __('¿No llegó?') }}
            <a href="{{ route('login.codigo') }}" class="text-blue-600 hover:underline">{{ __('Pide otro') }}</a> ·
            <a href="{{ route('login') }}" class="text-blue-600 hover:underline">{{ __('Entrar con contraseña') }}</a></p>
    </div>
</div>
@endsection
