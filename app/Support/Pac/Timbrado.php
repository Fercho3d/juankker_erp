<?php

namespace App\Support\Pac;

use App\Models\Client;
use App\Models\Factura;
use App\Models\Organization;
use App\Models\PacCuenta;
use App\Models\Sale;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Timbra y cancela los CFDI de una empresa. La cuenta con el PAC se bloquea
 * mientras se timbra: así el folio no se repite y el saldo de timbres no se
 * pasa aunque dos personas timbren al mismo tiempo.
 */
class Timbrado
{
    /**
     * @param  array{rfc:string,nombre:string,regimen:string,cp:string,uso:string}  $receptor
     */
    public function timbrar(Organization $org, User $usuario, array $receptor, array $conceptos, string $formaPago, string $metodoPago,
        ?Client $cliente = null, ?Sale $venta = null): Factura
    {
        return DB::transaction(function () use ($org, $usuario, $receptor, $conceptos, $formaPago, $metodoPago, $cliente, $venta) {
            $cuenta = PacCuenta::where('organization_id', $org->id)->lockForUpdate()->first();
            if ($bloqueo = $cuenta ? $cuenta->bloqueoParaTimbrar() : PacCuenta::bloqueoSinCuenta()) {
                throw new PacError($bloqueo);
            }

            $cfdi = new ComprobanteCfdi($cuenta, $receptor, $conceptos, $formaPago, $metodoPago, $cuenta->serie, (string) $cuenta->folio_siguiente);
            $resultado = Pac::para($cuenta)->timbrar($cuenta, $cfdi);

            $factura = $this->guardar($org, $usuario, $cfdi, $resultado, $cliente, $venta);
            $cuenta->increment('folio_siguiente');
            $cuenta->increment('timbres_usados');
            $this->avisarConsumo($cuenta->refresh());

            return $factura;
        });
    }

    private function guardar(Organization $org, User $usuario, ComprobanteCfdi $cfdi, ResultadoTimbrado $r, ?Client $cliente, ?Sale $venta): Factura
    {
        $base = "cfdi/{$org->id}/{$r->uuid}";
        Storage::disk('local')->put("{$base}.xml", $r->xml);

        $factura = Factura::create([
            'organization_id' => $org->id, 'origen' => 'erp', 'client_id' => $cliente?->id, 'sale_id' => $venta?->id, 'user_id' => $usuario->id,
            'uuid' => $r->uuid, 'estatus_cfdi' => 'timbrada', 'serie' => $cfdi->serie, 'folio' => $cfdi->folio,
            'tipo_factura' => 'emitida', 'tipo_comprobante' => 'I', 'fecha_emision' => $cfdi->fecha, 'año' => $cfdi->fecha->year, 'mes' => $cfdi->fecha->month,
            'rfc_emisor' => $cfdi->emisor->rfc, 'nombre_emisor' => $cfdi->emisor->razon_social, 'regimen_fiscal_emisor' => $cfdi->emisor->regimen_fiscal,
            'rfc_receptor' => strtoupper($cfdi->receptor['rfc']), 'nombre_receptor' => $cfdi->receptor['nombre'],
            'regimen_fiscal_receptor' => $cfdi->receptor['regimen'], 'cp_receptor' => $cfdi->receptor['cp'], 'uso_cfdi' => $cfdi->receptor['uso'],
            'subtotal' => $cfdi->subtotal(), 'descuento' => 0, 'iva_trasladado' => $cfdi->iva(), 'total' => $cfdi->total(),
            'moneda' => $cfdi->moneda, 'metodo_pago' => $cfdi->metodoPago, 'forma_pago' => $cfdi->formaPago,
            'conceptos' => $cfdi->conceptos, 'sello_sat' => $r->selloSat, 'no_certificado_sat' => $r->noCertificadoSat,
            'fecha_timbrado' => $r->fechaTimbrado, 'xml_path' => "{$base}.xml",
        ]);

        // Si el PDF falla, el CFDI ya es válido: se registra y se puede regenerar después.
        try {
            Storage::disk('local')->put("{$base}.pdf", Pdf::loadView('cfdi.pdf', ['factura' => $factura])->output());
            $factura->update(['pdf_path' => "{$base}.pdf"]);
        } catch (Throwable $e) {
            report($e);
        }

        return $factura;
    }

    /** Correo al dueño (y a soporte) la primera vez que el consumo cruza 80% y 95%. */
    private function avisarConsumo(PacCuenta $cuenta): void
    {
        foreach (array_reverse(config('services.pac.alertas')) as $umbral) {
            $campo = "alerta_{$umbral}_at";
            if ($cuenta->porcentajeUsado() >= $umbral && ! $cuenta->{$campo}) {
                $cuenta->forceFill(['alerta_80_at' => $cuenta->alerta_80_at ?? now(), $campo => now()])->save();
                $this->mandarAviso($cuenta, $umbral);

                return;
            }
        }
    }

    private function mandarAviso(PacCuenta $cuenta, int $umbral): void
    {
        $org = $cuenta->organization;
        $para = $org->owner?->email ?? $org->users()->orderBy('id')->value('email');
        $texto = __('Tu empresa :empresa ya usó el :p% de sus timbres: quedan :n de :total. Vigencia: :vig.', [
            'empresa' => $org->name, 'p' => $umbral, 'n' => $cuenta->timbresRestantes(), 'total' => $cuenta->timbres_contratados,
            'vig' => $cuenta->vigencia_hasta?->format('d/m/Y') ?? '—',
        ])."\n\n".__('Para contratar más timbres responde este correo o escríbenos a :correo.', ['correo' => config('legal.correo')]);

        rescue(fn () => Mail::raw($texto, fn ($m) => $m->to(array_filter([$para]))->bcc(config('legal.correo'))
            ->subject(__('Timbres al :p%: quedan :n', ['p' => $umbral, 'n' => $cuenta->timbresRestantes()]))), null, false);
    }

    /**
     * Le pregunta al SAT si una cancelación pendiente ya se consumó (el PAC sólo
     * contesta una vez). Devuelve el estado del SAT.
     */
    public function actualizarEstatus(Factura $factura): string
    {
        $cuenta = PacCuenta::where('organization_id', $factura->organization_id)->first()
            ?? throw new PacError(PacCuenta::bloqueoSinCuenta());
        $estado = Pac::para($cuenta)->consultarEstatus($cuenta, $factura->uuid, $factura->rfc_receptor, (float) $factura->total);
        if (strcasecmp($estado, 'Cancelado') === 0 && $factura->estatus_cfdi !== 'cancelada') {
            $factura->update(['estatus_cfdi' => 'cancelada', 'cancelada_at' => now()]);
        }

        return $estado;
    }

    /** Cancela con motivo SAT; el 01 exige el UUID del CFDI que lo sustituye. */
    public function cancelar(Factura $factura, string $motivo, ?string $folioSustitucion = null): Factura
    {
        $cuenta = PacCuenta::where('organization_id', $factura->organization_id)->first();
        if ($bloqueo = $cuenta ? $cuenta->bloqueoParaCancelar() : PacCuenta::bloqueoSinCuenta()) {
            throw new PacError($bloqueo);
        }

        $r = Pac::para($cuenta)->cancelar($cuenta, $factura->uuid, $factura->rfc_receptor, (float) $factura->total, $motivo, $folioSustitucion);
        if ($r->acuse) {
            Storage::disk('local')->put("cfdi/{$factura->organization_id}/{$factura->uuid}-acuse.xml", $r->acuse);
        }
        $factura->update(['estatus_cfdi' => $r->estatus, 'motivo_cancelacion' => $motivo, 'folio_sustitucion' => $folioSustitucion,
            'cancelada_at' => $r->estatus === 'cancelada' ? now() : null]);

        return $factura;
    }
}
