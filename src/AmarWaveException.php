<?php

declare(strict_types=1);

namespace AmarWave\Laravel;

use RuntimeException;

class AmarWaveException extends RuntimeException
{
    /** @var int */
    private $statusCode;

    /** @var string */
    private $responseBody;

    public function __construct(string $message, int $statusCode = 0, string $responseBody = '')
    {
        parent::__construct($message);

        $this->statusCode   = $statusCode;
        $this->responseBody = $responseBody;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getResponseBody(): string
    {
        return $this->responseBody;
    }
}
