<?php

// Datos del responsable que aparecen en Términos, Aviso de Privacidad y
// Cancelaciones. El domicilio lo exige la LFPDPPP en el aviso de privacidad.
return [
    'nombre_comercial' => 'Juancker',
    'responsable' => env('LEGAL_RESPONSABLE', 'Juan Fernando Salas'),
    'domicilio' => env('LEGAL_DOMICILIO', 'Av. Aguascalientes Ote. 153, Col. Ojocaliente Las Torres, C.P. 20256, Aguascalientes, Ags., México'),
    'correo' => env('LEGAL_CORREO', 'contacto@juancker.com'),
    'telefono' => env('LEGAL_TELEFONO', '449 932 6936'),
    'sitio' => 'https://juancker.com',
    'actualizado' => '26 de noviembre de 2026',
];
