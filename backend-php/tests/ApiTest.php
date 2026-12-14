<?php

declare(strict_types=1);

namespace Tests;

final class ApiTest extends ApiTestCase
{
    public function testHealthReportsDatabaseAndMlService(): void
    {
        $response = $this->call('GET', '/api/health');
        self::assertSame(200, $response->status);
        self::assertSame('ok', $response->data['ml_service'] ?? null);

        $this->ml->online = false;
        $response = $this->call('GET', '/api/health');
        self::assertSame(503, $response->status);
        self::assertSame('unreachable', $response->data['ml_service'] ?? null);
    }

    public function testCorsAllowsOnlyTheConfiguredOrigin(): void
    {
        $allowed = $this->call('OPTIONS', '/api/records', null, null, ['origin' => self::ORIGIN]);
        $other = $this->call('GET', '/api/health', null, null, ['origin' => 'http://evil.example']);

        self::assertSame(204, $allowed->status);
        self::assertSame(self::ORIGIN, $allowed->headers['Access-Control-Allow-Origin'] ?? null);
        self::assertStringContainsString('Authorization', $allowed->headers['Access-Control-Allow-Headers'] ?? '');
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $other->headers);
    }

    public function testRecordsNeedLoginAndListTheCatalog(): void
    {
        self::assertSame(401, $this->call('GET', '/api/records')->status);

        $token = $this->registerUser();
        $list = $this->call('GET', '/api/records', null, $token);
        self::assertSame(200, $list->status);
        self::assertCount(12, $list->data['records'] ?? []);
        self::assertArrayNotHasKey('features', $list->data['records'][0] ?? []);

        $detail = $this->call('GET', '/api/records/3', null, $token);
        self::assertSame(200, $detail->status);
        self::assertCount(41, $detail->data['record']['features'] ?? []);

        self::assertSame(404, $this->call('GET', '/api/records/999', null, $token)->status);
    }

    public function testPredictionForARecordIsSavedToTheUsersHistory(): void
    {
        $token = $this->registerUser();

        $created = $this->call('POST', '/api/predictions', ['record_id' => 2], $token);
        self::assertSame(201, $created->status);
        self::assertSame(0.1234, $created->data['prediction']['probability'] ?? null);
        self::assertSame(2, $created->data['prediction']['record_id'] ?? null);
        self::assertCount(41, $this->ml->received[0]);

        $history = $this->call('GET', '/api/predictions', null, $token);
        self::assertCount(1, $history->data['predictions'] ?? []);

        $id = (int) ($created->data['prediction']['id'] ?? 0);
        self::assertSame(200, $this->call('GET', '/api/predictions/' . $id, null, $token)->status);
    }

    public function testEditedValuesForARecordAreUsedAndLinkedToTheRecord(): void
    {
        $token = $this->registerUser();
        $features = ['time_in_hospital' => 5, 'A1Cresult' => null];

        $created = $this->call('POST', '/api/predictions', ['record_id' => 4, 'features' => $features], $token);

        self::assertSame(201, $created->status);
        self::assertSame(4, $created->data['prediction']['record_id'] ?? null);
        self::assertSame($features, $this->ml->received[0]);
        self::assertSame(422, $this->call('POST', '/api/predictions', ['features' => [1, 2]], $token)->status);
        self::assertSame(422, $this->call('POST', '/api/predictions', [], $token)->status);
    }

    public function testUsersCannotSeeEachOthersPredictions(): void
    {
        $first = $this->registerUser('first@example.com');
        $second = $this->registerUser('second@example.com');
        $created = $this->call('POST', '/api/predictions', ['record_id' => 1], $first);
        $id = (int) ($created->data['prediction']['id'] ?? 0);

        self::assertSame(404, $this->call('GET', '/api/predictions/' . $id, null, $second)->status);
        self::assertCount(0, $this->call('GET', '/api/predictions', null, $second)->data['predictions'] ?? [1]);
    }

    public function testInvalidFeaturesFromTheMlServiceBecome422(): void
    {
        $token = $this->registerUser();
        $response = $this->call('POST', '/api/predictions', ['features' => ['time_in_hospital' => 99]], $token);

        self::assertSame(422, $response->status);
        self::assertArrayHasKey('time_in_hospital', $response->data['errors'] ?? []);
    }

    public function testMlServiceDownGives502(): void
    {
        $token = $this->registerUser();
        $this->ml->online = false;

        self::assertSame(502, $this->call('POST', '/api/predictions', ['record_id' => 1], $token)->status);
    }

    public function testUnknownRouteAndWrongMethod(): void
    {
        self::assertSame(404, $this->call('GET', '/api/nothing')->status);
        self::assertSame(405, $this->call('DELETE', '/api/records')->status);
    }
}
