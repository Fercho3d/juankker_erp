@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="min-h-[70vh] flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-sm border border-gray-200 p-8">
        <h1 class="text-xl font-bold text-gray-900 mb-1">🔒 {{ __('Confirma que eres tú') }}</h1>
        <p class="text-sm text-gray-500 mb-6">{{ __('Tu e.firma es tu firma legal ante el SAT. Antes de usarla o subirla escribe el código de tu app de autenticación. La confirmación dura :n minutos.', ['n' => \App\Http\Middleware\EfirmaProtegida::MINUTOS]) }}</p>
        <form method="POST" action="{{ route('sat.confirmar') }}" class="space-y-4">
            @csrf
            <input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus placeholder="123456"
                   class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 outline-none tracking-widest text-lg text-center">
            @error('codigo')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            @include('partials.turnstile')
            @error('cf-turnstile-response')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <button class="w-full py-2.5 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 transition">{{ __('Confirmar') }}</button>
        </form>
    </div>
</div>
@endsection
