<?php

declare(strict_types=1);

namespace App\Ml;

/**
 * Talks to the Python ML inference service.
 */
interface MlClient
{
    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function modelInfo(): array;

    /**
     * @param array<string, mixed> $features
     * @return array{status: int, body: array<string, mixed>}
     */
    public function predict(array $features): array;

    public function isHealthy(): bool;
}
