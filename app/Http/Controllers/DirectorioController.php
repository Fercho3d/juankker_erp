<?php

namespace App\Http\Controllers;

use App\Support\Herramientas\Directorio;

/** Directorio público de despachos contables por estado y municipio (datos del DENUE). */
class DirectorioController extends Controller
{
    public function index()
    {
        return view('directorio.index', ['estados' => Directorio::todo()]);
    }

    public function estado(string $estado)
    {
        $datos = Directorio::todo()[$estado] ?? abort(404);

        return view('directorio.estado', ['slug' => $estado, 'estado' => $datos]);
    }

    public function municipio(string $estado, string $municipio)
    {
        $e = Directorio::todo()[$estado] ?? abort(404);
        $m = $e['municipios'][$municipio] ?? abort(404);
        $vecinos = collect($e['municipios'])->except($municipio)->take(8);

        return view('directorio.municipio', ['slugEstado' => $estado, 'estado' => $e, 'slug' => $municipio, 'municipio' => $m, 'vecinos' => $vecinos]);
    }
}
