<?php

declare(strict_types=1);

$fixture = file_get_contents(__DIR__.'/gateway.json');
$input = file_get_contents('php://input');
$cases = is_string($fixture) ? json_decode($fixture, true) : null;
$body = is_string($input) ? json_decode($input, true) : null;
$method = $_SERVER['REQUEST_METHOD'] ?? null;
$uri = $_SERVER['REQUEST_URI'] ?? null;
foreach (is_array($cases) ? $cases : [] as $case) {
    if (! is_array($case) || ! is_string($case['method'] ?? null) || ! is_string($case['path'] ?? null) || ! is_int($case['status'] ?? null)) {
        continue;
    }
    if ($method !== $case['method'] || $uri !== '/proxy/api/rest/version/99/merchant/TEST%2Feu/'.$case['path']) {
        continue;
    }
    if ($body != ($case['body'] ?? null)) {
        continue;
    }
    if (($_SERVER['PHP_AUTH_USER'] ?? null) !== 'merchant.TEST/eu' || ($_SERVER['PHP_AUTH_PW'] ?? null) !== 'fixture-password') {
        break;
    }
    if ($case['status'] === 307) {
        header('Location: /unexpected');
    }
    http_response_code($case['status']);
    echo json_encode($case['response'] ?? null);

    return;
}
http_response_code(500);
