<?php

declare(strict_types=1);

namespace App;

use App\Ml\MlClient;
use DateTimeImmutable;
use PDO;

/**
 * Sends patient features to the ML service and stores each result for the user.
 */
final class PredictionService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly MlClient $ml,
        private readonly RecordRepository $records,
    ) {
    }

    /**
     * Predict for a catalog record ({"record_id": 3}), for submitted features
     * ({"features": {...}}), or for a record with edited values (both), and
     * save the result.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $userId, array $input): array
    {
        $recordId = null;
        $features = null;
        if (isset($input['record_id'])) {
            if (!is_int($input['record_id'])) {
                throw new ApiException(422, 'record_id must be a whole number.', ['record_id' => 'Must be a whole number.']);
            }
            $record = $this->records->find($input['record_id']);
            $recordId = (int) $record['id'];
            $features = is_array($record['features']) ? $record['features'] : [];
        }
        if (isset($input['features'])) {
            if (!is_array($input['features']) || array_is_list($input['features'])) {
                throw new ApiException(422, 'features must be an object.', ['features' => 'Must be an object.']);
            }
            $features = $input['features'];
        }
        if ($features === null) {
            throw new ApiException(422, 'Send a record_id or a features object.');
        }

        /** @var array<string, mixed> $features */
        $result = $this->ml->predict($features);
        if ($result['status'] === 400) {
            $errors = is_array($result['body']['errors'] ?? null) ? $result['body']['errors'] : [];
            throw new ApiException(422, 'Some patient values are not valid.', $errors);
        }
        if ($result['status'] !== 200 || !isset($result['body']['probability'])) {
            throw new ApiException(502, 'The ML service could not make a prediction.');
        }

        $body = $result['body'];
        $probability = is_numeric($body['probability']) ? (float) $body['probability'] : 0.0;
        $stmt = $this->pdo->prepare(
            'INSERT INTO predictions (user_id, record_id, features, probability, above_threshold, model, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $recordId,
            (string) json_encode($features),
            $probability,
            !empty($body['above_threshold']) ? 1 : 0,
            is_string($body['model'] ?? null) ? $body['model'] : 'unknown',
            (new DateTimeImmutable('now'))->format(DATE_ATOM),
        ]);

        return $this->find($userId, (int) $this->pdo->lastInsertId()) + [
            'base_rate' => $body['base_rate'] ?? null,
            'threshold' => $body['threshold'] ?? null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.record_id, r.label, p.probability, p.above_threshold, p.model, p.created_at
             FROM predictions p LEFT JOIN records r ON r.id = p.record_id
             WHERE p.user_id = ? ORDER BY p.id DESC'
        );
        $stmt->execute([$userId]);

        return array_values(array_map(self::present(...), $stmt->fetchAll()));
    }

    /**
     * @return array<string, mixed>
     */
    public function find(int $userId, int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.record_id, r.label, p.features, p.probability, p.above_threshold, p.model, p.created_at
             FROM predictions p LEFT JOIN records r ON r.id = p.record_id
             WHERE p.user_id = ? AND p.id = ?'
        );
        $stmt->execute([$userId, $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new ApiException(404, 'Prediction not found.');
        }

        return self::present($row) + ['features' => json_decode((string) $row['features'], true)];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'record_id' => $row['record_id'] === null ? null : (int) $row['record_id'],
            'record_label' => $row['label'] === null ? null : (string) $row['label'],
            'probability' => (float) $row['probability'],
            'above_threshold' => (bool) $row['above_threshold'],
            'model' => (string) $row['model'],
            'created_at' => (string) $row['created_at'],
        ];
    }
}
