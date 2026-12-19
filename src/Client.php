<?php

declare(strict_types=1);

namespace NoCall;

final class Client
{
    private const VERSION = '0.1.0';
    private const MAX_WAIT_SECONDS = 30;

    private readonly string $apiKey;
    private readonly string $baseUrl;

    public function __construct(
        #[\SensitiveParameter] ?string $apiKey = null,
        string $baseUrl = 'https://api.nocall.io',
        private readonly int $timeout = 30,
        private readonly int $maxRetries = 2,
    ) {
        $key = $apiKey ?? (getenv('NOCALL_API_KEY') ?: '');
        if ($key === '') {
            throw new \InvalidArgumentException('Pass an API key or set NOCALL_API_KEY');
        }
        $this->apiKey = $key;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /** Runs any tool, for example call('sms-check', ['message' => $text, 'country' => 'GB']). */
    public function call(string $tool, array $input = [], ?string $idempotencyKey = null): Response
    {
        if (!preg_match('/\A[a-z0-9-]+\z/', $tool)) {
            throw new \InvalidArgumentException("Invalid tool: $tool");
        }
        $answer = $this->request("/v2/$tool", $input, $idempotencyKey);

        return new Response($answer['data']['result'] ?? null, $answer['meta'] ?? []);
    }

    /** Who is calling: risk, reports and verified business of a number. */
    public function whoCalls(string $phone, ?string $country = null, ?string $idempotencyKey = null): Response
    {
        return $this->call('who-calls', array_filter(['phone' => $phone, 'country' => $country], 'is_string'), $idempotencyKey);
    }

    /**
     * Up to 50 numbers in one request. Each item has its own data or error.
     *
     * @param list<array{phone: string, country?: string}> $inputs
     */
    public function bulk(string $product, array $inputs, ?string $idempotencyKey = null): Response
    {
        $answer = $this->request('/v1/data/bulk-lookups', ['product' => $product, 'inputs' => $inputs], $idempotencyKey);

        return new Response($answer['data'] ?? null, $answer['meta'] ?? []);
    }

    /** Credits and key status. Free. */
    public function account(): Response
    {
        $answer = $this->request('/v1/data/account');

        return new Response($answer['data'] ?? null, $answer['meta'] ?? []);
    }

    private function request(string $path, ?array $body = null, ?string $idempotencyKey = null): array
    {
        $headers = ["Authorization: Bearer $this->apiKey", 'Accept: application/json'];
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_USERAGENT => 'nocall-php/' . self::VERSION,
        ];
        if ($body !== null) {
            // The key stays the same in every retry, so a lookup is never charged twice.
            array_push($headers, 'Content-Type: application/json', 'Idempotency-Key: ' . ($idempotencyKey ?? bin2hex(random_bytes(16))));
            $options[CURLOPT_POSTFIELDS] = json_encode($body === [] ? new \stdClass() : $body, JSON_THROW_ON_ERROR);
        }
        $options[CURLOPT_HTTPHEADER] = $headers;

        for ($attempt = 0; ; $attempt++) {
            $backoff = 0.5 * 2 ** $attempt;
            $retryAfter = null;
            $curl = curl_init($this->baseUrl . $path);
            curl_setopt_array($curl, $options);
            curl_setopt($curl, CURLOPT_HEADERFUNCTION, static function ($curl, string $line) use (&$retryAfter): int {
                if (preg_match('/\Aretry-after:\s*(\d{1,9})\s*\z/i', $line, $match)) {
                    $retryAfter = (int) $match[1];
                }

                return strlen($line);
            });
            $payload = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($payload === false) {
                if ($attempt >= $this->maxRetries) {
                    throw new NoCallException(curl_error($curl));
                }
                usleep((int) ($backoff * 1_000_000));
                continue;
            }
            $answer = json_decode($payload, true);
            if ($status >= 200 && $status < 300 && is_array($answer)) {
                return $answer;
            }
            $retryable = $status >= 500 || (in_array($status, [409, 429], true) && $retryAfter !== null);
            $wait = $retryAfter ?? $backoff;
            if (!$retryable || $attempt >= $this->maxRetries || $wait > self::MAX_WAIT_SECONDS) {
                $error = $answer['error'] ?? [];
                throw new NoCallException(
                    $error['message'] ?? "HTTP $status",
                    $status,
                    $error['code'] ?? 'http_error',
                    $error['requestId'] ?? null,
                    $error['details'] ?? [],
                    $retryAfter,
                );
            }
            usleep((int) ($wait * 1_000_000));
        }
    }
}
