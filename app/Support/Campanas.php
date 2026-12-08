<?php

namespace App\Support;

use App\Models\CrmBorrador;
use App\Models\Lead;
use App\Models\Plan;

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
            ':lista' => $campana['listas'][$lead->sector ?? ''] ?? $campana['listas']['*'] ?? 'la administración',
            ':precio' => isset($campana['plan']) ? self::precio($campana['plan']) : '',
            ':empresa' => $lead->nombreParaSaludo(),
            // Fuera de Aguascalientes no se promete atención "aquí mismo".
            ':cerca' => $lead->esLocal() ? 'aquí en Aguascalientes' : 'con base en Aguascalientes',
            ':atencion' => $lead->esLocal()
                ? 'Al estar aquí mismo en Aguascalientes, la atención es directa y en persona.'
                : "Trabajamos con empresas de {$lead->municipio} en línea y, cuando hace falta, vamos en persona.",
        ];
    }

    /** "Desde $899 al mes con IVA incluido…", con la fecha de la oferta sólo mientras sigue. */
    private static function precio(string $clave): string
    {
        $plan = Plan::where('key', $clave)->where('activo', true)->first();
        if (! $plan) {
            return '';
        }

        $texto = 'Desde $'.number_format($plan->precioMensual(), 0).' al mes con IVA incluido'
            .($plan->max_rfc ? ", hasta {$plan->max_rfc} RFC" : '')
            .', sin instalar nada: funciona en el navegador y en el celular.';
        if ($plan->enOferta() && Plan::ofertaVigente()) {
            $texto .= ' Quien se registre a más tardar el '.Plan::ofertaHasta()->locale('es')->isoFormat('LL').' conserva ese precio mientras mantenga su suscripción.';
        }

        return $texto;
    }
}
