@extends('layouts.app')
@section('seo_titulo', __('Herramientas fiscales gratis: lista 69-B, aguinaldo, declaración anual · Juancker'))
@section('seo_descripcion', __('Consulta la lista 69-B del SAT, calcula tu aguinaldo y tu declaración anual, revisa el calendario fiscal, el tipo de cambio del DOF y el INPC. Gratis y sin registrarte.'))
@push('seo')<link rel="canonical" href="{{ route('herramientas.index') }}">@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="max-w-5xl mx-auto px-5 py-10">
    @include('herramientas._migas')
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900">{{ __('Herramientas fiscales gratis') }}</h1>
    <p class="text-gray-500 mt-3 max-w-2xl">{{ __('Para contadores, empresarios y trabajadores en México. Sin registrarte y con datos oficiales del SAT, el DOF, el INEGI y el Banco de México.') }}</p>
    <div class="grid sm:grid-cols-2 gap-4 mt-8">
        @foreach(\App\Http\Controllers\HerramientasController::lista() as [$ruta, $icono, $titulo, $texto])
            <a href="{{ route($ruta) }}" class="block rounded-2xl border border-gray-200 bg-white p-6 hover:border-blue-400 hover:shadow-sm">
                <span class="text-3xl" aria-hidden="true">{{ $icono }}</span>
                <h2 class="text-lg font-semibold text-gray-900 mt-2">{{ $titulo }}</h2>
                <p class="text-gray-500 mt-1">{{ $texto }}</p>
            </a>
        @endforeach
    </div>
    @include('herramientas._pie', ['sinLista' => true])
</div>
@endsection
