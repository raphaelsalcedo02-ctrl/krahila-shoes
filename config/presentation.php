<?php
// School demonstration only. Charges in integer centavos, no carrier integration.
return [
    'methods' => [
        'standard' => ['Standard · 3–5 days', 7500],
        'express' => ['Express · 1–2 days', 12500],
    ],
    'zones' => [
        'bacolod' => ['Bacolod City', 0],
        'province' => ['Other Negros Occidental', 3500],
    ],
    'discount_threshold' => 500000,
    'discount_percent' => 5,
];
