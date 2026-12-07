@extends('emails.layout', ['title' => __('Portal de tu contabilidad')])

@section('content')
    @if($invitacion)
        <h1 style="font-size:22px;margin:0 0 12px;">{{ __('Hola, :n', ['n' => $invitacion->nombre]) }}</h1>
        <p style="margin:0 0 16px;color:#475569;">{{ __(':d, que lleva la contabilidad de :c, te dio acceso para consultarla en línea: estado de resultados, balance, impuestos del mes y tus facturas.', ['d' => $despacho, 'c' => $invitacion->contribuyente->razon_social]) }}</p>
    @else
        <h1 style="font-size:22px;margin:0 0 12px;">{{ __('Entra al portal de tu contabilidad') }}</h1>
    @endif
    <p style="margin:0 0 20px;color:#475569;">{{ $vigencia >= 60 ? __('El botón sirve una sola vez y vence en :h horas.', ['h' => intdiv($vigencia, 60)]) : __('El botón sirve una sola vez y vence en :m minutos.', ['m' => $vigencia]) }}</p>
    <div style="text-align:center;margin:28px 0;">
        <a href="{{ $enlace }}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:600;padding:14px 28px;border-radius:10px;">{{ __('Ver mi contabilidad') }}</a>
    </div>
    <p style="margin:0 0 8px;color:#94a3b8;font-size:13px;">{{ __('Después, para entrar otra vez, abre :u y escribe este correo: te llegará un enlace nuevo.', ['u' => route('portal.login')]) }}</p>
    <p style="margin:0;color:#94a3b8;font-size:13px;">{{ __('Si no esperabas este correo, ignóralo.') }}</p>
@endsection
