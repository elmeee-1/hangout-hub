<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (preg_match('#^/assets/[A-Za-z0-9._-]+$#', $path) && is_file(__DIR__ . $path)) {
    return false;
}
if (str_starts_with($path, '/api/')) {
    require __DIR__ . '/api.php';
    return true;
}
require __DIR__ . '/index.php';
