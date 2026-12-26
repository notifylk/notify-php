<?php

declare(strict_types=1);

// Router for PHP's built-in server, used by the cURL client's integration test.

$uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$path = parse_url($uri, PHP_URL_PATH);

if ($path === '/slow') {
    sleep(3);
}

$headers = [];
foreach ($_SERVER as $name => $value) {
    if (str_starts_with($name, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = $value;
    }
}
if (isset($_SERVER['CONTENT_TYPE'])) {
    $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
}
if (isset($_SERVER['CONTENT_LENGTH'])) {
    $headers['content-length'] = $_SERVER['CONTENT_LENGTH'];
}

if ($path === '/slow-body') {
    http_response_code(200);
    header('Content-Type: application/json');
    header('Content-Length: 28');
    echo '{"data":';
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
    sleep(3);
    echo '{"name":"Acme Ltd"}}';

    return;
}

http_response_code($path === '/missing' ? 404 : 200);
header('Content-Type: application/json');
header('X-Request-Id: test-request-id');
header('X-Multi: one');
header('X-Multi: two', false);

echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $uri,
    'headers' => $headers,
    'body' => file_get_contents('php://input'),
]);
