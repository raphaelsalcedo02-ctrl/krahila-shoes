<?php
if (PHP_SAPI !== 'cli-server') exit;
if ($_SERVER['REQUEST_URI'] === '/responsive.html') {
    header('Content-Type: text/html; charset=UTF-8');
    readfile(__DIR__.'/responsive.html');
    return true;
}
return false;
