@extends('legal._pagina')
@section('titulo', 'Aviso de privacidad')
@section('actualizado', '9 de diciembre de 2026')

@section('texto')
@php($n = config('legal.nombre_comercial'))
<p>Conforme a la Ley Federal de Protección de Datos Personales en Posesión de los Particulares (LFPDPPP), {{ config('legal.responsable') }}, con nombre comercial {{ $n }} y domicilio en {{ config('legal.domicilio') }}, es responsable del tratamiento de los datos personales que se describen en este aviso.</p>

<h2>1. Datos que recabamos</h2>
<ul>
    <li><b>De contacto y cuenta:</b> nombre, correo electrónico, teléfono, nombre de la empresa y contraseña (guardada cifrada).</li>
    <li><b>De facturación:</b> RFC, razón social, régimen fiscal, domicilio fiscal y uso de CFDI, cuando se solicita factura.</li>
    <li><b>De pago:</b> los procesa Stripe. {{ $n }} sólo recibe el tipo y los últimos cuatro dígitos de la tarjeta, nunca el número completo.</li>
    <li><b>De uso:</b> dirección IP, navegador y registros de actividad dentro del sistema, para seguridad y soporte.</li>
    <li><b>Del calendario fiscal:</b> el correo electrónico de quien pide recibirlo, la fecha en que lo confirmó y la dirección IP desde la que lo pidió.</li>
</ul>
<p>Las herramientas gratuitas (lista 69-B, calculadoras de aguinaldo y de declaración anual, INPC y tipo de cambio) no guardan lo que usted escribe: el cálculo se hace al momento y no se asocia a ninguna persona.</p>
<p>No recabamos datos personales sensibles.</p>

<h2>2. Para qué los usamos</h2>
<p><b>Finalidades necesarias:</b> crear y administrar la cuenta, prestar el servicio contratado, cobrar las suscripciones, emitir facturas, dar soporte, enviar avisos sobre la cuenta y los pagos, y mantener la seguridad del sistema.</p>
<p><b>Finalidades adicionales:</b> enviar información de nuevas funciones y promociones, y hacer encuestas de satisfacción. El correo del calendario fiscal se usa sólo para mandarle, una vez al mes, las fechas límite y, en ese mismo correo, una mención de nuestros servicios; cada correo trae un enlace para darse de baja. Puede pedirnos en cualquier momento que dejemos de usar sus datos para estas finalidades escribiendo a <a href="mailto:{{ config('legal.correo') }}">{{ config('legal.correo') }}</a>; negarse no afecta el servicio.</p>

<h2>3. Con quién los compartimos</h2>
<p>Para prestar el servicio usamos proveedores que tratan datos por nuestra cuenta y bajo nuestras instrucciones:</p>
<ul>
    <li><b>Stripe</b>, para procesar los pagos.</li>
    <li><b>Amazon Web Services</b>, para hospedar el sistema y sus respaldos.</li>
    <li><b>Resend</b>, para enviar correos.</li>
    <li><b>Google (Google Analytics)</b>, para medir las visitas a nuestras páginas públicas.</li>
    <li><b>Anthropic</b> y, en su caso, otros proveedores de modelos de inteligencia artificial, cuando el Cliente usa funciones de inteligencia artificial.</li>
    <li><b>Meta (WhatsApp)</b>, cuando el Cliente conecta su número de WhatsApp Business.</li>
    <li>El proveedor autorizado de certificación (PAC), para timbrar facturas.</li>
</ul>
<p>Algunos de estos proveedores están fuera de México. No vendemos ni rentamos datos personales. Sólo los entregamos a una autoridad cuando una ley lo exige.</p>

<h2>4. Datos que nuestros clientes capturan en el sistema</h2>
<p>Las empresas que usan ERP Juancker capturan datos de sus propios clientes, proveedores y empleados. Respecto de esos datos, la empresa es la responsable y {{ $n }} actúa como encargado: sólo los trata para prestarle el servicio. Para ejercer derechos sobre esos datos, diríjase directamente a la empresa correspondiente.</p>

<p><b>e.firma (firma electrónica avanzada del SAT).</b> Si usted lo autoriza expresamente, guardamos su certificado (.cer), su llave privada (.key) y la contraseña de ésta con el único fin de descargar del SAT, a su nombre, sus propias facturas. Para usarla o subirla el sistema le exige verificación en dos pasos. Se guarda cifrada con una llave que no se encuentra en la base de datos ni en los respaldos, y nadie de {{ $n }} la consulta ni la usa para ningún otro fin. Guardamos la fecha y la dirección IP de su autorización y le avisamos por correo cada vez que se guarda o se elimina. Puede eliminarla en cualquier momento desde la sección Descarga SAT; al hacerlo se borra del sistema.</p>

<p><b>Respaldos de CONTPAQi.</b> Si un despacho contable nos envía el respaldo de la contabilidad de uno de sus clientes para migrarla a {{ $n }}, lo usamos únicamente para eso: restaurarlo y cargar en el sistema el catálogo de cuentas, los saldos y las pólizas de ese RFC. El despacho debe autorizarlo expresamente al enviarlo, y guardamos la fecha y la dirección IP de esa autorización. El archivo se guarda fuera de las áreas públicas del sistema y sólo lo consulta el personal de soporte de {{ $n }} que hace la migración, que lo trabaja en un equipo protegido y borra su copia al terminar; cada descarga queda registrada. Se elimina del sistema a los {{ \App\Models\MigracionContpaqi::DIAS_ARCHIVO }} días de terminar la migración o de informar que no fue posible hacerla, o de inmediato si el despacho la cancela. No se usa para ningún otro fin ni se comparte con terceros. Respecto de los datos que contiene, el despacho y su cliente son los responsables y {{ $n }} actúa como encargado.</p>

<p><b>Cotizaciones.</b> Si nos pide una cotización de desarrollo a la medida o de servidor dedicado, usamos su nombre, empresa, correo, teléfono y lo que nos cuenta sólo para responderle y preparar la propuesta; guardamos la solicitud con su fecha e IP. No la usamos para enviarle publicidad.</p>
<p><b>Directorio de contadores.</b> Publicamos un directorio de despachos contables con el nombre, el domicilio y el municipio de cada negocio, tomados del Directorio Estadístico Nacional de Unidades Económicas (DENUE) del INEGI, que es una fuente de acceso público. No publicamos correos ni teléfonos. Si su negocio aparece y quiere corregir los datos, ocultarlo o que eliminemos sus datos, use el enlace "¿Es tu despacho? Corregir o quitar" de su ficha (nos pide el motivo, su nombre y un correo para avisarle) o escríbanos a <a href="mailto:{{ config('legal.correo') }}">{{ config('legal.correo') }}</a>. Lo atendemos en un máximo de 2 días hábiles; si no la resolvemos antes, la ficha se oculta o se elimina sola al cumplirse el plazo. Guardamos la solicitud (motivo, nombre, correo, fecha e IP) como acuse de cumplimiento. Si pide eliminarlos, conservamos sólo la clave del DENUE para no volver a publicarlo.</p>

<h2>5. Sus derechos (ARCO) y revocación</h2>
<p>Puede acceder a sus datos, rectificarlos, cancelarlos u oponerse a su tratamiento, así como revocar su consentimiento o limitar su uso, enviando un correo a <a href="mailto:{{ config('legal.correo') }}">{{ config('legal.correo') }}</a> con su nombre, el derecho que quiere ejercer, una identificación y, en su caso, el documento que acredite la representación. Respondemos en un máximo de 20 días hábiles y, si procede, lo hacemos efectivo dentro de los 15 días hábiles siguientes.</p>

<h2>6. Cookies</h2>
<p>Usamos cookies necesarias para mantener la sesión, recordar el idioma y el tema, y proteger los formularios. En las páginas públicas (como la portada, los precios, el registro y el inicio de sesión), y sólo mientras no haya iniciado sesión, usamos cookies de Google Analytics para saber cuántas personas nos visitan, desde dónde llegan y qué páginas ven; dentro del sistema no se usan. No usamos cookies de publicidad ni compartimos esta información para anuncios. Puede bloquear Google Analytics con el complemento de inhabilitación de Google (tools.google.com/dlpage/gaoptout) o con las opciones de su navegador. Puede borrarlas desde su navegador, aunque sin ellas no podrá iniciar sesión.</p>

<h2>7. Seguridad</h2>
<p>Protegemos los datos con conexiones cifradas, contraseñas cifradas, control de accesos por empresa y por usuario, verificación en dos pasos opcional (obligatoria para usar la e.firma) y respaldos diarios. La e.firma y los certificados de sello digital se cifran con una llave independiente que se guarda fuera de la base de datos.</p>
<p>Si ocurre una vulneración de seguridad que afecte de forma significativa sus derechos patrimoniales o morales, se lo informaremos de inmediato por correo, con lo ocurrido, los datos comprometidos, las medidas que tomamos y lo que le recomendamos hacer para protegerse. El procedimiento completo está en la sección 10 de los <a href="{{ route('legal.terminos') }}">términos y condiciones</a>.</p>

<h2>8. Cambios a este aviso</h2>
<p>Cualquier cambio a este aviso se publicará en esta página con su fecha de actualización.</p>
@endsection
