<?php

declare(strict_types=1);

namespace NoCall;

/** Result of a call and its metadata: request id, credits charged and balance. */
final class Response
{
    public function __construct(public readonly mixed $result, public readonly array $meta)
    {
    }
}
