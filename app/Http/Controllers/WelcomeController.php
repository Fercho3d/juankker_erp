<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Setting;

/** Portada pública del ERP: lo que hace, cómo empezar y cuánto cuesta. */
class WelcomeController extends Controller
{
    public function index()
    {
        if ($usuario = auth()->user()) {
            return redirect($usuario->inicio());
        }

        $mostrarPlanes = Setting::bool('show_plans', true);

        return view('welcome', [
            'planes' => $mostrarPlanes ? Plan::where('activo', true)->where('visible', true)->orderBy('orden')->get() : collect(),
            'mostrarPrecios' => Setting::bool('show_prices', true),
            'paquete' => \App\Support\Cobro\CobroStripe::montoPaquete(),
        ]);
    }
}
