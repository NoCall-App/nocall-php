<?php

declare(strict_types=1);

namespace NoCall;

/** An error answer of the API. Status 0 means the API could not be reached. */
final class NoCallException extends \RuntimeException
{
    /** @param list<mixed> $details */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly string $errorCode = 'network_error',
        public readonly ?string $requestId = null,
        public readonly array $details = [],
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $status);
    }
}
