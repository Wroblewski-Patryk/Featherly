<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

final class StoredHtmlSanitizationException extends RuntimeException
{
    public function __construct(
        private readonly string $errorCode,
        private readonly string $fieldPath,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Stored HTML could not be processed safely.', 0, $previous);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function fieldPath(): string
    {
        return $this->fieldPath;
    }
}
