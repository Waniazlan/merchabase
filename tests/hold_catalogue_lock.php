<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
$db = new Merchabase\Database();
$db->transaction(function () use ($db): void {
    $db->execute('LOCK TABLE PRODUCT_SUPPLIER IN EXCLUSIVE MODE NOWAIT');
    echo "locked\n";
    flush();
    // Wait for the test client, with a bounded lifetime if it crashes.
    $read = [STDIN];
    $write = $except = [];
    stream_select($read, $write, $except, 20);
});
