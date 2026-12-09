@extends('emails.layout', ['title' => __('Calendario fiscal')])

@section('content')
    @if($confirmar)
        <h1 style="font-size:22px;margin:0 0 12px;">{{ __('Confirma tu calendario fiscal') }}</h1>
        <p style="margin:0 0 16px;color:#475569;">{{ __('Pediste recibir cada mes las fechas límite del SAT, el IMSS y el INFONAVIT. Confirma con el botón; si no fuiste tú, ignora este correo y no te escribiremos.') }}</p>
        <div style="text-align:center;margin:28px 0;">
            <a href="{{ $confirmar }}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:600;padding:14px 28px;border-radius:10px;">{{ __('Confirmar') }}</a>
        </div>
    @else
        <h1 style="font-size:22px;margin:0 0 12px;">{{ __('Lo que vence en :mes', ['mes' => $mes]) }}</h1>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px;">
            @foreach($obligaciones as $o)
                <tr>
                    <td style="padding:10px 12px 10px 0;vertical-align:top;white-space:nowrap;font-weight:700;color:#1e3a8a;">{{ $o['fecha']->day }} {{ \App\Support\Herramientas\CalendarioFiscal::mes($o['fecha']->month) }}</td>
                    <td style="padding:10px 0;border-bottom:1px solid #e2e8f0;">
                        <strong>{{ $o['titulo'] }}</strong><br>
                        <span style="color:#64748b;font-size:13px;">{{ $o['detalle'] }}</span>
                    </td>
                </tr>
            @endforeach
        </table>
        <p style="margin:0 0 16px;color:#475569;">{{ __('El calendario completo está en :u', ['u' => route('herramientas.calendario')]) }}</p>
        <p style="margin:0 0 16px;color:#475569;">{{ __('¿Llevas la contabilidad de varios clientes? Juancker descarga sus CFDI del SAT, arma las pólizas y te avisa qué declaraciones faltan.') }} <a href="{{ route('welcome') }}#despacho" style="color:#2563eb;">{{ __('Conócelo') }}</a></p>
        <p style="margin:0;color:#94a3b8;font-size:12px;">{{ __('Es una guía general; confirma tus fechas con tu contador.') }} <a href="{{ $baja }}" style="color:#94a3b8;">{{ __('Darme de baja') }}</a></p>
    @endif
@endsection
