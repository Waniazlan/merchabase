<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
try {
    require dirname(__DIR__) . '/app/bootstrap.php';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $assets = [
        '/assets/app.css' => ['assets/app.css', 'text/css'],
        '/assets/bootstrap.min.css' => ['assets/bootstrap.min.css', 'text/css'],
        '/assets/app.js' => ['assets/app.js', 'text/javascript'],
        '/assets/decimal.js' => ['assets/decimal.js', 'text/javascript'],
    ];
    if ($path === '/' || isset($assets[$path])) {
        (new Merchabase\Api())->localOnly();
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            http_response_code(405);
            header('Allow: GET, HEAD');
            exit;
        }
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        if ($path === '/') {
            header('Content-Type: text/html; charset=utf-8');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
                require __DIR__ . '/views/shell.php';
            }
        } else {
            header('Content-Type: ' . $assets[$path][1] . '; charset=utf-8');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
                readfile(__DIR__ . '/' . $assets[$path][0]);
            }
        }
        exit;
    }
    (new Merchabase\Api())->run();
} catch (Merchabase\ApiError $error) {
    http_response_code($error->status);
    header('Content-Type: application/json');
    echo json_encode(['error' => ['message' => $error->getMessage()]], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('API bootstrap failed: ' . get_class($error));
    http_response_code(500);
    header('Content-Type: application/json');
    echo '{"error":{"message":"Application configuration unavailable."}}';
}
