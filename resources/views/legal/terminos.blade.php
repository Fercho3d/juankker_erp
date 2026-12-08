@extends('legal._pagina')
@section('titulo', 'Términos y condiciones del servicio')

@section('texto')
@php($n = config('legal.nombre_comercial'))
<p>Estos términos regulan el uso de ERP Juancker (<a href="https://erp.juancker.com">erp.juancker.com</a>) y de los servicios relacionados que ofrece {{ config('legal.responsable') }}, con nombre comercial {{ $n }} ("{{ $n }}"). Al crear una cuenta o contratar un plan, la empresa que se registra ("el Cliente") los acepta.</p>

<h2>1. El servicio</h2>
<p>ERP Juancker es un sistema en la nube para administrar inventario, compras, ventas, punto de venta, facturación electrónica CFDI 4.0, clientes (CRM) y otros módulos, incluidos asistentes de inteligencia artificial. Los módulos disponibles dependen del plan contratado y se describen en la página de <a href="{{ route('pricing') }}">precios</a>.</p>

<h2>2. Cuenta</h2>
<ul>
    <li>El Cliente es responsable de la veracidad de los datos de registro y de mantener seguras las contraseñas de sus usuarios.</li>
    <li>El Cliente decide qué usuarios invita y qué permisos les da, y responde por lo que hagan dentro de su cuenta.</li>
    <li>Las cuentas nuevas pueden incluir un periodo de prueba de {{ \App\Models\Organization::TRIAL_DAYS }} días sin costo del plan Básico; los demás planes se pagan desde la contratación. Al terminar, para seguir usando el sistema hay que contratar un plan de pago; mientras no se contrate, la cuenta queda en pausa y la información se conserva conforme a la sección 8.</li>
</ul>

<h2>3. Planes, precios y pago</h2>
<ul>
    <li>Los precios están en pesos mexicanos y no incluyen IVA, que se agrega al cobrar.</li>
    <li><b>Facturación electrónica:</b> es un adicional de cualquier plan. Se contrata como paquete anual de {{ number_format(config('services.pac.paquete.timbres')) }} timbres por ${{ number_format(config('services.pac.paquete.precio'), 0) }} más IVA, que se paga por adelantado al pedir la activación e incluye el alta del RFC, la configuración y soporte durante 12 meses. Cada factura o cancelación usa un timbre; el paquete vence al año de su activación y los timbres no usados no se acumulan.</li>
    <li>Los planes de pago se cobran por adelantado, cada mes o cada año, con tarjeta de crédito o débito a través de Stripe. {{ $n }} no recibe ni guarda los datos completos de la tarjeta.</li>
    <li>La suscripción se renueva automáticamente al final de cada periodo, al precio vigente del plan, hasta que el Cliente la cancele.</li>
    @if(\App\Models\Plan::ofertaHasta())
    <li><b>Oferta de lanzamiento:</b> las suscripciones contratadas a más tardar el {{ \App\Models\Plan::ofertaHastaTexto() }}, y las de empresas que se registraron a más tardar ese día aunque contraten después (por ejemplo, al terminar su prueba gratis), pagan el precio de lanzamiento publicado y lo conservan en sus renovaciones mientras sigan activas en el mismo plan y ciclo de pago. Si el Cliente cambia de plan o de ciclo, o cancela y vuelve a contratar después de esa fecha, aplica el precio regular vigente. El paquete de facturación electrónica no forma parte de la oferta.</li>
    @endif
    <li><b>Servidor dedicado:</b> para empresas que lo requieran, {{ $n }} puede instalar el sistema en un servidor exclusivo, con controles de seguridad adicionales. Su precio, nivel de servicio, respaldos y medidas de seguridad se pactan en un contrato aparte, que prevalece sobre estos términos en lo que regule.</li>
    <li>{{ $n }} puede cambiar los precios avisando al Cliente con al menos 30 días de anticipación; el nuevo precio aplica desde la siguiente renovación. Esto no afecta el precio de lanzamiento conservado conforme al punto anterior.</li>
</ul>

<h2>4. Cambios de plan</h2>
<ul>
    <li><b>Subir de plan:</b> entra de inmediato. Se descuenta lo que no se usó del plan anterior y se cobra la diferencia por los días que faltan del periodo.</li>
    <li><b>Bajar de plan:</b> el Cliente conserva el plan actual hasta el final del periodo pagado y el cambio aplica en la renovación.</li>
</ul>

<h2>5. Pagos rechazados</h2>
<p>Si un cobro de renovación es rechazado, Stripe lo reintenta y el Cliente conserva el acceso durante {{ config('services.stripe.gracia_dias') }} días. Si el pago no se completa, la cuenta queda en pausa hasta que se contrate de nuevo; la información se conserva conforme a la sección 8.</p>

<h2>6. Cancelación</h2>
<p>El Cliente puede cancelar en cualquier momento desde "Mi suscripción". La cancelación aplica al final del periodo pagado y no genera más cobros. Los detalles están en la política de <a href="{{ route('legal.cancelaciones') }}">cancelaciones y reembolsos</a>.</p>

<h2>7. Facturación (CFDI)</h2>
<p>El Cliente puede solicitar la factura CFDI de cada pago escribiendo a <a href="mailto:{{ config('legal.correo') }}">{{ config('legal.correo') }}</a> con su constancia de situación fiscal, dentro del mismo mes del pago. Los pagos sin factura solicitada se incluyen en la factura global a público en general.</p>

<h2>8. Información del Cliente</h2>
<ul>
    <li>La información que el Cliente captura (productos, ventas, clientes, documentos) es suya. {{ $n }} la trata sólo para prestar el servicio, conforme al <a href="{{ route('legal.privacidad') }}">aviso de privacidad</a>.</li>
    <li>Respecto de los datos personales de los clientes y contactos del Cliente, el Cliente es el responsable y {{ $n }} actúa como encargado.</li>
    <li>Se hacen respaldos periódicos. Si el Cliente cancela, puede pedir una copia de su información dentro de los 60 días siguientes; después puede eliminarse.</li>
</ul>

<h2>9. Seguridad de la información</h2>
<p>{{ $n }} protege la información del Cliente con estas medidas:</p>
<ul>
    <li>Conexiones cifradas (HTTPS) y contraseñas guardadas con un algoritmo de un solo sentido, que nadie, ni el personal de {{ $n }}, puede leer.</li>
    <li>La e.firma, los certificados de sello digital y las credenciales de facturación se cifran con una llave independiente, guardada fuera de la base de datos, del código y de los respaldos.</li>
    <li>Cada empresa ve sólo su información; el aislamiento entre cuentas se revisa con pruebas automáticas.</li>
    <li>Verificación en dos pasos (obligatoria para usar la e.firma), límite de dispositivos por usuario, bloqueo temporal tras intentos fallidos de acceso y registro de la actividad de la cuenta.</li>
    <li>Respaldo diario de la base de datos y de los archivos, con 14 días de historia.</li>
</ul>
<p>Ningún sistema conectado a internet está libre de riesgos. Estas medidas reducen la probabilidad y el impacto de un incidente, pero no lo hacen imposible.</p>

<h2>10. Incidentes de seguridad</h2>
<p>Si {{ $n }} detecta o le reportan un acceso no autorizado, una filtración, un ataque o cualquier hecho que pueda comprometer la información del Cliente (un "incidente"), hace lo siguiente:</p>
<ol>
    <li><b>Contención:</b> de inmediato corta el acceso no autorizado: cierra sesiones, revoca tokens y conexiones con otros sistemas, cambia llaves y contraseñas del servidor y, si hace falta para proteger la información, suspende el servicio temporalmente.</li>
    <li><b>Investigación:</b> determina qué pasó, desde cuándo, qué cuentas e información se vieron afectadas y si la causa sigue activa.</li>
    <li><b>Aviso al Cliente:</b> en cuanto confirme que el incidente afecta su información, y a más tardar dentro de las 72 horas siguientes, avisa por correo al titular de la cuenta qué ocurrió, qué información se comprometió, qué medidas se tomaron y qué le recomienda hacer. Si después se conocen más datos, se le informan.</li>
    <li><b>e.firma y sellos:</b> si se comprometió la e.firma o el certificado de sello digital del Cliente, se borran del sistema y se le avisa para que los revoque y tramite otros ante el SAT; {{ $n }} no puede revocarlos por él.</li>
    <li><b>Restauración:</b> si se dañó o borró información, se restaura desde el último respaldo íntegro; lo capturado después de ese respaldo podría tener que capturarse de nuevo.</li>
    <li><b>Informe:</b> al cerrar el incidente, {{ $n }} entrega al Cliente que lo pida un informe con la causa, el alcance y las medidas tomadas para evitar que se repita.</li>
</ol>
<p>Respecto de los datos personales de los clientes y contactos del Cliente, el Cliente, como responsable, es quien informa a los titulares cuando la ley lo exige; {{ $n }} le entrega la información que tenga del incidente para hacerlo. {{ $n }} puede denunciar el incidente ante las autoridades y colaborar con ellas.</p>
<p><b>Lo que corresponde al Cliente:</b></p>
<ul>
    <li>Cuidar las contraseñas, no compartirlas, activar la verificación en dos pasos, dar a cada usuario sólo los permisos que necesita y quitar el acceso a quien deje la empresa.</li>
    <li>Avisar de inmediato a <a href="mailto:{{ config('legal.correo') }}">{{ config('legal.correo') }}</a> si sospecha que alguien entró a su cuenta.</li>
    <li>{{ $n }} no responde por accesos hechos con las contraseñas, correos, dispositivos o tokens del Cliente o de sus usuarios (por ejemplo, por contraseñas robadas, engaños por correo o equipos infectados), ni por la información que el Cliente comparta fuera del sistema.</li>
</ul>
<p>Cuando un incidente se deba a una falla de {{ $n }}, su responsabilidad se rige por la sección 14.</p>

<h2>11. Inteligencia artificial y créditos</h2>
<ul>
    <li>Los asistentes de inteligencia artificial generan respuestas automáticas que pueden contener errores. El Cliente debe revisar la información importante (precios, cantidades, fechas) antes de usarla.</li>
    <li>El uso de inteligencia artificial puede requerir créditos, que se compran por paquete o recarga. Los créditos incluidos en un paquete mensual vencen al terminar el mes; los de una recarga no vencen mientras la cuenta esté activa. Los créditos no son reembolsables ni canjeables por dinero.</li>
    <li>Para prestar estas funciones, el texto de las conversaciones se envía a proveedores de modelos de inteligencia artificial, como se indica en el aviso de privacidad.</li>
</ul>

<h2>12. Uso aceptable</h2>
<p>El Cliente no debe usar el servicio para actividades ilícitas, enviar spam, intentar acceder a cuentas de otros, ni interferir con el funcionamiento del sistema. {{ $n }} puede suspender una cuenta que incumpla estos términos.</p>

<h2>13. Disponibilidad y soporte</h2>
<p>{{ $n }} procura que el servicio esté disponible de forma continua, pero puede haber interrupciones por mantenimiento o causas ajenas. El soporte se da por correo y WhatsApp de lunes a viernes, de 9:00 a 17:00 horas (hora del centro de México), salvo días festivos oficiales. Los mensajes recibidos fuera de ese horario se atienden el siguiente día hábil.</p>

<h2>14. Responsabilidad</h2>
<p>En la medida que lo permita la ley, la responsabilidad total de {{ $n }} frente al Cliente se limita al monto pagado por el Cliente en los 12 meses anteriores al hecho que la origine. {{ $n }} no responde por pérdidas indirectas ni por decisiones tomadas con base en la información del sistema.</p>

<h2>15. Cambios a estos términos</h2>
<p>{{ $n }} puede actualizar estos términos. Los cambios importantes se avisarán por correo o dentro del sistema con al menos 15 días de anticipación.</p>

<h2>16. Ley aplicable</h2>
<p>Estos términos se rigen por las leyes de los Estados Unidos Mexicanos. Para cualquier controversia, las partes se someten a los tribunales de Aguascalientes, Aguascalientes, sin perjuicio de los derechos que la Ley Federal de Protección al Consumidor otorgue al Cliente.</p>
@endsection
