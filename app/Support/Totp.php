<?php

namespace App\Support;

use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Códigos de 6 dígitos cada 30 s (RFC 6238, el de Google Authenticator,
 * Microsoft Authenticator, Authy…). Acepta el paso anterior y el siguiente por
 * desfase de reloj, y nunca un paso ya usado.
 */
final class Totp
{
    private const PERIODO = 30;

    private const DIGITOS = 6;

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function nuevoSecreto(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(20)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($b) => self::BASE32[bindec($b)], str_split($bits, 5)));
    }

    public static function codigo(string $secreto, int $paso): string
    {
        $hash = hash_hmac('sha1', pack('J', $paso), self::decodificar($secreto), true);
        $corte = ord($hash[19]) & 0x0F;
        $numero = (unpack('N', substr($hash, $corte, 4))[1] & 0x7FFFFFFF) % (10 ** self::DIGITOS);

        return str_pad((string) $numero, self::DIGITOS, '0', STR_PAD_LEFT);
    }

    /** El paso que corresponde al código, o null si no es válido o ya se usó. */
    public static function verificar(string $secreto, string $codigo, ?int $ultimoPaso = null, ?int $ahora = null): ?int
    {
        $codigo = preg_replace('/\D/', '', $codigo);
        if (strlen($codigo) !== self::DIGITOS) {
            return null;
        }

        $actual = intdiv($ahora ?? time(), self::PERIODO);
        foreach ([$actual - 1, $actual, $actual + 1] as $paso) {
            if (($ultimoPaso === null || $paso > $ultimoPaso) && hash_equals(self::codigo($secreto, $paso), $codigo)) {
                return $paso;
            }
        }

        return null;
    }

    public static function uri(string $secreto, string $cuenta): string
    {
        $emisor = rawurlencode((string) config('app.name', 'Juancker ERP'));

        return "otpauth://totp/{$emisor}:".rawurlencode($cuenta)."?secret={$secreto}&issuer={$emisor}&digits=".self::DIGITOS.'&period='.self::PERIODO;
    }

    public static function qrSvg(string $uri): string
    {
        return (string) QrCode::format('svg')->size(180)->margin(1)->generate($uri);
    }

    private static function decodificar(string $secreto): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($secreto, '='))) as $letra) {
            $bits .= str_pad(decbin((int) strpos(self::BASE32, $letra)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($b) => chr(bindec($b)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    }
}
