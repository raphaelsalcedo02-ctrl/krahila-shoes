<?php

// Keep legacy configuration whitespace outside binary and header responses.
ob_start();
try {
    $supabase = require __DIR__ . '/supabase.php';
} finally {
    ob_end_clean();
}
$supabase['url'] = getenv('SUPABASE_URL') ?: $supabase['url'];
$supabase['publishable_key'] = getenv('SUPABASE_PUBLISHABLE_KEY') ?: $supabase['publishable_key'];

if (
    empty($supabase['url']) ||
    empty($supabase['publishable_key'])
) {
    throw new RuntimeException(
        'Supabase configuration is incomplete.'
    );
}

return $supabase;