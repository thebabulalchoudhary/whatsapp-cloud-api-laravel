<?php

namespace App\Exceptions;

use Exception;

class WhatsAppApiException extends Exception
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 502,
        public readonly ?array $errorDetails = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
