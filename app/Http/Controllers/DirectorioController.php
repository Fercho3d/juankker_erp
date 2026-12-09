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

    /** Despachos por página en un municipio (los grandes tienen cientos). */
    public const POR_PAGINA = 100;

    public function municipio(\Illuminate\Http\Request $request, string $estado, string $municipio)
    {
        $e = Directorio::todo()[$estado] ?? abort(404);
        $despachos = Directorio::despachos($estado, $municipio) ?? abort(404);
        $vecinos = collect($e['municipios'])->except($municipio)->take(12);
        $paginas = max(1, (int) ceil(count($despachos) / self::POR_PAGINA));
        $pagina = (int) $request->query('pagina', 1);
        abort_unless($pagina >= 1 && $pagina <= $paginas, 404);

        return view('directorio.municipio', ['slugEstado' => $estado, 'estado' => $e, 'slug' => $municipio,
            'municipio' => $e['municipios'][$municipio] + ['despachos' => array_slice($despachos, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA)],
            'vecinos' => $vecinos, 'pagina' => $pagina, 'paginas' => $paginas]);
    }
}
