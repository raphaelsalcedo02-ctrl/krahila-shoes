<?php
if (PHP_SAPI !== 'cli') exit;
session_save_path(sys_get_temp_dir());
error_reporting(E_ALL);
set_error_handler(static function ($level, $message) { throw new RuntimeException($message); });
require __DIR__.'/../app/demo_catalog.php';
function renderGuestPage(string $route): string {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $route;
    parse_str(parse_url($route, PHP_URL_QUERY) ?? '', $_GET);
    ob_start();
    require __DIR__.'/../api/index.php';
    return ob_get_clean();
}
$routes = ['/', '/catalog.php', '/cart.php', '/login.php', '/register.php', '/catalog.php?category=sneakers&q=Metro'];
foreach (getDemoCatalogCategories() as $category) $routes[] = '/catalog.php?category='.$category['id'];
foreach (getDemoCatalogProducts() as $product) $routes[] = '/product.php?id='.$product['id'];
$links = [];
foreach ($routes as $route) {
    $html = renderGuestPage($route);
    if (!str_contains($html, '</html>')) throw new RuntimeException($route);
    if ($route === '/catalog.php' && (!str_contains($html,'20 results') || str_contains($html,'demo-005'))) {
        throw new RuntimeException('Catalog includes an archived style or is incomplete');
    }
    if (str_starts_with($route,'/catalog.php?category=') && !str_contains($route,'&') && !str_contains($html,'4 results')) {
        throw new RuntimeException('Unexpected category size '.$route);
    }
    if (str_contains($route, 'q=Metro') && (!str_contains($html,'Metro Court Low') || str_contains($html,'Harbor Canvas 5'))) {
        throw new RuntimeException('Search failed');
    }
    preg_match_all('/(?:href|src|action|data-photo)="([^"]+)"/i', $html, $matches);
    foreach ($matches[1] as $link) {
        if (preg_match('~^(?:#|https?:|mailto:|tel:)~i',$link)) continue;
        $path = parse_url(html_entity_decode($link), PHP_URL_PATH);
        if (!$path) continue;
        $links[$path] = true;
        if (!is_file(__DIR__.'/../public/'.ltrim($path,'/'))) throw new RuntimeException($path);
    }
}
echo count($routes).' rendered pages, '.count($links)." unique local file targets passed.\n";
