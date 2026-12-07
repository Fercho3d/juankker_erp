@extends('portal.layout')

@section('contenido')
<h1 class="text-xl font-bold mb-4">{{ __('Elige la empresa') }}</h1>
<div class="grid sm:grid-cols-2 gap-3">
    @foreach($accesos as $a)
        <a href="{{ route('portal.show', $a->contribuyente_id) }}" class="block bg-white border border-gray-200 rounded-xl p-4 hover:border-indigo-400">
            <div class="font-semibold text-gray-900">{{ $a->contribuyente->razon_social }}</div>
            <div class="text-sm text-gray-500">{{ $a->contribuyente->rfc }} · {{ __('Contabilidad de :d', ['d' => $a->organization->name]) }}</div>
        </a>
    @endforeach
</div>
@endsection
