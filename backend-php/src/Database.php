<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * SQLite storage: users, login sessions, the patient record catalog and predictions.
 */
final class Database
{
    public static function connect(string $path): PDO
    {
        if ($path !== ':memory:') {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }

    public static function migrate(PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS sessions (
                token_hash TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                expires_at TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS records (
                id INTEGER PRIMARY KEY,
                label TEXT NOT NULL,
                summary TEXT NOT NULL,
                features TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS predictions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                record_id INTEGER REFERENCES records(id),
                features TEXT NOT NULL,
                probability REAL NOT NULL,
                above_threshold INTEGER NOT NULL,
                model TEXT NOT NULL,
                created_at TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_predictions_user ON predictions(user_id, id);
            SQL);
    }

    /**
     * Load the sample patient records into an empty catalog.
     */
    public static function seedCatalog(PDO $pdo, string $catalogPath): void
    {
        if ((int) $pdo->query('SELECT COUNT(*) FROM records')->fetchColumn() > 0) {
            return;
        }
        $raw = is_file($catalogPath) ? file_get_contents($catalogPath) : false;
        $records = $raw === false ? null : json_decode($raw, true);
        if (!is_array($records)) {
            return;
        }
        $insert = $pdo->prepare('INSERT INTO records (id, label, summary, features) VALUES (?, ?, ?, ?)');
        $pdo->beginTransaction();
        foreach ($records as $record) {
            if (!is_array($record) || !isset($record['id'], $record['label'], $record['summary'], $record['features'])) {
                continue;
            }
            $insert->execute([
                (int) $record['id'],
                (string) $record['label'],
                (string) json_encode($record['summary']),
                (string) json_encode($record['features']),
            ]);
        }
        $pdo->commit();
    }
}
