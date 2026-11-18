<?php

namespace App\Support;

use App\Models\CrmBorrador;
use App\Models\Lead;

/**
 * Campañas de prospección por correo (`config/crm.php`): qué se le escribe a
 * cada público y con qué texto sigue el hilo.
 */
class Campanas
{
    /** La que salió antes de que hubiera campañas. */
    public const ORIGINAL = 'software';

    /** Las que hoy escriben a prospectos nuevos, con su cupo diario. */
    public static function activas(): array
    {
        return array_filter(config('crm.campanas'), fn ($c) => ($c['por_dia'] ?? 0) > 0);
    }

    /** Asunto y cuerpo del primer correo para el prospecto. */
    public static function primerCorreo(string $clave, Lead $lead): array
    {
        $campana = config("crm.campanas.$clave");
        $marcas = self::marcas($campana, $lead) + [':firma' => config('crm.envio_diario.firma')];

        return ['asunto' => strtr($campana['asunto'], $marcas), 'cuerpo' => strtr($campana['cuerpo'], $marcas)];
    }

    /** Cuerpo del toque de seguimiento, de la misma campaña que el primer correo. */
    public static function seguimiento(CrmBorrador $primero, int $toque): string
    {
        $campana = config('crm.campanas.'.($primero->campana ?: self::ORIGINAL));

        return strtr($campana['seguimiento'][$toque], self::marcas($campana, $primero->lead));
    }

    private static function marcas(array $campana, Lead $lead): array
    {
        return [
            ':lista' => $campana['listas'][$lead->sector] ?? 'la administración',
            ':empresa' => $lead->nombreParaSaludo(),
        ];
    }
}
