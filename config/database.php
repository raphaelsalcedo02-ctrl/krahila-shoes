<?php

$supabase = require __DIR__ . '/supabase.php';

if (
    empty($supabase['url']) ||
    empty($supabase['publishable_key'])
) {
    throw new RuntimeException(
        'Supabase configuration is incomplete.'
    );
}

return $supabase;