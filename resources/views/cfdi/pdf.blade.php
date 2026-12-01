{{-- Representación impresa del CFDI 4.0 (dompdf). --}}
@php
    $qr = base64_encode(\SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(110)->generate(
        'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx?id='.$factura->uuid.'&re='.$factura->rfc_emisor
        .'&rr='.$factura->rfc_receptor.'&tt='.number_format((float) $factura->total, 6, '.', '').'&fe='.substr((string) $factura->sello_sat, -8)));
    $m = fn ($v) => '$'.number_format((float) $v, 2);
@endphp
<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
    h1 { font-size: 15px; margin: 0; } .gris { color: #555; } .der { text-align: right; }
    table { width: 100%; border-collapse: collapse; } td, th { padding: 4px 5px; vertical-align: top; }
    .conceptos th { background: #eef1f6; text-align: left; font-size: 9px; } .conceptos td { border-bottom: 1px solid #e3e6ea; }
    .caja { border: 1px solid #d5d9df; padding: 6px; margin-top: 8px; } .sello { word-break: break-all; font-size: 7px; }
    .cancelada { color: #b91c1c; font-size: 13px; font-weight: bold; }
</style></head>
<body>
<table><tr>
    <td><h1>{{ $factura->nombre_emisor }}</h1><div class="gris">RFC {{ $factura->rfc_emisor }} · {{ __('Régimen') }} {{ $factura->regimen_fiscal_emisor }}</div></td>
    <td class="der"><b>{{ __('Factura') }} {{ $factura->serie }}{{ $factura->folio }}</b><br>{{ __('Fecha') }}: {{ $factura->fecha_emision?->format('d/m/Y') }}<br>
        UUID: {{ $factura->uuid }}
        @if($factura->estatus_cfdi === 'cancelada')<div class="cancelada">{{ __('CANCELADA') }}</div>@endif</td>
</tr></table>
<div class="caja"><b>{{ __('Receptor') }}:</b> {{ $factura->nombre_receptor }} · RFC {{ $factura->rfc_receptor }} · {{ __('Régimen') }} {{ $factura->regimen_fiscal_receptor }}
    · CP {{ $factura->cp_receptor }} · {{ __('Uso CFDI') }} {{ $factura->uso_cfdi }}</div>
<table class="conceptos" style="margin-top:8px">
    <tr><th>{{ __('Clave') }}</th><th>{{ __('Cant.') }}</th><th>{{ __('Unidad') }}</th><th>{{ __('Descripción') }}</th><th class="der">{{ __('P. unitario') }}</th><th class="der">{{ __('Importe') }}</th></tr>
    @foreach($factura->conceptos ?? [] as $c)
        <tr><td>{{ $c['clave_prod_serv'] }}</td><td>{{ $c['cantidad'] }}</td><td>{{ $c['clave_unidad'] }}</td><td>{{ $c['descripcion'] }}</td>
            <td class="der">{{ $m($c['valor_unitario']) }}</td><td class="der">{{ $m($c['importe']) }}</td></tr>
    @endforeach
</table>
<table style="margin-top:8px"><tr>
    <td><img src="data:image/svg+xml;base64,{{ $qr }}" width="110"></td>
    <td><div class="gris">{{ __('Forma de pago') }}: {{ $factura->forma_pago }} · {{ __('Método de pago') }}: {{ $factura->metodo_pago }} · {{ __('Moneda') }}: {{ $factura->moneda }}</div>
        <div class="caja sello"><b>{{ __('Sello del SAT') }}:</b> {{ $factura->sello_sat }}<br><b>{{ __('No. de certificado del SAT') }}:</b> {{ $factura->no_certificado_sat }}
            · <b>{{ __('Fecha de timbrado') }}:</b> {{ $factura->fecha_timbrado?->format('Y-m-d H:i:s') }}</div>
        <div class="gris" style="margin-top:4px">{{ __('Este documento es una representación impresa de un CFDI.') }}</div></td>
    <td class="der" style="width:30%">{{ __('Subtotal') }}: {{ $m($factura->subtotal) }}<br>{{ __('IVA') }}: {{ $m($factura->iva_trasladado) }}<br><b>{{ __('Total') }}: {{ $m($factura->total) }}</b></td>
</tr></table>
</body></html>
