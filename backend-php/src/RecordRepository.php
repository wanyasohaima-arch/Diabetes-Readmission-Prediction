<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * The catalog of sample patient records that users can run predictions on.
 */
final class RecordRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $rows = $this->pdo->query('SELECT id, label, summary FROM records ORDER BY id')->fetchAll();

        return array_values(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'label' => (string) $row['label'],
            'summary' => json_decode((string) $row['summary'], true),
        ], $rows));
    }

    /**
     * @return array<string, mixed>
     */
    public function find(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT id, label, summary, features FROM records WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new ApiException(404, 'Patient record not found.');
        }

        return [
            'id' => (int) $row['id'],
            'label' => (string) $row['label'],
            'summary' => json_decode((string) $row['summary'], true),
            'features' => json_decode((string) $row['features'], true),
        ];
    }
}
