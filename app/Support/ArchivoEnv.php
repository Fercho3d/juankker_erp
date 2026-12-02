<?php

namespace App\Support;

/** Escribe variables en el `.env` sin tocar las demás. */
final class ArchivoEnv
{
    public static function guardar(array $valores): void
    {
        $ruta = app()->environmentFilePath();
        $env = (string) file_get_contents($ruta);
        foreach ($valores as $clave => $valor) {
            $linea = $clave.'='.$valor;
            $env = preg_match("/^{$clave}=.*$/m", $env)
                ? preg_replace("/^{$clave}=.*$/m", str_replace('$', '\\$', $linea), $env)
                : rtrim($env, "\n")."\n".$linea."\n";
        }
        file_put_contents($ruta, $env);
    }
}
