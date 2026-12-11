<?php
declare(strict_types=1);
// Database access (Supabase PostgreSQL via PDO). Shared by the web API and the background worker.
$GLOBALS['config'] = $GLOBALS['config'] ?? require __DIR__ . '/../config/config.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $d = $GLOBALS['config']['db'];
    $dsn = "pgsql:host={$d['host']};port={$d['port']};dbname={$d['name']};sslmode={$d['sslmode']}";
    $pdo = new PDO($dsn, $d['user'], $d['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true, // compatible with both Supabase pooler modes
    ]);
    return $pdo;
}
/** Run a query, return the statement. */
function qx(string $sql, array $params = []): PDOStatement { $s = db()->prepare($sql); $s->execute($params); return $s; }
/** All rows. */
function qa(string $sql, array $params = []): array { return qx($sql, $params)->fetchAll(); }
/** One row or null. */
function q1(string $sql, array $params = []): ?array { $r = qx($sql, $params)->fetch(); return $r === false ? null : $r; }
/** First column of first row. */
function qv(string $sql, array $params = []) { $v = qx($sql, $params)->fetchColumn(); return $v === false ? null : $v; }
