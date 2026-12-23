<?php
// Local XAMPP settings stay outside source control and deployment bundles.
if (!getenv('VERCEL') && is_file(__DIR__.'/supabase.local.php')) {
    return require __DIR__.'/supabase.local.php';
}
return [
    'url' => getenv('SUPABASE_URL') ?: '',
    'publishable_key' => getenv('SUPABASE_PUBLISHABLE_KEY') ?: '',
];
