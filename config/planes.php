<?php

return [
    /*
    | Oferta de lanzamiento: hasta este día (inclusive, hora del centro de
    | México) las contrataciones nuevas pagan `price`/`precio_anual`; después,
    | el precio regular (`precio_regular`/`precio_anual_regular`). Quien
    | contrató en la oferta conserva su precio en Stripe mientras no cambie
    | de plan. Vacío = sin oferta.
    */
    'oferta_hasta' => env('OFERTA_LANZAMIENTO_HASTA', '2026-12-31'),
];
