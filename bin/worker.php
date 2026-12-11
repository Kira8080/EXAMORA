<?php
declare(strict_types=1);
// Background worker: processes queued jobs and auto-submits overdue exam attempts.
// Usage: php bin/worker.php          (loop forever)   |   php bin/worker.php --once
require __DIR__ . '/../api/db.php';
require __DIR__ . '/../api/helpers.php';
require __DIR__ . '/../api/lib/quiz.php';
require __DIR__ . '/../api/lib/jobs.php';
require __DIR__ . '/../api/handlers/attempts.php';

$once = in_array('--once', $argv, true); $lastSweep = 0;
do {
    try {
        $n = processQueue();
        if (time() - $lastSweep >= 30) { $s = autoSubmitOverdue(); $lastSweep = time(); if ($s) echo date('c') . " auto-submitted $s overdue attempt(s)\n"; }
        if ($n) echo date('c') . " processed $n job(s)\n";
    } catch (Throwable $e) { fwrite(STDERR, date('c') . ' worker error: ' . $e->getMessage() . "\n"); sleep(5); }
    if (!$once) sleep(3);
} while (!$once);
