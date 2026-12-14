<?php

declare(strict_types=1);

namespace App\Ml;

use App\ApiException;

/**
 * Calls the ML service over HTTP inside the Docker network.
 */
final class HttpMlClient implements MlClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly float $timeoutSeconds = 10.0,
    ) {
    }

    public function modelInfo(): array
    {
        return $this->request('GET', '/api/model-info');
    }

    public function predict(array $features): array
    {
        return $this->request('POST', '/api/predict', $features);
    }

    public function isHealthy(): bool
    {
        try {
            return $this->request('GET', '/api/health')['status'] === 200;
        } catch (ApiException) {
            return false;
        }
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $options = [
            'method' => $method,
            'timeout' => $this->timeoutSeconds,
            'ignore_errors' => true,
            'header' => "Accept: application/json\r\n",
        ];
        if ($payload !== null) {
            $options['header'] .= "Content-Type: application/json\r\n";
            $options['content'] = (string) json_encode($payload, JSON_PRESERVE_ZERO_FRACTION);
        }

        $body = @file_get_contents($this->baseUrl . $path, false, stream_context_create(['http' => $options]));
        $status = 0;
        foreach (http_get_last_response_headers() ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            }
        }
        if ($body === false || $status === 0) {
            throw new ApiException(502, 'The ML service is not reachable.');
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new ApiException(502, 'The ML service returned an invalid response.');
        }

        /** @var array<string, mixed> $decoded */
        return ['status' => $status, 'body' => $decoded];
    }
}
