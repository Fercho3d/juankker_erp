<?php

namespace App\Support\Pac;

/** Los valores de los catálogos del SAT que se usan en los formularios de CFDI. */
class CatalogosSat
{
    public const FORMAS_PAGO = [
        '01' => 'Efectivo', '02' => 'Cheque nominativo', '03' => 'Transferencia electrónica', '04' => 'Tarjeta de crédito',
        '28' => 'Tarjeta de débito', '99' => 'Por definir',
    ];

    public const METODOS_PAGO = ['PUE' => 'Pago en una sola exhibición', 'PPD' => 'Pago en parcialidades o diferido'];

    public const USOS_CFDI = [
        'G01' => 'Adquisición de mercancías', 'G03' => 'Gastos en general', 'I01' => 'Construcciones',
        'I04' => 'Equipo de cómputo y accesorios', 'I08' => 'Otra maquinaria y equipo', 'S01' => 'Sin efectos fiscales', 'CP01' => 'Pagos',
    ];

    public const REGIMENES = [
        '601' => 'General de Ley Personas Morales', '603' => 'Personas Morales con Fines no Lucrativos',
        '605' => 'Sueldos y Salarios', '606' => 'Arrendamiento', '612' => 'Personas Físicas con Actividades Empresariales y Profesionales',
        '616' => 'Sin obligaciones fiscales', '621' => 'Incorporación Fiscal', '626' => 'Régimen Simplificado de Confianza',
    ];

    /** Unidad del producto en el ERP → clave de unidad del SAT (H87 = pieza si no se reconoce). */
    public static function claveUnidad(?string $unidad): string
    {
        $u = mb_strtolower(trim((string) $unidad));

        return match (true) {
            str_starts_with($u, 'kg') || str_starts_with($u, 'kilo') => 'KGM',
            str_starts_with($u, 'lit') || $u === 'l' => 'LTR',
            str_starts_with($u, 'met') || $u === 'm' => 'MTR',
            str_starts_with($u, 'caja') => 'XBX',
            str_starts_with($u, 'paq') => 'XPK',
            str_starts_with($u, 'serv') => 'E48',
            str_starts_with($u, 'hora') => 'HUR',
            default => 'H87',
        };
    }
}
