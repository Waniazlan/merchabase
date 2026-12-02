<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/health';
$_GET = [];
if (($argv[1] ?? '') === 'database') {
    // A refused local endpoint tests outages without stopping Oracle or changing .env.
    putenv('DB_PORT=1');
} elseif (extension_loaded('oci8')) {
    throw new RuntimeException('Run the driver test with PHP without OCI8 loaded.');
}
ob_start();
(new Merchabase\Api())->run();
$body = ob_get_clean();
$json = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
if (http_response_code() !== 503 || !isset($json['error']) || str_contains($body, 'ORA-')
    || str_contains($body, Merchabase\Config::get('DB_PASSWORD'))) {
    throw new RuntimeException('Unavailable dependency did not return a safe 503.');
}
echo 'PASS: ' . (($argv[1] ?? '') === 'database' ? 'unreachable Oracle' : 'missing OCI8') . " returns safe 503\n";
