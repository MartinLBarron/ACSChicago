<?php
declare(strict_types=1);

const ANALYTICS_PAGES = [
    'dashboard' => 'Dashboard', 'model' => 'Model', 'data' => 'About the data',
    'about' => 'About the project'
];

function analytics_directory(): string {
    $root = realpath($_SERVER['DOCUMENT_ROOT']);
    $dir = realpath(getenv('CHICAGO_RENT_PRIVATE_DIR') ?: dirname($root) . '/chicago-rent-private');
    if (!$root || !$dir) throw new RuntimeException('Cannot resolve the public or private analytics directory');
    if ($dir === $root || str_starts_with($dir, rtrim($root, '/') . '/')) {
        throw new RuntimeException('Analytics directory must be outside the public web root');
    }
    return $dir;
}
function analytics_config(): array {
    $raw = @file_get_contents(analytics_directory() . '/config.json');
    if ($raw === false) throw new RuntimeException('Cannot read private config.json');
    $config = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    foreach (['username', 'password_hash', 'visitor_key'] as $field) {
        if (!is_string($config[$field] ?? null) || $config[$field] === '') {
            throw new RuntimeException('Missing or invalid configuration field: ' . $field);
        }
    }
    return $config;
}
function analytics_db(): PDO {
    $db = new PDO('sqlite:' . analytics_directory() . '/visits.sqlite', null, null,
                  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA busy_timeout = 5000');
    $db->exec('CREATE TABLE IF NOT EXISTS visits (
        day TEXT NOT NULL, page TEXT NOT NULL, visitor TEXT NOT NULL, views INTEGER NOT NULL,
        PRIMARY KEY (day, page, visitor)
    ) WITHOUT ROWID');
    return $db;
}
function analytics_unavailable(Throwable $error): void {
    error_log('Chicago Rent analytics: ' . $error->getMessage());
    http_response_code(503);
    header('Cache-Control: no-store');
    exit('Site statistics are temporarily unavailable.');
}
