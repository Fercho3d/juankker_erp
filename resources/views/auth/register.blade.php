@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="min-h-[80vh] flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-sm border border-gray-200 p-8">
        @if($planAContratar ?? null)
            <span class="inline-block px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold mb-3">{{ __('Plan :plan', ['plan' => __($planAContratar->name)]) }}</span>
            <h1 class="text-2xl font-bold text-gray-900 mb-1">{{ __('Crea tu cuenta') }}</h1>
            <p class="text-sm text-gray-500 mb-6">{{ __('Al verificar tu correo pasas directo al pago del plan :plan.', ['plan' => __($planAContratar->name)]) }}</p>
        @else
            <span class="inline-block px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold mb-3">{{ __('Plan Básico · 14 días gratis · sin tarjeta') }}</span>
            <h1 class="text-2xl font-bold text-gray-900 mb-1">{{ __('Crea tu cuenta') }}</h1>
            <p class="text-sm text-gray-500 mb-6">{{ __('Empieza a administrar tu empresa con el ERP de Juancker.') }}</p>
        @endif

        <form method="POST" action="{{ route('register') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Tu nombre') }}</label>
                <input name="name" value="{{ old('name') }}" required class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 outline-none">
                @error('name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Nombre de la empresa') }}</label>
                <input name="organization_name" value="{{ old('organization_name') }}" required class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 outline-none">
                @error('organization_name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Correo') }}</label>
                <input name="email" type="email" value="{{ old('email') }}" required class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 outline-none">
                @error('email')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Contraseña') }}</label>
                <div class="relative">
                <input name="password" type="password" required class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 outline-none pr-12">
                @include('partials.password-toggle')
                </div>
                <p class="text-xs text-gray-400 mt-1">{{ __('Mínimo 8 caracteres, con mayúsculas, minúsculas y números.') }}</p>
                @error('password')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Confirmar contraseña') }}</label>
                <div class="relative">
                <input name="password_confirmation" type="password" required class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 outline-none pr-12">
                @include('partials.password-toggle')
                </div>
            </div>
            @include('partials.turnstile')
            <button class="w-full py-2.5 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 transition">{{ __('Crear cuenta gratis') }}</button>
            <p class="text-xs text-gray-500 text-center">{!! __('Al crear tu cuenta aceptas los :terminos y el :aviso.', [
                'terminos' => '<a href="'.route('legal.terminos').'" class="underline" target="_blank">'.e(__('Términos y condiciones')).'</a>',
                'aviso' => '<a href="'.route('legal.privacidad').'" class="underline" target="_blank">'.e(__('Aviso de privacidad')).'</a>',
            ]) !!}</p>
        </form>

        <p class="text-sm text-gray-500 mt-6 text-center">{{ __('¿Ya tienes cuenta?') }}
            <a href="{{ route('login') }}" class="text-blue-600 font-semibold hover:underline">{{ __('Inicia sesión') }}</a>
        </p>
    </div>
</div>
@endsection
