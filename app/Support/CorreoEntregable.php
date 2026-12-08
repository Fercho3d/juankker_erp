<?php

namespace App\Support;

/**
 * ¿Le puede llegar un correo a esta dirección? Antes de escribirle a un
 * prospecto: los correos del DENUE traen errores de dedo (hptmail.com) y
 * dominios que no existen, y cada rebote daña la reputación del buzón.
 */
class CorreoEntregable
{
    /** Proveedores comunes: un dominio casi igual a uno de éstos es un error de dedo. */
    private const PROVEEDORES = ['gmail.com', 'hotmail.com', 'yahoo.com', 'yahoo.com.mx', 'outlook.com', 'live.com.mx',
        'live.com', 'prodigy.net.mx', 'icloud.com', 'hotmail.es', 'outlook.es'];

    /** Se reemplaza en las pruebas: ¿el dominio recibe correo? */
    public static $dns = null;

    /** null si se le puede escribir; si no, el motivo. */
    public static function motivo(string $correo): ?string
    {
        $dominio = strtolower(trim(substr(strrchr($correo, '@') ?: '', 1)));
        if ($dominio === '') {
            return 'El correo no tiene dominio.';
        }

        if (! in_array($dominio, self::PROVEEDORES, true)) {
            foreach (self::PROVEEDORES as $proveedor) {
                if (levenshtein($dominio, $proveedor) <= 2) {
                    return "El dominio {$dominio} parece un error de dedo de {$proveedor}.";
                }
            }
        }

        // Sólo MX: un dominio con página y sin MX (hyooo.com) casi nunca recibe.
        $recibe = self::$dns ?? fn (string $d) => checkdnsrr($d.'.', 'MX');
        if (! $recibe($dominio)) {
            return "El dominio {$dominio} no recibe correo.";
        }

        return null;
    }
}
