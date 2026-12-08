@extends('emails.layout', ['title' => 'Pendientes del despacho'])

@php
    $mes = \Illuminate\Support\Carbon::create($ejercicio, $periodo, 1)->locale('es')->translatedFormat('F Y');
    $faltan = $clientes->whereNull('declaracion');
    $colores = ['alta' => '#b91c1c', 'media' => '#b45309', 'baja' => '#64748b'];
@endphp

@section('content')
    <h1 style="font-size:22px;margin:0 0 12px;">Pendientes de {{ $mes }}</h1>
    <p style="margin:0 0 16px;color:#475569;">
        Hola {{ $user->name }}.
        @if($faltan->isNotEmpty())
            Faltan <strong>{{ $faltan->count() }} de {{ $clientes->count() }}</strong> declaraciones de {{ $mes }}; vencen el <strong>{{ $vence->format('d/m/Y') }}</strong>.
        @else
            Ya están presentadas las {{ $clientes->count() }} declaraciones de {{ $mes }}; quedan estos pendientes:
        @endif
    </p>
    <table style="width:100%;border-collapse:collapse;margin:0 0 20px;font-size:14px;">
        @foreach($clientes as $fila)
            @continue($fila['declaracion'] && empty($fila['alertas']))
            <tr style="border-top:1px solid #e2e8f0;">
                <td style="padding:10px 0;vertical-align:top;">
                    <strong>{{ $fila['contribuyente']->razon_social }}</strong>
                    <span style="color:#64748b;font-size:12px;">{{ $fila['contribuyente']->rfc }}</span><br>
                    @foreach($fila['alertas'] as $a)
                        <span style="color:{{ $colores[$a['nivel']] }};font-size:13px;">• {{ $a['texto'] }}</span><br>
                    @endforeach
                </td>
                <td style="padding:10px 0;text-align:right;vertical-align:top;white-space:nowrap;font-size:13px;">
                    @if($fila['declaracion'])
                        <span style="color:#047857;">Presentada</span>
                    @else
                        <span style="color:#b45309;font-weight:600;">Por presentar</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
    <div style="text-align:center;margin:28px 0;">
        <a href="{{ route('despacho.index') }}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:600;padding:13px 28px;border-radius:10px;">Ver el tablero del despacho</a>
    </div>
    <p style="margin:0;color:#94a3b8;font-size:13px;">Llega los días 10 y 15 porque lo pediste en el despacho; ahí mismo lo puedes apagar.</p>
@endsection
