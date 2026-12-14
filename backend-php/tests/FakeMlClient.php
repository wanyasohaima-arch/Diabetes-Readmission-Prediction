<?php

declare(strict_types=1);

namespace Tests;

use App\ApiException;
use App\Ml\MlClient;

/**
 * Stands in for the Python ML service in unit tests.
 */
final class FakeMlClient implements MlClient
{
    public bool $online = true;

    /** @var list<array<string, mixed>> */
    public array $received = [];

    public function modelInfo(): array
    {
        $this->assertOnline();

        return ['status' => 200, 'body' => ['model' => 'Fake model', 'fields' => []]];
    }

    public function predict(array $features): array
    {
        $this->assertOnline();
        $this->received[] = $features;
        if (($features['time_in_hospital'] ?? null) === 99) {
            return ['status' => 400, 'body' => ['status' => 'error', 'errors' => ['time_in_hospital' => 'Must be between 1 and 14.']]];
        }

        return ['status' => 200, 'body' => [
            'status' => 'success', 'probability' => 0.1234, 'above_threshold' => false,
            'base_rate' => 0.1116, 'threshold' => 0.5, 'model' => 'Fake model',
        ]];
    }

    public function isHealthy(): bool
    {
        return $this->online;
    }

    private function assertOnline(): void
    {
        if (!$this->online) {
            throw new ApiException(502, 'The ML service is not reachable.');
        }
    }
}
