<?php

declare(strict_types=1);

namespace App\Http;

final class Response
{
    /**
     * @param array<string, mixed>|list<mixed>|null $data
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly array|null $data = null,
        public array $headers = [],
    ) {
    }

    /**
     * @param array<string, mixed>|list<mixed> $data
     */
    public static function json(array $data, int $status = 200): self
    {
        return new self($status, $data, ['Content-Type' => 'application/json']);
    }

    public static function empty(int $status = 204): self
    {
        return new self($status);
    }

    public function withHeader(string $name, string $value): self
    {
        $copy = clone $this;
        $copy->headers[$name] = $value;

        return $copy;
    }

    public function body(): string
    {
        if ($this->data === null) {
            return '';
        }

        return (string) json_encode($this->data, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body();
    }
}
