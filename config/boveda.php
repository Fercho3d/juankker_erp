<?php

return [
    /*
     * Llave de la bóveda: cifra la e.firma, los CSD y las credenciales del PAC.
     * Vive FUERA del proyecto (ni en .env, ni en git, ni en los respaldos del
     * despliegue), así que un volcado de la base o una copia del código no
     * bastan para abrir nada. Archivo con 32 bytes en base64:
     *   head -c 32 /dev/urandom | base64 > /etc/erp-boveda/llave
     * Si se pierde, las empresas vuelven a subir su e.firma/CSD; nada más.
     */
    'llave' => env('BOVEDA_LLAVE', '/etc/erp-boveda/llave'),
];
