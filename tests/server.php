<?php

// Router for PHP's built-in server: logs the request and sends the next prepared answer.
$file = getenv('NOCALL_TEST_STATE');
$state = json_decode(file_get_contents($file), true);
$state['seen'][] = [
    'line' => $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI'],
    'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'key' => $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null,
    'body' => file_get_contents('php://input'),
];
[$status, $retryAfter, $body] = array_shift($state['answers']);
file_put_contents($file, json_encode($state));
http_response_code($status);
if ($retryAfter !== null) {
    header("Retry-After: $retryAfter");
}
echo json_encode($body);
