{{--
    Versión HTML del correo a prospectos: el mismo texto que la versión plana y,
    en el primer correo, una tarjeta con los servicios al estilo del flyer.
    Sin imágenes (muchos correos las bloquean y pesan en el filtro de spam):
    todo es texto con estilos en línea para que se vea igual en Gmail y Outlook.
--}}
@php
    $bloques = preg_split("/\n\s*\n/", trim($texto));
    $p = 'margin:0 0 14px;font-size:15px;line-height:1.6;color:#1f2937;';
@endphp
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light only"></head>
<body style="margin:0;padding:0;background:#ffffff;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;">
<tr><td align="left" style="padding:8px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;font-family:Arial,Helvetica,sans-serif;">
<tr><td>
@foreach ($bloques as $bloque)
    @php($lineas = explode("\n", $bloque))
    @if (collect($lineas)->every(fn ($l) => str_starts_with(ltrim($l), '- ')))
        <ul style="margin:0 0 14px;padding-left:20px;font-size:15px;line-height:1.6;color:#1f2937;">
            @foreach ($lineas as $l)<li style="margin:0 0 4px;">{{ ltrim(substr(ltrim($l), 2)) }}</li>@endforeach
        </ul>
    @else
        <p style="{{ $p }}">{!! nl2br(e($bloque), false) !!}</p>
    @endif
@endforeach
</td></tr>

@if ($tarjeta)
<tr><td style="padding-top:10px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#0d1424;border-radius:14px;">
<tr><td style="padding:24px 24px 22px;">
    <div style="font-size:20px;font-weight:bold;color:#ffffff;letter-spacing:-.3px;">Juancker<span style="color:#f6c12e;">.</span></div>
    <div style="margin-top:14px;font-size:11px;font-weight:bold;letter-spacing:1.6px;color:#f6c12e;">SOFTWARE · INTELIGENCIA ARTIFICIAL · CIBERSEGURIDAD</div>
    <div style="margin-top:8px;font-size:22px;line-height:1.25;font-weight:bold;color:#ffffff;">Tu equipo digital, <span style="color:#f6c12e;">trabajando todo el día.</span></div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px;">
    @foreach ([
        ['Sistemas ERP a la medida', 'Inventario, compras, ventas y facturación CFDI 4.0 en un solo lugar.'],
        ['Agentes de IA y WhatsApp', 'Atienden a sus clientes, cotizan y dan seguimiento a cualquier hora.'],
        ['Ciberseguridad', 'ISO 27001, pruebas de penetración y protección de datos personales.'],
    ] as [$titulo, $detalle])
        <tr>
            <td width="26" valign="top" style="padding:3px 0 12px;"><div style="width:12px;height:12px;border:2px solid #f6c12e;border-radius:50%;"></div></td>
            <td valign="top" style="padding:0 0 12px;font-size:14px;line-height:1.45;color:#c9d3e3;"><b style="color:#ffffff;">{{ $titulo }}</b><br>{{ $detalle }}</td>
        </tr>
    @endforeach
    </table>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:6px;">
        <tr><td style="background:#f6c12e;border-radius:999px;">
            <a href="https://juancker.com/#agentes" style="display:inline-block;padding:11px 22px;font-size:14px;font-weight:bold;color:#0d1424;text-decoration:none;">Conozca más en juancker.com &rarr;</a>
        </td></tr>
    </table>
    <div style="margin-top:14px;font-size:13px;color:#93a3ba;">Aguascalientes · WhatsApp 449 932 6936</div>
</td></tr>
</table>
</td></tr>
@endif
</table>
</td></tr>
</table>
</body>
</html>
