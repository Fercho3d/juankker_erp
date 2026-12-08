<?php

namespace App\Support\Contable;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\DocumentoRelacionado;
use Illuminate\Support\Collection;

/**
 * A qué se destina el IVA de un gasto o inversión (art. 5 fr. V LIVA):
 *  - gravados: sólo a actos gravados (16, 8 o 0%) → se acredita completo;
 *  - exentos: sólo a actos exentos → no se acredita (y se deduce para ISR);
 *  - indistinto (o sin marcar): se acredita en la proporción del mes.
 * Cada CFDI puede llevar el suyo; si no, el que se haya dejado para el
 * proveedor. Un complemento de pago toma el de las facturas que paga si
 * todas tienen el mismo. Con la proporción fija del art. 5-B no se usa.
 */
class DestinoIva
{
    public const GRAVADOS = 'gravados';

    public const EXENTOS = 'exentos';

    public const INDISTINTO = 'indistinto';

    public const OPCIONES = [self::INDISTINTO, self::GRAVADOS, self::EXENTOS];

    /** El del CFDI, el del proveedor o null (indistinto). */
    public static function propio(CfdiContable $cfdi, Contribuyente $c): ?string
    {
        $d = $cfdi->destino_iva ?? (($c->destinos_iva ?? [])[strtoupper((string) $cfdi->rfc_emisor)] ?? null);

        return $d === self::INDISTINTO ? null : $d;
    }

    /**
     * Destino de cada CFDI recibido del lote (id => gravados|exentos|null),
     * los complementos de pago por sus facturas.
     *
     * @param  Collection<int, CfdiContable>  $cfdis
     * @return array<int, ?string>
     */
    public static function mapa(Contribuyente $c, Collection $cfdis): array
    {
        $recibidos = $cfdis->where('direccion', 'recibida');
        $mapa = $recibidos->mapWithKeys(fn ($f) => [$f->id => self::propio($f, $c)])->all();
        $pagos = $recibidos->where('tipo_comprobante', 'P')->pluck('id');
        if ($pagos->isEmpty()) {
            return $mapa;
        }
        $docs = DocumentoRelacionado::whereIn('cfdi_contable_id', $pagos)->where('tipo', 'pago')->get(['cfdi_contable_id', 'uuid_documento']);
        $facturas = $c->cfdis()->where('direccion', 'recibida')->whereIn('uuid', $docs->pluck('uuid_documento')->unique())
            ->get(['id', 'uuid', 'rfc_emisor', 'destino_iva'])->keyBy(fn ($f) => strtoupper($f->uuid));
        foreach ($docs->groupBy('cfdi_contable_id') as $pago => $grupo) {
            $destinos = $grupo->map(fn ($d) => ($f = $facturas[strtoupper($d->uuid_documento)] ?? null) ? self::propio($f, $c) : null)->unique();
            $mapa[$pago] = $destinos->count() === 1 ? $destinos->first() : null;
        }

        return $mapa;
    }
}
