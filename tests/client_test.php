<?php

declare(strict_types=1);

// Plain PHP, so the tests need no packages.
foreach (['Response', 'NoCallException', 'Client'] as $class) {
    require __DIR__ . "/../src/$class.php";
}

$file = tempnam(sys_get_temp_dir(), 'nocall');
$port = random_int(20000, 50000);
$null = ['file', '/dev/null', 'w'];
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/server.php'], [1 => $null, 2 => $null], $pipes, null, ['NOCALL_TEST_STATE' => $file]);
register_shutdown_function(static function () use ($server, $file): void {
    proc_terminate($server);
    unlink($file);
});
for ($i = 0; $i < 50 && !($socket = @fsockopen('127.0.0.1', $port)); $i++) {
    usleep(100_000);
}
fclose($socket);

$prepare = static fn (array ...$answers) => file_put_contents($file, json_encode(['seen' => [], 'answers' => $answers]));
$seen = static fn (): array => json_decode(file_get_contents($file), true)['seen'];
$check = static function (string $name, mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        echo "FAIL $name: ", json_encode([$expected, $actual]), "\n";
        exit(1);
    }
    echo "ok $name\n";
};
$error = static function (callable $run): ?Throwable {
    try {
        $run();
    } catch (Throwable $e) {
        return $e;
    }

    return null;
};

$client = new NoCall\Client('test-key', "http://127.0.0.1:$port");
$ok = [200, null, ['data' => ['tool' => 'who-calls', 'result' => ['found' => true]], 'meta' => ['unitsCharged' => 1]]];

$prepare($ok);
$answer = $client->whoCalls('+12025550123', 'US');
$check('result', [['found' => true], 1], [$answer->result, $answer->meta['unitsCharged']]);
$check('request', ['POST /v2/who-calls', 'Bearer test-key'], [$seen()[0]['line'], $seen()[0]['auth']]);
$check('body', ['phone' => '+12025550123', 'country' => 'US'], json_decode($seen()[0]['body'], true));

$prepare([503, 0, ['error' => ['code' => 'tool_warming']]], $ok);
$client->whoCalls('+12025550123');
$keys = array_column($seen(), 'key');
$check('retry keeps the key', [2, 1, 32], [count($keys), count(array_unique($keys)), strlen($keys[0])]);

$prepare([422, null, ['error' => ['code' => 'invalid_phone', 'message' => 'Bad phone', 'requestId' => 'r2']]], [429, 90000, ['error' => ['code' => 'quota_exceeded']]]);
$e = $error(static fn () => $client->whoCalls('x'));
$check('error', [422, 'invalid_phone', 'r2', 'Bad phone'], [$e->status, $e->errorCode, $e->requestId, $e->getMessage()]);
$e = $error(static fn () => $client->whoCalls('x'));
$check('quota is not retried', [90000, 2], [$e->retryAfter, count($seen())]);

$prepare([200, null, ['data' => ['items' => []], 'meta' => []]], [200, null, ['data' => ['key' => []], 'meta' => []]], $ok);
$check('bulk', ['items' => []], $client->bulk('phone-risk', [['phone' => '+12025550123']])->result);
$check('account', ['key' => []], $client->account()->result);
$client->call('sms-campaigns');
$check('paths', ['POST /v1/data/bulk-lookups', 'GET /v1/data/account', 'POST /v2/sms-campaigns'], array_column($seen(), 'line'));
$check('empty input is an object', '{}', $seen()[2]['body']);
$check('invalid tool', InvalidArgumentException::class, get_class($error(static fn () => $client->call('../v1/data/account'))));
