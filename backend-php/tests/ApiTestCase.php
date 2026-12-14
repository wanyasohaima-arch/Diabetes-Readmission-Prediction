<?php

declare(strict_types=1);

namespace Tests;

use App\Api;
use App\Config;
use App\Database;
use App\Http\Request;
use App\Http\Response;
use PHPUnit\Framework\TestCase;

abstract class ApiTestCase extends TestCase
{
    protected const ORIGIN = 'http://localhost:4200';

    protected Api $api;
    protected FakeMlClient $ml;

    protected function setUp(): void
    {
        $config = new Config(
            databasePath: ':memory:',
            mlServiceUrl: 'http://ml.test',
            allowedOrigins: [self::ORIGIN],
            tokenTtlHours: 8,
            catalogPath: dirname(__DIR__) . '/data/catalog.json',
        );
        $pdo = Database::connect(':memory:');
        Database::migrate($pdo);
        Database::seedCatalog($pdo, $config->catalogPath);
        $this->ml = new FakeMlClient();
        $this->api = new Api($pdo, $this->ml, $config);
    }

    /**
     * @param array<string, mixed>|null $json
     * @param array<string, string> $headers
     */
    protected function call(string $method, string $path, ?array $json = null, ?string $token = null, array $headers = []): Response
    {
        if ($token !== null) {
            $headers['authorization'] = 'Bearer ' . $token;
        }

        return $this->api->handle(new Request($method, $path, $headers, $json === null ? '' : (string) json_encode($json)));
    }

    protected function registerUser(string $email = 'sohaima@example.com'): string
    {
        $response = $this->call('POST', '/api/auth/register', [
            'name' => 'Test User', 'email' => $email, 'password' => 'correct horse 1',
        ]);
        self::assertSame(201, $response->status);
        self::assertIsArray($response->data);
        self::assertIsString($response->data['token']);

        return $response->data['token'];
    }
}
