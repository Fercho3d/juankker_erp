@extends('portal.layout')

@section('contenido')
<div class="max-w-md mx-auto mt-10 bg-white border border-gray-200 rounded-2xl p-6">
    <h1 class="text-xl font-bold">{{ __('Consulta tu contabilidad') }}</h1>
    <p class="text-sm text-gray-500 mt-1 mb-5">{{ __('Escribe el correo con el que tu contador te dio acceso. Te mandaremos un enlace para entrar, sin contraseña.') }}</p>
    <form method="POST" action="{{ route('portal.pedir') }}" class="space-y-3">@csrf
        <input type="email" name="email" value="{{ old('email') }}" required autofocus maxlength="190" placeholder="{{ __('tu@correo.com') }}"
               class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
        <button class="w-full px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">{{ __('Mandarme el enlace') }}</button>
    </form>
</div>
@endsection
