@extends('legal._pagina')
@section('titulo', 'Cancelaciones y reembolsos')

@section('texto')
@php($n = config('legal.nombre_comercial'))
<h2>Cómo cancelar</h2>
<p>Entre a ERP Juancker → <b>Mi suscripción</b> y elija <b>Pasar al gratuito</b>, o use <b>Tarjeta, facturas y pagos</b> y cancele desde el portal de Stripe. También puede pedirlo escribiendo a <a href="mailto:{{ config('legal.correo') }}">{{ config('legal.correo') }}</a>.</p>

<h2>Qué pasa al cancelar</h2>
<ul>
    <li>La suscripción no se renueva y no hay más cobros.</li>
    <li>Conserva su plan y todas sus funciones hasta el último día del periodo que ya pagó.</li>
    <li>Después, la cuenta pasa al plan gratuito. Su información se conserva y puede volver a contratar cuando quiera.</li>
    <li>Puede deshacer la cancelación antes de que termine el periodo con <b>Seguir con mi plan</b>.</li>
</ul>

<h2>Reembolsos</h2>
<ul>
    <li><b>Primer pago:</b> si no queda satisfecho, puede pedir el reembolso completo de su primer pago dentro de los 7 días naturales siguientes.</li>
    <li><b>Cobros por error:</b> si se le cobró dos veces o un monto que no corresponde, se lo reembolsamos completo.</li>
    <li><b>Periodos en curso:</b> fuera de esos casos, no hay reembolsos parciales por cancelar a mitad de un periodo; conserva el servicio hasta que termine.</li>
    <li><b>Créditos de inteligencia artificial:</b> no son reembolsables una vez comprados.</li>
</ul>
<p>Los reembolsos se hacen a la misma tarjeta con la que se pagó. Según el banco, pueden tardar de 5 a 10 días hábiles en reflejarse.</p>

<h2>Cómo pedir un reembolso</h2>
<p>Escriba a <a href="mailto:{{ config('legal.correo') }}">{{ config('legal.correo') }}</a> o al WhatsApp {{ config('legal.telefono') }} con el nombre de su empresa y la fecha del cobro. Respondemos en un máximo de 3 días hábiles.</p>
@endsection
