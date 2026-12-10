<?php

declare(strict_types=1);

/*
 * Run from a fresh Composer project that installed this package without
 * allowing the php-http/discovery plugin and without any HTTP client:
 *
 *     php check.php vendor/autoload.php
 *
 * It checks that a Client can be constructed and that it uses the cURL fallback.
 */

use Notify\Client;
use Notify\Internal\Curl\CurlClient;

$autoload = $argv[1] ?? 'vendor/autoload.php';
require $autoload;

$client = new Client('nlk_test', ['timeout' => 5]);

$httpClient = (new ReflectionProperty($client->transport(), 'httpClient'))->getValue($client->transport());
if (!$httpClient instanceof CurlClient) {
    fwrite(STDERR, 'Expected the cURL fallback client, got ' . get_debug_type($httpClient) . "\n");
    exit(1);
}

echo "OK: Client constructed with the cURL fallback.\n";
