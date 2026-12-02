<?php

namespace App\Casts;

use App\Support\Boveda;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Atributo cifrado con la bóveda (no con APP_KEY). Lo que se guardó antes con
 * el cast `encrypted` todavía se lee, y se vuelve a cifrar al guardarse.
 */
class EnBoveda implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return Boveda::esSobre($value)
            ? Boveda::descifrar($value, self::contexto($model, $key))
            : Crypt::decryptString($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Boveda::cifrar((string) $value, self::contexto($model, $key));
    }

    private static function contexto(Model $model, string $key): string
    {
        return $model->getTable().'.'.$key;
    }
}
