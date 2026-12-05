<?php
/**
 * DSS Backend — single front controller.
 *
 * Routing is done in plain PHP so there are zero Composer dependencies.
 * All paths are versioned under `/api` to match the frontend's expectations.
 *
 * Quick start:
 *   1. Copy `config/config.example.php` to `config/config.php`.
 *   2. Adjust DB credentials.
 *   3. Import `database/schema.sql` into your MySQL / SQLite database.
 *   4. Point a vhost at `public/`.
 *   5. Set `DSS.config.USE_API = true` in the frontend to talk to this API.
 */
declare(strict_types=1);

require __DIR__ . '/../src/Config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Response.php';
require __DIR__ . '/../src/Router.php';
require __DIR__ . '/../src/Validator.php';
require __DIR__ . '/../src/Wsm.php';

foreach (glob(__DIR__ . '/../src/Models/*.php') as $f) { require_once $f; }
foreach (glob(__DIR__ . '/../src/Controllers/*.php') as $f) { require_once $f; }

use DSS\Config;
use DSS\Database;
use DSS\Response;
use DSS\Router;
use DSS\Controllers\DashboardController;
use DSS\Controllers\StudentsController;
use DSS\Controllers\SpecializationsController;
use DSS\Controllers\CriteriaController;
use DSS\Controllers\EvaluationsController;
use DSS\Controllers\ResultsController;

// ---- 1. Load configuration --------------------------------------------------
$configFile = __DIR__ . '/../config/config.php';
if (!is_file($configFile)) {
    $configFile = __DIR__ . '/../config/config.example.php';
}
$config = Config::load($configFile);
date_default_timezone_set($config['timezone'] ?? 'UTC');

// ---- 2. CORS preflight ------------------------------------------------------
$cors = $config['cors'] ?? [];
header('Vary: Origin');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin && (in_array('*', $cors['allowed_origins'] ?? [], true) || in_array($origin, $cors['allowed_origins'] ?? [], true))) {
    header('Access-Control-Allow-Origin: ' . ($origin ?: '*'));
    header('Access-Control-Allow-Methods: ' . implode(', ', $cors['allowed_methods'] ?? ['GET','POST','PUT','DELETE','OPTIONS']));
    header('Access-Control-Allow-Headers: ' . implode(', ', $cors['allowed_headers'] ?? ['Content-Type','Accept']));
    header('Access-Control-Max-Age: ' . (int) ($cors['max_age'] ?? 86400));
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    Response::noContent();
}

// ---- 3. Initialise the database connection ---------------------------------
try {
    Database::init($config);
    Database::pdo();
} catch (\Throwable $e) {
    if (($config['environment'] ?? '') === 'development') {
        Response::error('Database connection failed: ' . $e->getMessage(), 500);
    }
    Response::error('Database connection failed.', 500);
}

// ---- 4. Wire up routes ------------------------------------------------------
$router = new Router();

$router->add('GET',    '/api/health',          function () use ($config) { Response::json(['status' => 'ok', 'app' => $config['app_name'], 'method' => 'WSM', 'time' => gmdate('c')]); });

$router->add('GET',    '/api/dashboard',       [DashboardController::class, 'index']);

$router->add('GET',    '/api/students',        [StudentsController::class, 'index']);
$router->add('POST',   '/api/students',        [StudentsController::class, 'store']);
$router->add('GET',    '/api/students/:id',    [StudentsController::class, 'show']);
$router->add('PUT',    '/api/students/:id',    [StudentsController::class, 'update']);
$router->add('DELETE', '/api/students/:id',    [StudentsController::class, 'destroy']);

$router->add('GET',    '/api/specializations',         [SpecializationsController::class, 'index']);
$router->add('POST',   '/api/specializations',         [SpecializationsController::class, 'store']);
$router->add('GET',    '/api/specializations/:id',     [SpecializationsController::class, 'show']);
$router->add('PUT',    '/api/specializations/:id',     [SpecializationsController::class, 'update']);
$router->add('DELETE', '/api/specializations/:id',     [SpecializationsController::class, 'destroy']);

$router->add('GET',    '/api/criteria',               [CriteriaController::class, 'index']);
$router->add('PUT',    '/api/criteria/weights',       [CriteriaController::class, 'updateWeights']);

$router->add('GET',    '/api/evaluations',            [EvaluationsController::class, 'index']);
$router->add('POST',   '/api/evaluations',            [EvaluationsController::class, 'store']);
$router->add('GET',    '/api/evaluations/:id',        [EvaluationsController::class, 'show']);
$router->add('PUT',    '/api/evaluations/:id',        [EvaluationsController::class, 'update']);
$router->add('DELETE', '/api/evaluations/:id',        [EvaluationsController::class, 'destroy']);

$router->add('GET',    '/api/results',                [ResultsController::class, 'show']);
$router->add('POST',   '/api/results/calculate',      [ResultsController::class, 'calculate']);

// Root → tiny landing payload so curl/visitors get useful info instead of 404.
$router->add('GET',    '/', function () use ($config) {
    Response::json([
        'name'    => $config['app_name'],
        'org'     => $config['organization'],
        'method'  => 'WSM',
        'docs'    => '/api/health',
        'endpoints' => [
            'GET    /api/health',
            'GET    /api/dashboard',
            'GET    /api/students',
            'POST   /api/students',
            'GET    /api/students/:id',
            'PUT    /api/students/:id',
            'DELETE /api/students/:id',
            'GET    /api/specializations',
            'POST   /api/specializations',
            'GET    /api/specializations/:id',
            'PUT    /api/specializations/:id',
            'DELETE /api/specializations/:id',
            'GET    /api/criteria',
            'PUT    /api/criteria/weights',
            'GET    /api/evaluations',
            'POST   /api/evaluations',
            'GET    /api/evaluations/:id',
            'PUT    /api/evaluations/:id',
            'DELETE /api/evaluations/:id',
            'GET    /api/results?evaluation_id=E-1001',
            'POST   /api/results/calculate',
        ],
    ]);
});

// ---- 5. Dispatch ------------------------------------------------------------
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$prefixes = array_values(array_unique(array_filter([
    $scriptDir,
    str_ends_with($scriptDir, '/public') ? substr($scriptDir, 0, -7) : '',
])));
foreach ($prefixes as $prefix) {
    if ($prefix !== '' && $prefix !== '/' && strpos($path, $prefix) === 0) {
        $path = substr($path, strlen($prefix)) ?: '/';
        break;
    }
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$router->dispatch($method, $path);
