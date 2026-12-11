<?php
declare(strict_types=1);

// Supabase (PostgreSQL) connection.
// Option 1: set a single DATABASE_URL  (postgresql://USER:PASS@HOST:5432/postgres)
// Option 2: set DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS separately.
$db = [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '5432',
    'name' => getenv('DB_NAME') ?: 'postgres',
    'user' => getenv('DB_USER') ?: 'postgres',
    'pass' => getenv('DB_PASS') ?: '',
    'sslmode' => getenv('DB_SSLMODE') ?: 'require', // Supabase requires SSL; use "disable" only for a local Postgres
];
if ($url = getenv('DATABASE_URL')) {
    $p = parse_url($url);
    if ($p !== false && isset($p['host'])) {
        $db['host'] = $p['host'];
        $db['port'] = (string)($p['port'] ?? 5432);
        $db['name'] = ltrim($p['path'] ?? '/postgres', '/') ?: 'postgres';
        $db['user'] = rawurldecode($p['user'] ?? $db['user']);
        $db['pass'] = rawurldecode($p['pass'] ?? '');
    }
}

return [
    'db' => $db,
    'session_name' => 'EXAMORA_SESSION',
    'allowed_origins' => array_filter(array_map('trim', explode(',', getenv('CORS_ORIGINS') ?: ''))),
];
