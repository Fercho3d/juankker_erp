<?php

namespace App\Support;

use RuntimeException;

/**
 * Cifrado de secretos (e.firma, CSD, credenciales del PAC) con una llave propia,
 * separada de APP_KEY. XChaCha20-Poly1305 (libsodium): cada valor lleva su nonce
 * aleatorio y va atado a su contexto (tabla.campo), así que no se puede copiar a
 * otro campo ni alterarse sin que falle al abrirlo.
 *
 * Formato: bv1.<id de llave>.<base64(nonce + cifrado)>
 */
final class Boveda
{
    private const VERSION = 'bv1';

    private static ?string $llave = null;

    public static function cifrar(string $texto, string $contexto): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cifrado = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($texto, $contexto, $nonce, self::llave());

        return self::VERSION.'.'.self::idLlave().'.'.base64_encode($nonce.$cifrado);
    }

    public static function descifrar(string $sobre, string $contexto): string
    {
        [$version, $id, $datos] = array_pad(explode('.', $sobre, 3), 3, '');
        if ($version !== self::VERSION || ! hash_equals(self::idLlave(), $id)) {
            throw new RuntimeException('El secreto se cifró con otra llave de la bóveda.');
        }

        $crudo = base64_decode($datos, true);
        $largoNonce = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $texto = $crudo === false || strlen($crudo) <= $largoNonce ? false
            : sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($crudo, $largoNonce), $contexto, substr($crudo, 0, $largoNonce), self::llave());

        if ($texto === false) {
            throw new RuntimeException('El secreto está alterado o no corresponde a este campo.');
        }

        return $texto;
    }

    public static function esSobre(?string $valor): bool
    {
        return is_string($valor) && str_starts_with($valor, self::VERSION.'.');
    }

    /** Para pruebas: olvida la llave leída. */
    public static function olvidarLlave(): void
    {
        self::$llave = null;
    }

    private static function idLlave(): string
    {
        return substr(hash('sha256', 'id-boveda'.self::llave()), 0, 8);
    }

    private static function llave(): string
    {
        return self::$llave ??= self::leerLlave();
    }

    private static function leerLlave(): string
    {
        $archivo = (string) config('boveda.llave');
        $llave = is_readable($archivo) ? base64_decode(trim((string) file_get_contents($archivo)), true) : false;

        if (is_string($llave) && strlen($llave) === SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            return $llave;
        }

        if (app()->isProduction()) {
            throw new RuntimeException("Falta la llave de la bóveda en {$archivo} (32 bytes en base64).");
        }

        // Desarrollo y pruebas: derivada de APP_KEY, para no exigir el archivo.
        return sodium_crypto_generichash('boveda-desarrollo', (string) config('app.key'), SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES);
    }
}
