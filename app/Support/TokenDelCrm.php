<?php

namespace App\Support;

use App\Models\User;

/**
 * Tokens de la API del CRM. `crm:token --solo-lectura` da uno con la
 * habilidad SOLO_LECTURA: consulta todo, pero no cambia nada (ni por la API
 * ni por el MCP). Los tokens normales ('*') y la sesión del navegador sí.
 */
class TokenDelCrm
{
    public const SOLO_LECTURA = 'crm:solo-lectura';

    public static function soloLectura(?User $user): bool
    {
        return $user !== null && $user->tokenCan(self::SOLO_LECTURA) && ! $user->tokenCan('*');
    }
}
