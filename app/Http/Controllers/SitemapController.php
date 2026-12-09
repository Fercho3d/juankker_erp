<?php

namespace App\Http\Controllers;

use App\Support\Herramientas\Directorio;
use Illuminate\Support\Carbon;

/** Páginas públicas para los buscadores; lo demás pide sesión. */
class SitemapController extends Controller
{
    /** [ruta, vista de la que sale la fecha, prioridad] */
    private const PAGINAS = [
        ['welcome', 'welcome', '1.0'],
        ['pricing', 'pricing', '0.8'],
        ['register', 'auth.register', '0.6'],
        ['legal.terminos', 'legal.terminos', '0.3'],
        ['legal.privacidad', 'legal.privacidad', '0.3'],
        ['legal.cancelaciones', 'legal.cancelaciones', '0.3'],
        ['herramientas.index', 'herramientas.index', '0.7'],
        ['herramientas.lista69b', 'herramientas.lista-69b', '0.8'],
        ['herramientas.aguinaldo', 'herramientas.aguinaldo', '0.8'],
        ['herramientas.anual', 'herramientas.anual', '0.8'],
        ['herramientas.calendario', 'herramientas.calendario', '0.7'],
        ['herramientas.tipo-cambio', 'herramientas.tipo-cambio', '0.7'],
        ['herramientas.inpc', 'herramientas.inpc', '0.6'],
        ['directorio.index', 'directorio.index', '0.6'],
        ['cotizar', 'cotizar', '0.5'],
    ];

    public function __invoke()
    {
        $paginas = [];
        foreach (self::PAGINAS as [$ruta, $vista, $prioridad]) {
            $archivo = resource_path('views/'.str_replace('.', '/', $vista).'.blade.php');
            $paginas[] = ['url' => route($ruta), 'fecha' => is_file($archivo) ? Carbon::createFromTimestamp(filemtime($archivo))->toDateString() : null, 'prioridad' => $prioridad];
        }

        // Directorio de contadores: un estado y cada municipio
        foreach (Directorio::todo() as $estado => $e) {
            $paginas[] = ['url' => route('directorio.estado', $estado), 'fecha' => null, 'prioridad' => '0.5'];
            foreach (array_keys($e['municipios']) as $municipio) {
                $paginas[] = ['url' => route('directorio.municipio', [$estado, $municipio]), 'fecha' => null, 'prioridad' => '0.5'];
            }
        }

        return response()->view('sitemap', ['paginas' => $paginas])->header('Content-Type', 'application/xml; charset=utf-8');
    }
}
