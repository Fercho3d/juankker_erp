<?php

/*
 * Valores fiscales públicos que usan las herramientas gratuitas (/herramientas).
 * UMA: INEGI, publicada en el DOF cada enero y vigente desde el 1 de febrero.
 * Agrega la de cada año; las tarifas del ISR están en App\Services\DeclaracionSat.
 */
return [
    'uma' => [
        2025 => ['diaria' => 113.14, 'mensual' => 3439.46, 'anual' => 41273.52],
        2026 => ['diaria' => 117.31, 'mensual' => 3566.22, 'anual' => 42794.64], // DOF 9/01/2026
    ],
];
