<?php

declare(strict_types=1);

namespace App;

use App\Http\Request;
use App\Http\Response;
use App\Ml\MlClient;
use PDO;
use Throwable;

/**
 * Routes REST requests, applies CORS and turns errors into JSON responses.
 */
final class Api
{
    private readonly AuthService $auth;
    private readonly RecordRepository $records;
    private readonly PredictionService $predictions;

    public function __construct(
        private readonly PDO $pdo,
        private readonly MlClient $ml,
        private readonly Config $config,
    ) {
        $this->auth = new AuthService($pdo, $config->tokenTtlHours);
        $this->records = new RecordRepository($pdo);
        $this->predictions = new PredictionService($pdo, $ml, $this->records);
    }

    public function handle(Request $request): Response
    {
        if ($request->method === 'OPTIONS') {
            return $this->withCors($request, Response::empty(204));
        }
        try {
            $response = $this->route($request);
        } catch (ApiException $e) {
            $data = ['status' => 'error', 'message' => $e->getMessage()];
            if ($e->details !== []) {
                $data['errors'] = $e->details;
            }
            $response = Response::json($data, $e->status);
        } catch (Throwable $e) {
            error_log('Unhandled error: ' . $e->getMessage());
            $response = Response::json(['status' => 'error', 'message' => 'Internal server error.'], 500);
        }

        return $this->withCors($request, $response);
    }

    private function route(Request $request): Response
    {
        $path = rtrim($request->path, '/');
        $method = $request->method;

        $routes = [
            ['GET', '#^/api/health$#', fn (): Response => $this->health()],
            ['POST', '#^/api/auth/register$#', fn (): Response => Response::json($this->auth->register($this->body($request)), 201)],
            ['POST', '#^/api/auth/login$#', fn (): Response => Response::json($this->auth->login($this->body($request)))],
            ['POST', '#^/api/auth/logout$#', fn (): Response => $this->logout($request)],
            ['GET', '#^/api/auth/me$#', fn (): Response => Response::json(['user' => $this->requireUser($request)])],
            ['GET', '#^/api/model-info$#', fn (): Response => $this->modelInfo()],
            ['GET', '#^/api/records$#', fn (): Response => $this->listRecords($request)],
            ['GET', '#^/api/records/(\d+)$#', fn (int $id): Response => $this->showRecord($request, $id)],
            ['POST', '#^/api/predictions$#', fn (): Response => $this->createPrediction($request)],
            ['GET', '#^/api/predictions$#', fn (): Response => $this->listPredictions($request)],
            ['GET', '#^/api/predictions/(\d+)$#', fn (int $id): Response => $this->showPrediction($request, $id)],
        ];

        $pathMatched = false;
        foreach ($routes as [$routeMethod, $pattern, $handler]) {
            if (!preg_match($pattern, $path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($routeMethod === $method) {
                return isset($m[1]) ? $handler((int) $m[1]) : $handler();
            }
        }
        if ($pathMatched) {
            throw new ApiException(405, 'Method not allowed.');
        }
        throw new ApiException(404, 'Not found.');
    }

    private function health(): Response
    {
        $database = 'ok';
        try {
            $this->pdo->query('SELECT 1');
        } catch (Throwable) {
            $database = 'error';
        }
        $ml = $this->ml->isHealthy() ? 'ok' : 'unreachable';
        $ok = $database === 'ok' && $ml === 'ok';

        return Response::json([
            'status' => $ok ? 'ok' : 'degraded',
            'service' => 'backend-php',
            'php' => PHP_VERSION,
            'database' => $database,
            'ml_service' => $ml,
        ], $ok ? 200 : 503);
    }

    private function logout(Request $request): Response
    {
        $this->requireUser($request);
        $this->auth->logout((string) $request->bearerToken());

        return Response::empty(204);
    }

    private function modelInfo(): Response
    {
        $result = $this->ml->modelInfo();
        if ($result['status'] !== 200) {
            throw new ApiException(502, 'The ML service could not return model details.');
        }

        return Response::json($result['body']);
    }

    private function listRecords(Request $request): Response
    {
        $this->requireUser($request);

        return Response::json(['records' => $this->records->all()]);
    }

    private function showRecord(Request $request, int $id): Response
    {
        $this->requireUser($request);

        return Response::json(['record' => $this->records->find($id)]);
    }

    private function createPrediction(Request $request): Response
    {
        $user = $this->requireUser($request);

        return Response::json(['prediction' => $this->predictions->create((int) $user['id'], $this->body($request))], 201);
    }

    private function listPredictions(Request $request): Response
    {
        $user = $this->requireUser($request);

        return Response::json(['predictions' => $this->predictions->listForUser((int) $user['id'])]);
    }

    private function showPrediction(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        return Response::json(['prediction' => $this->predictions->find((int) $user['id'], $id)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requireUser(Request $request): array
    {
        $user = $this->auth->userForToken($request->bearerToken());
        if ($user === null) {
            throw new ApiException(401, 'Please log in.');
        }

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Request $request): array
    {
        $data = $request->json();
        if ($data === null) {
            throw new ApiException(400, 'Send a JSON object in the request body.');
        }

        return $data;
    }

    private function withCors(Request $request, Response $response): Response
    {
        $origin = $request->header('origin');
        $response = $response->withHeader('Vary', 'Origin');
        if ($origin !== null && in_array($origin, $this->config->allowedOrigins, true)) {
            $response = $response
                ->withHeader('Access-Control-Allow-Origin', $origin)
                ->withHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
                ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization')
                ->withHeader('Access-Control-Max-Age', '600');
        }

        return $response;
    }
}
