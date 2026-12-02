<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalTest extends TestCase
{
    public function test_las_paginas_legales_son_publicas_y_llevan_el_contacto(): void
    {
        foreach (['legal.terminos' => 'Términos y condiciones del servicio', 'legal.privacidad' => 'LFPDPPP', 'legal.cancelaciones' => 'Reembolsos'] as $ruta => $texto) {
            $this->get(route($ruta))->assertOk()->assertSee($texto)->assertSee(config('legal.correo'));
        }

        // El domicilio sólo va donde la ley lo pide: en el aviso de privacidad (LFPDPPP).
        $this->get(route('legal.terminos'))->assertDontSee(config('legal.domicilio'));
        $this->get(route('legal.cancelaciones'))->assertDontSee(config('legal.domicilio'));
        $this->get(route('legal.privacidad'))->assertSee(config('legal.domicilio'));
    }

    public function test_el_registro_y_los_precios_enlazan_las_paginas_legales(): void
    {
        $this->get(route('register'))->assertOk()->assertSee(route('legal.terminos'))->assertSee(route('legal.privacidad'));
        $this->get(route('pricing'))->assertOk()->assertSee(route('legal.cancelaciones'));
    }
}
