<?php

/*
|--------------------------------------------------------------------------
| Finanzas y divisas de GooMaps
|--------------------------------------------------------------------------
| MXN es la divisa de referencia del tipo de cambio. Cada movimiento guarda
| el snapshot completo de tasas para que su conversión sea inmutable (RN-11/RN-12).
*/

return [
    'base_currency' => 'MXN',

    'rate_scale' => 8,

    'fx' => [
        'api_url' => env('FX_API_URL', 'https://api.frankfurter.app'),
        'cache_ttl' => (int) env('FX_CACHE_TTL', 43200),
        // MXN por 1 unidad de la divisa extranjera.
        'fallbacks' => [
            'USD' => env('FX_FALLBACK_USD', '17.50'),
            'EUR' => env('FX_FALLBACK_EUR', '19.00'),
        ],
    ],
];
