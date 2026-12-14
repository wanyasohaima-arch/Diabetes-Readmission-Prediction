<?php

declare(strict_types=1);

use App\Api;
use App\Config;
use App\Database;
use App\Http\Request;
use App\Ml\HttpMlClient;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = Config::fromEnvironment();
$pdo = Database::connect($config->databasePath);
Database::migrate($pdo);
Database::seedCatalog($pdo, $config->catalogPath);

$api = new Api($pdo, new HttpMlClient($config->mlServiceUrl), $config);
$api->handle(Request::fromGlobals())->send();
