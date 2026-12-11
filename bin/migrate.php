<?php
declare(strict_types=1);
// Applies supabase/migrations/*.sql in order and records them in schema_migrations.
//   php bin/migrate.php          apply pending migrations
//   php bin/migrate.php down     roll back the most recently applied migration (supabase/rollbacks/<name>.down.sql)
//   php bin/migrate.php status   list applied / pending
require __DIR__ . '/../api/db.php';
db()->exec("CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(100) PRIMARY KEY, applied_at TIMESTAMPTZ NOT NULL DEFAULT now())");
db()->exec("ALTER TABLE schema_migrations ENABLE ROW LEVEL SECURITY");
$files = glob(__DIR__ . '/../supabase/migrations/*.sql'); sort($files);
$done = array_column(qa('SELECT version FROM schema_migrations ORDER BY version'), 'version');
$cmd = $argv[1] ?? 'up';

if ($cmd === 'status') { foreach ($files as $f) echo (in_array(basename($f), $done, true) ? 'applied  ' : 'pending  ') . basename($f) . "\n"; exit(0); }

if ($cmd === 'down') {
    $last = end($done);
    if (!$last) { echo "Nothing to roll back.\n"; exit(0); }
    $down = __DIR__ . '/../supabase/rollbacks/' . preg_replace('/\.sql$/', '.down.sql', $last);
    if (!is_file($down)) { fwrite(STDERR, "No rollback script for $last\n"); exit(1); }
    db()->beginTransaction();
    try { db()->exec((string)file_get_contents($down)); qx('DELETE FROM schema_migrations WHERE version=?', [$last]); db()->commit(); echo "rolled back $last\n"; }
    catch (Throwable $e) { db()->rollBack(); fwrite(STDERR, "FAILED rollback $last: {$e->getMessage()}\n"); exit(1); }
    exit(0);
}

$n = 0;
foreach ($files as $f) {
    $v = basename($f);
    if (in_array($v, $done, true)) { echo "skip   $v\n"; continue; }
    db()->beginTransaction();
    try {
        db()->exec((string)file_get_contents($f));
        qx('INSERT INTO schema_migrations(version) VALUES(?)', [$v]);
        db()->commit(); echo "applied $v\n"; $n++;
    } catch (Throwable $e) { db()->rollBack(); fwrite(STDERR, "FAILED $v: {$e->getMessage()}\n"); exit(1); }
}
echo "Done. $n migration(s) applied.\n";
