<?php

declare(strict_types=1);

namespace Tests;

final class AuthTest extends ApiTestCase
{
    public function testRegisterReturnsUserAndToken(): void
    {
        $response = $this->call('POST', '/api/auth/register', [
            'name' => 'Sohaima', 'email' => 'SOHAIMA@Example.com', 'password' => 'long enough',
        ]);

        self::assertSame(201, $response->status);
        self::assertSame('sohaima@example.com', $response->data['user']['email'] ?? null);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) ($response->data['token'] ?? ''));
        self::assertStringNotContainsString('password', $response->body());
    }

    public function testRegisterValidatesInput(): void
    {
        $response = $this->call('POST', '/api/auth/register', ['name' => '', 'email' => 'not-an-email', 'password' => 'short']);

        self::assertSame(422, $response->status);
        self::assertSame(['name', 'email', 'password'], array_keys($response->data['errors'] ?? []));
    }

    public function testDuplicateEmailIsRejected(): void
    {
        $this->registerUser();
        $response = $this->call('POST', '/api/auth/register', [
            'name' => 'Again', 'email' => 'sohaima@example.com', 'password' => 'another password',
        ]);

        self::assertSame(409, $response->status);
    }

    public function testLoginWithCorrectAndWrongPassword(): void
    {
        $this->registerUser();

        $ok = $this->call('POST', '/api/auth/login', ['email' => 'sohaima@example.com', 'password' => 'correct horse 1']);
        $wrong = $this->call('POST', '/api/auth/login', ['email' => 'sohaima@example.com', 'password' => 'wrong password']);

        self::assertSame(200, $ok->status);
        self::assertSame(401, $wrong->status);
    }

    public function testMeNeedsAValidTokenAndLogoutEndsTheSession(): void
    {
        $token = $this->registerUser();

        self::assertSame(401, $this->call('GET', '/api/auth/me')->status);
        self::assertSame(200, $this->call('GET', '/api/auth/me', null, $token)->status);
        self::assertSame(204, $this->call('POST', '/api/auth/logout', null, $token)->status);
        self::assertSame(401, $this->call('GET', '/api/auth/me', null, $token)->status);
    }

    public function testInvalidJsonBodyIsRejected(): void
    {
        $response = $this->api->handle(new \App\Http\Request('POST', '/api/auth/login', [], 'not json'));

        self::assertSame(400, $response->status);
    }
}
