<?php
declare(strict_types=1);
// Background job queue stored in PostgreSQL (jobs table). Processed by bin/worker.php or POST /jobs/run.

function enqueueJob(string $type, array $payload, ?int $userId): int {
    return (int)qv('INSERT INTO jobs(type,payload,requested_by) VALUES(?,?::jsonb,?) RETURNING id', [$type, json_encode($payload), $userId]);
}
/** Atomically claims the oldest queued job (safe with several workers thanks to SKIP LOCKED). */
function claimJob(): ?array {
    return q1("UPDATE jobs SET status='running', started_at=now(), attempts=attempts+1
        WHERE id=(SELECT id FROM jobs WHERE status='queued' ORDER BY id FOR UPDATE SKIP LOCKED LIMIT 1) RETURNING *");
}
function csvSafe($v) { return is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; } // neutralise spreadsheet formula injection

function buildExamReportCsv(int $examId): string {
    $e = q1('SELECT e.*, c.code AS course_code FROM exams e LEFT JOIN courses c ON c.id=e.course_id WHERE e.id=?', [$examId]);
    if (!$e) throw new RuntimeException('Exam no longer exists');
    $out = fopen('php://temp', 'w+');
    fputcsv($out, ['Exam', csvSafe($e['title']), 'Course', $e['course_code'] ?? '', 'Total marks', $e['total_marks'], 'Pass mark %', $e['passing_percent']]);
    fputcsv($out, ['Student', 'Email', 'Status', 'Score', 'Percent', 'Passed', 'Submitted at']);
    foreach (qa("SELECT u.name,u.email,s.status,s.score,s.submitted_at FROM submissions s JOIN users u ON u.id=s.student_id WHERE s.exam_id=? AND s.status<>'in_progress' ORDER BY u.name", [$examId]) as $r) {
        $pct = $r['score'] !== null ? percentScore((float)$r['score'], (float)$e['total_marks']) : '';
        fputcsv($out, [csvSafe($r['name']), csvSafe($r['email']), $r['status'], $r['score'], $pct, $pct === '' ? '' : (hasPassed((float)$pct, (int)$e['passing_percent']) ? 'yes' : 'no'), $r['submitted_at']]);
    }
    rewind($out); $csv = (string)stream_get_contents($out); fclose($out);
    return $csv;
}
function runJob(array $job): void {
    try {
        $payload = json_decode((string)$job['payload'], true) ?: [];
        if ($job['type'] === 'exam_report') {
            $csv = buildExamReportCsv((int)($payload['exam_id'] ?? 0));
            qx("UPDATE jobs SET status='done', result_text=?, finished_at=now() WHERE id=?", [$csv, $job['id']]);
            notify($job['requested_by'] !== null ? (int)$job['requested_by'] : null, 'Report ready', 'Your exam report #' . $job['id'] . ' is ready to download.', 'report');
        } else throw new RuntimeException('Unknown job type ' . $job['type']);
    } catch (Throwable $e) {
        error_log((string)$e);
        qx("UPDATE jobs SET status='failed', error=?, finished_at=now() WHERE id=?", [mb_substr($e->getMessage(), 0, 500), $job['id']]);
    }
}
function processQueue(int $max = 10): int {
    $n = 0; while ($n < $max && ($job = claimJob())) { runJob($job); $n++; } return $n;
}
