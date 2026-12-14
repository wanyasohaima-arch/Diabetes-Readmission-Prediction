<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/**
 * An error that is returned to the client as a JSON response.
 */
final class ApiException extends RuntimeException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
