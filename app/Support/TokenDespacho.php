<?php

namespace App\Support;

use App\Models\User;

/**
 * Tokens de la API del despacho (`/despacho/api`). Llevan habilidades propias
 * y explícitas: un token del CRM o de Claude ('*') no lee la contabilidad, y
 * uno del despacho no entra al CRM ni al MCP.
 */
class TokenDespacho
{
    public const LEER = 'despacho:leer';

    public const ESCRIBIR = 'despacho:escribir';

    /** Prefijo del nombre: así se distinguen de los del CRM en la pantalla. */
    public const PREFIJO = 'despacho:';

    /** Tiene esa habilidad por nombre (no por '*'; la sesión del navegador tampoco cuenta). */
    public static function puede(?User $user, string $habilidad): bool
    {
        return $user !== null && $user->tokenCan($habilidad) && ! $user->tokenCan('*');
    }

    public static function esDeDespacho(?User $user): bool
    {
        return self::puede($user, self::LEER) || self::puede($user, self::ESCRIBIR);
    }
}
