<?php

declare(strict_types=1);

namespace App;

/**
 * Runtime settings, read from environment variables (see .env.example).
 */
final class Config
{
    /**
     * @param list<string> $allowedOrigins
     */
    public function __construct(
        public readonly string $databasePath,
        public readonly string $mlServiceUrl,
        public readonly array $allowedOrigins,
        public readonly int $tokenTtlHours,
        public readonly string $catalogPath,
    ) {
    }

    public static function fromEnvironment(): self
    {
        $origins = array_values(array_filter(array_map(
            'trim',
            explode(',', self::env('CORS_ALLOWED_ORIGINS', 'http://localhost:4200'))
        )));

        return new self(
            databasePath: self::env('DB_PATH', '/var/lib/app/app.sqlite'),
            mlServiceUrl: rtrim(self::env('ML_SERVICE_URL', 'http://ml-service:5000'), '/'),
            allowedOrigins: $origins,
            tokenTtlHours: max(1, (int) self::env('TOKEN_TTL_HOURS', '8')),
            catalogPath: self::env('CATALOG_PATH', dirname(__DIR__) . '/data/catalog.json'),
        );
    }

    private static function env(string $name, string $default): string
    {
        $value = getenv($name);

        return ($value === false || $value === '') ? $default : $value;
    }
}
