@extends('emails.layout', ['title' => 'Contestó un prospecto'])

@section('content')
    <h1 style="font-size:20px;margin:0 0 6px;">{{ $lead->empresa ?: $lead->nombre }} te contestó</h1>
    @if ($lead->municipio)<p style="margin:0 0 12px;color:#64748b;font-size:14px;">{{ $lead->municipio }}</p>@endif
    <p style="margin:0 0 18px;color:#64748b;font-size:14px;">Entre más rápido respondas, mejor.</p>
    <table role="presentation" cellpadding="6" style="font-size:14px;color:#334155;margin-bottom:16px;">
        <tr><td style="color:#64748b;">De:</td><td>{{ $de }}</td></tr>
        <tr><td style="color:#64748b;">Asunto:</td><td>{{ $asunto }}</td></tr>
        @if ($lead->telefono)
            <tr><td style="color:#64748b;">Teléfono:</td><td>{{ $lead->telefono }}</td></tr>
        @endif
    </table>
    <div style="background:#f1f5f9;border-left:3px solid #2563eb;padding:14px 16px;font-size:14px;color:#1e293b;white-space:pre-line;">{{ \Illuminate\Support\Str::limit($texto, 1500) }}</div>
    <p style="margin:22px 0 0;">
        <a href="{{ route('crm.leads.show', $lead) }}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:600;padding:10px 18px;border-radius:8px;">Abrir su ficha</a>
    </p>
@endsection
