<?php

declare(strict_types=1);

namespace App;

use DateInterval;
use DateTimeImmutable;
use PDO;
use PDOException;

/**
 * Registration, login and token-based sessions.
 *
 * Tokens are random 32-byte values. Only their SHA-256 hash is stored.
 */
final class AuthService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly int $tokenTtlHours,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{user: array<string, mixed>, token: string}
     */
    public function register(array $input): array
    {
        $name = trim(is_string($input['name'] ?? null) ? $input['name'] : '');
        $email = strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';

        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Enter a name of up to 100 characters.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (strlen($password) < 8 || strlen($password) > 200) {
            $errors['password'] = 'Use at least 8 characters.';
        }
        if ($errors !== []) {
            throw new ApiException(422, 'Please correct the marked fields.', $errors);
        }

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (name, email, password_hash, created_at) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), self::now()]);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'UNIQUE')) {
                throw new ApiException(409, 'An account with this email already exists.', ['email' => 'Already registered.']);
            }
            throw $e;
        }
        $user = $this->findUser((int) $this->pdo->lastInsertId());

        return ['user' => $user, 'token' => $this->createSession((int) $user['id'])];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{user: array<string, mixed>, token: string}
     */
    public function login(array $input): array
    {
        $email = strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';

        $stmt = $this->pdo->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if (!is_array($row) || !password_verify($password, (string) $row['password_hash'])) {
            throw new ApiException(401, 'Email or password is incorrect.');
        }

        return ['user' => $this->findUser((int) $row['id']), 'token' => $this->createSession((int) $row['id'])];
    }

    public function logout(string $token): void
    {
        $this->pdo->prepare('DELETE FROM sessions WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    }

    /**
     * The user for a valid, unexpired token, or null.
     *
     * @return array<string, mixed>|null
     */
    public function userForToken(?string $token): ?array
    {
        if ($token === null) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.name, u.email, u.created_at FROM sessions s JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = ? AND s.expires_at > ?'
        );
        $stmt->execute([hash('sha256', $token), self::now()]);
        $user = $stmt->fetch();

        return is_array($user) ? self::publicUser($user) : null;
    }

    private function createSession(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $expires = (new DateTimeImmutable('now'))->add(new DateInterval('PT' . $this->tokenTtlHours . 'H'));
        $this->pdo->prepare('DELETE FROM sessions WHERE expires_at <= ?')->execute([self::now()]);
        $this->pdo->prepare('INSERT INTO sessions (token_hash, user_id, expires_at) VALUES (?, ?, ?)')
            ->execute([hash('sha256', $token), $userId, $expires->format(DATE_ATOM)]);

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function findUser(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, email, created_at FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $user = $stmt->fetch();

        return is_array($user) ? self::publicUser($user) : [];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function publicUser(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    private static function now(): string
    {
        return (new DateTimeImmutable('now'))->format(DATE_ATOM);
    }
}
