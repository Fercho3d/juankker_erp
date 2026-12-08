<?php

namespace App\Support\OAuth;

use App\Models\User;
use App\Support\TokenDelCrm;
use App\Support\TokenDespacho;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Servidor OAuth 2.1 mínimo para el MCP del CRM (lo que pide la
 * especificación de MCP): registro dinámico de clientes, código de
 * autorización con PKCE S256 y tokens de refresco que rotan.
 *
 * El token de acceso es un token de Sanctum que caduca, así que /api/mcp lo
 * acepta sin cambios. Sólo se guardan hashes de códigos y tokens.
 */
class ServidorOAuth
{
    /** Alcance → habilidades del token de Sanctum. */
    public const ALCANCES = [
        'crm' => ['*'],
        'crm:leer' => [TokenDelCrm::SOLO_LECTURA],
        'despacho' => [TokenDespacho::LEER, TokenDespacho::ESCRIBIR],
        'despacho:leer' => [TokenDespacho::LEER],
    ];

    /** El alcance que se ofrece según el recurso (RFC 8707) o el scope que pide el cliente. */
    public static function alcancePedido(?string $recurso, ?string $scope): string
    {
        $despacho = str_starts_with((string) $scope, 'despacho') || str_ends_with(rtrim((string) $recurso, '/'), '/api/despacho/mcp');
        $soloLeer = str_ends_with((string) $scope, ':leer');

        return ($despacho ? 'despacho' : 'crm').($soloLeer ? ':leer' : '');
    }

    /** Claude en la web y el celular, y los clientes locales (Claude Code). */
    public static function redireccionPermitida(string $uri): bool
    {
        $partes = parse_url($uri);
        $esquema = $partes['scheme'] ?? '';
        $host = $partes['host'] ?? '';

        if (isset($partes['fragment']) || $host === '') {
            return false;
        }
        if ($esquema === 'http') {
            return in_array($host, ['localhost', '127.0.0.1'], true);
        }

        return $esquema === 'https' && in_array($host, config('crm.mcp.oauth.hosts'), true);
    }

    public static function cliente(?string $clientId): ?object
    {
        return $clientId ? DB::table('oauth_clientes')->where('client_id', $clientId)->first() : null;
    }

    /** @return array<string, mixed> Lo que se le contesta al cliente al registrarse (RFC 7591). */
    public static function registrar(string $nombre, array $redirecciones, string $metodo): array
    {
        $clientId = (string) Str::uuid();
        $secreto = $metodo === 'none' ? null : Str::random(48);

        DB::table('oauth_clientes')->insert([
            'client_id' => $clientId,
            'nombre' => $nombre,
            'redirect_uris' => json_encode(array_values($redirecciones)),
            'secreto_hash' => $secreto ? hash('sha256', $secreto) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return array_filter([
            'client_id' => $clientId,
            'client_secret' => $secreto,
            'client_id_issued_at' => now()->timestamp,
            'client_secret_expires_at' => $secreto ? 0 : null,
            'client_name' => $nombre,
            'redirect_uris' => array_values($redirecciones),
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => $metodo,
        ], fn ($v) => $v !== null);
    }

    public static function redireccionDelCliente(object $cliente, ?string $uri): bool
    {
        return $uri !== null && in_array($uri, json_decode($cliente->redirect_uris, true), true);
    }

    /** Clientes con secreto lo tienen que mandar; los públicos dependen de PKCE. */
    public static function secretoValido(object $cliente, ?string $secreto): bool
    {
        return $cliente->secreto_hash === null
            || ($secreto !== null && hash_equals($cliente->secreto_hash, hash('sha256', $secreto)));
    }

    /** Código de un solo uso, 10 minutos. */
    public static function emitirCodigo(object $cliente, User $user, string $redireccion, string $challenge, string $alcance): string
    {
        DB::table('oauth_codigos')->where('expira_at', '<', now())->delete();
        $codigo = Str::random(64);

        DB::table('oauth_codigos')->insert([
            'codigo_hash' => hash('sha256', $codigo),
            'client_id' => $cliente->client_id,
            'user_id' => $user->id,
            'redirect_uri' => $redireccion,
            'code_challenge' => $challenge,
            'alcance' => $alcance,
            'expira_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $codigo;
    }

    /** Canjea el código (se borra aunque falle la verificación). Null si no vale. */
    public static function canjearCodigo(object $cliente, string $codigo, ?string $redireccion, ?string $verificador): ?array
    {
        $fila = DB::table('oauth_codigos')->where('codigo_hash', hash('sha256', $codigo))->first();
        if (! $fila) {
            return null;
        }
        DB::table('oauth_codigos')->where('id', $fila->id)->delete();

        $valido = $fila->client_id === $cliente->client_id
            && now()->lt($fila->expira_at)
            && $fila->redirect_uri === $redireccion
            && $verificador !== null
            && hash_equals($fila->code_challenge, self::challenge($verificador));

        return $valido ? self::emitirTokens($cliente, User::findOrFail($fila->user_id), $fila->alcance) : null;
    }

    /** Rota el token de refresco: el viejo y su token de acceso dejan de servir. */
    public static function refrescar(object $cliente, string $refresco): ?array
    {
        $fila = DB::table('oauth_refrescos')->where('token_hash', hash('sha256', $refresco))
            ->where('client_id', $cliente->client_id)->where('expira_at', '>', now())->first();
        $user = $fila ? User::find($fila->user_id) : null;
        if (! $fila || ! $user || ! $user->activo) {
            return null;
        }

        self::olvidar($fila);

        return self::emitirTokens($cliente, $user, $fila->alcance);
    }

    /** Desconecta a Claude de la cuenta: borra sus tokens de acceso y de refresco. */
    public static function revocar(User $user): int
    {
        $filas = DB::table('oauth_refrescos')->where('user_id', $user->id)->get();
        $filas->each(fn ($f) => self::olvidar($f));

        return $filas->count() + $user->tokens()->where(fn ($q) => $q->where('name', 'like', 'oauth:%')
            ->orWhere('name', 'like', TokenDespacho::PREFIJO.'oauth:%'))->delete();
    }

    public static function challenge(string $verificador): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verificador, true)), '+/', '-_'), '=');
    }

    private static function emitirTokens(object $cliente, User $user, string $alcance): array
    {
        $minutos = (int) config('crm.mcp.oauth.acceso_minutos');
        // Los del despacho llevan su prefijo: salen en Despacho → API y ahí se revocan
        $prefijo = str_starts_with($alcance, 'despacho') ? TokenDespacho::PREFIJO.'oauth:' : 'oauth:';
        $acceso = $user->createToken($prefijo.Str::limit($cliente->nombre, 40, ''), self::ALCANCES[$alcance], now()->addMinutes($minutos));
        $refresco = Str::random(64);

        DB::table('oauth_refrescos')->insert([
            'token_hash' => hash('sha256', $refresco),
            'client_id' => $cliente->client_id,
            'user_id' => $user->id,
            'alcance' => $alcance,
            'personal_access_token_id' => $acceso->accessToken->id,
            'expira_at' => now()->addDays((int) config('crm.mcp.oauth.refresco_dias')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'access_token' => $acceso->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => $minutos * 60,
            'refresh_token' => $refresco,
            'scope' => $alcance,
        ];
    }

    /** Al revocar un token de acceso a mano, su token de refresco tampoco debe poder sacar otro. */
    public static function olvidarDelToken(int $tokenId): void
    {
        DB::table('oauth_refrescos')->where('personal_access_token_id', $tokenId)->delete();
    }

    private static function olvidar(object $fila): void
    {
        DB::table('oauth_refrescos')->where('id', $fila->id)->delete();
        if ($fila->personal_access_token_id) {
            DB::table('personal_access_tokens')->where('id', $fila->personal_access_token_id)->delete();
        }
    }
}
