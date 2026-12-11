<?php
declare(strict_types=1);

function h_job_report(): never {
    $u = requireRole(['admin', 'staff']); $examId = (int)(requestData()['exam_id'] ?? 0); editableExam($u, $examId);
    rateLimit('job', 20, 3600);
    $id = enqueueJob('exam_report', ['exam_id' => $examId], (int)$u['id']);
    jsonResponse(['message' => 'Report queued', 'job' => ['id' => $id, 'status' => 'queued']], 202);
}
function ownedJob(array $u, int $id): array {
    $j = q1('SELECT id,type,payload,status,error,attempts,requested_by,created_at,started_at,finished_at,(result_text IS NOT NULL) AS has_result FROM jobs WHERE id=?', [$id]);
    if (!$j || ($u['role'] !== 'admin' && (int)$j['requested_by'] !== (int)$u['id'])) fail('Job not found', 404);
    $j['payload'] = json_decode((string)$j['payload'], true); $j['has_result'] = (bool)$j['has_result'];
    return $j;
}
function h_jobs_list(): never {
    $u = requireRole(['admin', 'staff']); [$page, $per, $off] = pageParams(10);
    $w = $u['role'] === 'admin' ? 'TRUE' : 'requested_by=?'; $p = $u['role'] === 'admin' ? [] : [$u['id']];
    $total = (int)qv("SELECT COUNT(*) FROM jobs WHERE $w", $p);
    $rows = qa("SELECT id,type,payload,status,error,created_at,finished_at,(result_text IS NOT NULL) AS has_result FROM jobs WHERE $w ORDER BY id DESC LIMIT $per OFFSET $off", $p);
    foreach ($rows as &$r) { $r['payload'] = json_decode((string)$r['payload'], true); $r['has_result'] = (bool)$r['has_result']; }
    pageResponse($rows, $total, $page, $per);
}
function h_job_get(string $id): never { jsonResponse(['job' => ownedJob(requireRole(['admin', 'staff']), (int)$id)]); }
function h_job_download(string $id): never {
    $u = requireRole(['admin', 'staff']); $j = ownedJob($u, (int)$id);
    if ($j['status'] !== 'done') fail('Report is not ready yet', 409);
    $csv = (string)qv('SELECT result_text FROM jobs WHERE id=?', [$j['id']]);
    header_remove('Content-Type'); header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="examora-report-' . $j['id'] . '.csv"');
    echo $csv; exit;
}
/** Admin helper for hosts without a separate worker process: run the queue once, right now. */
function h_jobs_run(): never {
    requireRole(['admin']);
    jsonResponse(['jobs_processed' => processQueue(), 'attempts_auto_submitted' => autoSubmitOverdue()]);
}
