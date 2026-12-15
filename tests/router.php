<?php

declare(strict_types=1);

$cases = json_decode(file_get_contents(__DIR__.'/gateway.json'), true);
$body = json_decode(file_get_contents('php://input'), true);
foreach ($cases as $case) {
    if ($_SERVER['REQUEST_METHOD'] !== $case['method'] || $_SERVER['REQUEST_URI'] !== '/proxy/api/rest/version/99/merchant/TEST%2Feu/'.$case['path']) {
        continue;
    }
    if ($body != $case['body']) {
        continue;
    }
    if (($_SERVER['PHP_AUTH_USER'] ?? null) !== 'merchant.TEST/eu' || ($_SERVER['PHP_AUTH_PW'] ?? null) !== 'fixture-password') {
        break;
    }
    if ($case['status'] === 307) {
        header('Location: /unexpected');
    }
    http_response_code($case['status']);
    echo json_encode($case['response']);

    return;
}
http_response_code(500);
