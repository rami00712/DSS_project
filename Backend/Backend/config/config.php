<?php
/**
 * Backend configuration.
 *
 * Copy to `config.php` and adjust the database credentials.
 * The rest of the API uses the constants defined here.
 */

return [
    // Application ------------------------------------------------------------
    'app_name'        => 'DSS — Specialization Decision Support System',
    'organization'    => 'University of Guelma · 3rd Year ISIL',
    'environment'     => getenv('APP_ENV') ?: 'production', // 'development' shows errors

    // Database ----------------------------------------------------------------
    'database' => [
        'driver'    => 'mysql',                 // 'mysql' or 'sqlite'
        'host'      => getenv('DB_HOST') ?: '127.0.0.1',
        'port'      => (int) (getenv('DB_PORT') ?: 3306),
        'database'  => getenv('DB_NAME') ?: 'dss',
        'username'  => getenv('DB_USER') ?: 'root',
        'password'  => getenv('DB_PASS') ?: '',
        'charset'   => 'utf8mb4',
        // For SQLite only — file path inside the project
        'sqlite_path' => __DIR__ . '/../database/dss.sqlite',
    ],

    // HTTP --------------------------------------------------------------------
    // Comma-separated list of origins allowed to call this API.
    // Use '*' to allow any origin (only safe for development / fully public APIs).
    'cors' => [
        'allowed_origins' => array_values(array_filter(array_map(
            'trim',
            explode(',', getenv('CORS_ALLOWED_ORIGINS') ?: 'http://localhost,http://127.0.0.1,http://localhost:80,http://127.0.0.1:80,http://localhost:5500,http://127.0.0.1:5500,http://localhost:8080,http://127.0.0.1:8080')
        ))),
        'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],
        'allowed_headers' => ['Content-Type', 'Accept', 'Authorization', 'X-Requested-With'],
        'max_age'         => 86400,
    ],

    // Domain rules ------------------------------------------------------------
    'rules' => [
        'score_min'       => 1,
        'score_max'       => 10,
        'weight_tolerance' => 0.0005,   // allowed drift from sum(weights) == 1
        'average_min'     => 0,
        'average_max'     => 20,
        // The four official alternatives can never be deleted.
        'predefined_specs' => ['P1', 'P2', 'P3', 'P4'],
        // Canonical reset values; keep aligned with database/schema.sql.
        'default_weights' => [
            'C1' => 0.2000,
            'C2' => 0.1500,
            'C3' => 0.2000,
            'C4' => 0.2000,
            'C5' => 0.1000,
            'C6' => 0.1500,
        ],
    ],
];
