<?php

declare(strict_types=1);

$publicDir = realpath(__DIR__ . '/public');
if ($publicDir === false) {
    http_response_code(500);
    exit('Каталог public/ не найден.');
}

$uriPath = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$insidePublic = static fn (string $path): bool => str_starts_with($path, $publicDir . DIRECTORY_SEPARATOR);

$resolve = static function (string $rel) use ($publicDir, $insidePublic): ?array {
    if ($rel === '' || $rel === '/') {
        return ['file' => $publicDir . DIRECTORY_SEPARATOR . 'index.php', 'pathInfo' => null];
    }
    $full = realpath($publicDir . $rel);
    if ($full !== false && $insidePublic($full) && is_file($full)) {
        return ['file' => $full, 'pathInfo' => null];
    }
    if (preg_match('#^(.+?\.php)(/.*)$#i', $rel, $m) === 1) {
        $full = realpath($publicDir . $m[1]);
        if ($full !== false && $insidePublic($full) && is_file($full)) {
            return ['file' => $full, 'pathInfo' => $m[2]];
        }
    }
    return null;
};

if ($uriPath === '/public' || $uriPath === '/public/') {
    require $publicDir . DIRECTORY_SEPARATOR . 'index.php';
    return true;
}
if (str_starts_with($uriPath, '/public/')) {
    if ($resolve(substr($uriPath, 7)) !== null) {
        return false;
    }
    http_response_code(404);
    exit('Страница не найдена.');
}

$match = $resolve($uriPath);
if ($match !== null) {
    if ($match['pathInfo'] !== null) {
        $_SERVER['PATH_INFO'] = $match['pathInfo'];
    }
    if (strtolower(pathinfo($match['file'], PATHINFO_EXTENSION)) === 'php') {
        require $match['file'];
        return true;
    }
    $mime = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'json' => 'application/json; charset=utf-8',
        'txt' => 'text/plain; charset=utf-8',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
    ];
    $ext = strtolower(pathinfo($match['file'], PATHINFO_EXTENSION));
    header('Content-Type: ' . ($mime[$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . (string) filesize($match['file']));
    header('X-Content-Type-Options: nosniff');
    readfile($match['file']);
    return true;
}

http_response_code(403);
exit('Доступ запрещён.');