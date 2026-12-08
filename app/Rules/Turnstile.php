<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;

/**
 * Valida el captcha de Cloudflare Turnstile.
 * Si TURNSTILE_SECRET está vacío, el captcha se ignora (opcional en dev).
 * Estricto (e.firma): si Cloudflare no contesta, no deja pasar.
 */
class Turnstile implements ValidationRule
{
    /** Corre aunque el campo no venga: si no, un bot lo omite y se salta el captcha. */
    public bool $implicit = true;

    public function __construct(private readonly bool $estricto = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $secret = config('services.turnstile.secret');

        if (empty($secret)) {
            return;
        }

        if (empty($value)) {
            $fail(__('Completa la verificación de seguridad.'));

            return;
        }

        try {
            $resp = Http::asForm()->timeout(5)->post(
                'https://challenges.cloudflare.com/turnstile/v0/siteverify',
                [
                    'secret' => $secret,
                    'response' => $value,
                    'remoteip' => request()->ip(),
                ]
            );
        } catch (\Throwable $e) {
            // En el login no bloqueamos a un usuario legítimo si Cloudflare no responde.
            if ($this->estricto) {
                $fail(__('No pudimos comprobar la verificación de seguridad. Intenta de nuevo.'));
            }

            return;
        }

        if (! ($resp->json('success') === true)) {
            $fail(__('La verificación de seguridad falló. Intenta de nuevo.'));
        }
    }
}
