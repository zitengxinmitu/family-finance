<?php

namespace App\Support;

use RuntimeException;

class BusinessException extends RuntimeException
{
    public function __construct(
        public readonly int $errorCode,
        string $message,
        public readonly int $httpStatus = 400,
        public readonly mixed $data = null,
    ) {
        parent::__construct($message);
    }
}
