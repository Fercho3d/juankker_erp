<?php

namespace App\Http\Controllers;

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
    ];

    public function __invoke()
    {
        $paginas = [];
        foreach (self::PAGINAS as [$ruta, $vista, $prioridad]) {
            $archivo = resource_path('views/'.str_replace('.', '/', $vista).'.blade.php');
            $paginas[] = ['url' => route($ruta), 'fecha' => is_file($archivo) ? Carbon::createFromTimestamp(filemtime($archivo))->toDateString() : null, 'prioridad' => $prioridad];
        }

        return response()->view('sitemap', ['paginas' => $paginas])->header('Content-Type', 'application/xml; charset=utf-8');
    }
}
