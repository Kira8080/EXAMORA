<?php
declare(strict_types=1);
const GRACE_SECONDS = 30;

/** Grades an in-progress submission exactly once (row lock). Essay answers wait for manual grading. Returns a summary or null. */
function gradeSubmission(int $subId): ?array {
    db()->beginTransaction();
    try {
        $s = q1("SELECT s.id,s.exam_id,s.student_id,s.status,e.total_marks,e.passing_percent,e.title,e.created_by FROM submissions s JOIN exams e ON e.id=s.exam_id WHERE s.id=? FOR UPDATE OF s", [$subId]);
        if (!$s || $s['status'] !== 'in_progress') { db()->rollBack(); return null; }
        $given = [];
        foreach (qa('SELECT question_id,answer_text FROM answers WHERE submission_id=?', [$subId]) as $a) $given[$a['question_id']] = $a['answer_text'];
        $score = 0.0; $pending = 0;
        foreach (qa('SELECT * FROM questions WHERE exam_id=?', [$s['exam_id']]) as $q) {
            $ans = $given[$q['id']] ?? null;
            if (isManualType($q) && trim((string)$ans) !== '') { $pending++; $ok = null; $m = null; }   // waits for the instructor
            else { [$ok, $m] = gradeAnswer($q, $ans); $score += $m; }
            qx('INSERT INTO answers(submission_id,question_id,answer_text,is_correct,awarded_marks) VALUES(?,?,?,?,?)
                ON CONFLICT (submission_id,question_id) DO UPDATE SET is_correct=EXCLUDED.is_correct, awarded_marks=EXCLUDED.awarded_marks',
                [$subId, $q['id'], $ans, $ok === null ? null : ($ok ? '1' : '0'), $m]);
        }
        $who = (string)qv('SELECT name FROM users WHERE id=?', [$s['student_id']]);
        if ($pending) {
            qx("UPDATE submissions SET status='submitted', submitted_at=now(), score=NULL WHERE id=?", [$subId]);
            notify((int)$s['student_id'], 'Submitted', "{$s['title']}: your answers are saved and waiting for manual grading.", 'result');
            notify((int)$s['created_by'], 'Needs grading', "$who submitted {$s['title']} — $pending essay answer(s) to grade", 'submission');
            db()->commit();
            return ['score' => null, 'total_marks' => (float)$s['total_marks'], 'percent' => null, 'passed' => null, 'pending_manual' => true];
        }
        qx("UPDATE submissions SET status='graded', submitted_at=now(), score=? WHERE id=?", [$score, $subId]);
        $pct = percentScore($score, (float)$s['total_marks']); $passed = hasPassed($pct, (int)$s['passing_percent']);
        notify((int)$s['student_id'], 'Result ready', "{$s['title']}: " . rtrim(rtrim(number_format($score, 2, '.', ''), '0'), '.') . '/' . rtrim(rtrim((string)$s['total_marks'], '0'), '.') . " ($pct%)", 'result');
        notify((int)$s['created_by'], 'New submission', "$who submitted {$s['title']} ($pct%)", 'submission');
        db()->commit();
        return ['score' => $score, 'total_marks' => (float)$s['total_marks'], 'percent' => $pct, 'passed' => $passed, 'pending_manual' => false];
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
}
/** Auto-submits attempts whose deadline (+grace) passed. Used by the worker and as a safety net on access. */
function autoSubmitOverdue(): int {
    $n = 0;
    foreach (qa("SELECT id FROM submissions WHERE status='in_progress' AND deadline_at < now() - (? * interval '1 second')", [GRACE_SECONDS]) as $r) if (gradeSubmission((int)$r['id'])) $n++;
    return $n;
}

function ownedSubmission(array $u, int $id, bool $mustOwn): array {
    $s = q1('SELECT s.*, e.title, e.total_marks, e.passing_percent, e.duration_minutes, e.shuffle_questions, e.created_by, e.course_id FROM submissions s JOIN exams e ON e.id=s.exam_id WHERE s.id=?', [$id]);
    if (!$s) fail('Attempt not found', 404);
    $own = (int)$s['student_id'] === (int)$u['id'];
    if ($mustOwn ? !$own : !($own || canEditExam($u, $s))) fail('Attempt not found', 404);
    return $s;
}
function attemptPayload(array $s, bool $reveal): array {
    $answers = []; foreach (qa('SELECT question_id,answer_text,is_correct,awarded_marks,feedback FROM answers WHERE submission_id=?', [$s['id']]) as $a) $answers[(int)$a['question_id']] = $a;
    $questions = [];
    $all = orderQuestions(qa('SELECT * FROM questions WHERE exam_id=? ORDER BY position,id', [$s['exam_id']]), (bool)$s['shuffle_questions'], (int)$s['id']);
    foreach ($all as $q) {
        $row = questionRow($q, $reveal); $a = $answers[(int)$q['id']] ?? null;
        $row['answer'] = $a['answer_text'] ?? null;
        if ($reveal) { $row['is_correct'] = $a && $a['is_correct'] !== null ? (bool)$a['is_correct'] : null; $row['awarded_marks'] = $a && $a['awarded_marks'] !== null ? (float)$a['awarded_marks'] : null; $row['feedback'] = $a['feedback'] ?? null; }
        $questions[] = $row;
    }
    $pct = $s['score'] !== null ? percentScore((float)$s['score'], (float)$s['total_marks']) : null;
    return ['id' => (int)$s['id'], 'exam_id' => (int)$s['exam_id'], 'exam_title' => $s['title'], 'status' => $s['status'], 'started_at' => $s['started_at'], 'deadline_at' => $s['deadline_at'], 'submitted_at' => $s['submitted_at'],
        'score' => $s['score'] !== null ? (float)$s['score'] : null, 'total_marks' => (float)$s['total_marks'], 'percent' => $pct, 'passed' => $pct !== null ? hasPassed($pct, (int)$s['passing_percent']) : null,
        'pending_manual' => $s['status'] === 'submitted', 'server_time' => gmdate('c'), 'questions' => $questions];
}

function h_attempt_start(string $examId): never {
    $u = requireRole(['student']); $e = visibleExam($u, (int)$examId); if (!$e) fail('Exam not found', 404);
    if ($e['exam_date'] !== null && strtotime((string)$e['exam_date']) > time()) fail('This exam is not open yet', 403);
    if (!(int)qv('SELECT COUNT(*) FROM questions WHERE exam_id=?', [$e['id']])) fail('This exam has no questions', 409);
    $s = q1('SELECT * FROM submissions WHERE exam_id=? AND student_id=?', [$e['id'], $u['id']]);
    if (!$s) {
        try { $id = (int)qv("INSERT INTO submissions(exam_id,student_id,deadline_at) VALUES(?,?,now() + (? * interval '1 minute')) RETURNING id", [$e['id'], $u['id'], $e['duration_minutes']]); }
        catch (PDOException $ex) { if (($ex->errorInfo[0] ?? '') === '23505') fail('Attempt already exists', 409); throw $ex; }
        $s = q1('SELECT * FROM submissions WHERE id=?', [$id]);
    }
    if ($s['status'] === 'in_progress' && strtotime((string)$s['deadline_at']) + GRACE_SECONDS < time()) { gradeSubmission((int)$s['id']); $s['status'] = 'graded'; }
    if ($s['status'] !== 'in_progress') fail('You have already submitted this exam', 409);
    $full = ownedSubmission($u, (int)$s['id'], true);
    jsonResponse(['attempt' => attemptPayload($full, false)]);
}
function h_attempt_get(string $id): never {
    $u = requireAuth(); $s = ownedSubmission($u, (int)$id, $u['role'] === 'student');
    if ($s['status'] === 'in_progress' && strtotime((string)$s['deadline_at']) + GRACE_SECONDS < time()) { gradeSubmission((int)$s['id']); $s = ownedSubmission($u, (int)$id, $u['role'] === 'student'); }
    $reveal = $s['status'] !== 'in_progress' || $u['role'] !== 'student';
    jsonResponse(['attempt' => attemptPayload($s, $reveal)]);
}
function h_attempt_save(string $id): never {
    $u = requireRole(['student']); $s = ownedSubmission($u, (int)$id, true);
    if ($s['status'] !== 'in_progress') fail('This attempt is already submitted', 409);
    if (strtotime((string)$s['deadline_at']) + GRACE_SECONDS < time()) { gradeSubmission((int)$s['id']); fail('Time is up — your attempt was submitted automatically', 409); }
    $answers = (array)(requestData()['answers'] ?? []);
    $valid = array_column(qa('SELECT id FROM questions WHERE exam_id=?', [$s['exam_id']]), 'id');
    $saved = 0;
    foreach ($answers as $qid => $text) {
        if (!in_array((int)$qid, array_map('intval', $valid), true)) continue;
        qx('INSERT INTO answers(submission_id,question_id,answer_text) VALUES(?,?,?) ON CONFLICT (submission_id,question_id) DO UPDATE SET answer_text=EXCLUDED.answer_text',
            [$s['id'], (int)$qid, $text === null ? null : mb_substr((string)$text, 0, 2000)]); $saved++;
    }
    jsonResponse(['saved' => $saved, 'server_time' => gmdate('c')]);
}
function h_attempt_submit(string $id): never {
    $u = requireRole(['student']); $s = ownedSubmission($u, (int)$id, true);
    if ($s['status'] !== 'in_progress') fail('This attempt is already submitted', 409);
    $d = requestData();
    if (isset($d['answers']) && strtotime((string)$s['deadline_at']) + GRACE_SECONDS >= time()) { foreach ((array)$d['answers'] as $qid => $text) qx('INSERT INTO answers(submission_id,question_id,answer_text) SELECT ?,id,? FROM questions WHERE id=? AND exam_id=? ON CONFLICT (submission_id,question_id) DO UPDATE SET answer_text=EXCLUDED.answer_text', [$s['id'], $text === null ? null : mb_substr((string)$text, 0, 2000), (int)$qid, $s['exam_id']]); }
    $r = gradeSubmission((int)$s['id']); if (!$r) fail('This attempt is already submitted', 409);
    jsonResponse(['message' => 'Submitted', 'result' => $r]);
}
function h_attempts_mine(): never {
    $u = requireRole(['student']); [$page, $per, $off] = pageParams(10);
    $total = (int)qv('SELECT COUNT(*) FROM submissions WHERE student_id=?', [$u['id']]);
    $rows = qa("SELECT s.id,s.exam_id,e.title AS exam_title,c.code AS course_code,s.status,s.score,e.total_marks,e.passing_percent,s.started_at,s.submitted_at,
        CASE WHEN e.total_marks>0 AND s.score IS NOT NULL THEN ROUND(s.score/e.total_marks*100,1) END AS percent
        FROM submissions s JOIN exams e ON e.id=s.exam_id LEFT JOIN courses c ON c.id=e.course_id WHERE s.student_id=? ORDER BY s.started_at DESC LIMIT $per OFFSET $off", [$u['id']]);
    foreach ($rows as &$r) $r['passed'] = $r['percent'] !== null ? hasPassed((float)$r['percent'], (int)$r['passing_percent']) : null;
    pageResponse($rows, $total, $page, $per);
}

/** Instructor grades essay answers: marks {questionId: n}, feedback {questionId: text}. Finalises the attempt when nothing is pending. */
function h_attempt_grade(string $id): never {
    $u = requireRole(['admin', 'staff']); $sub = ownedSubmission($u, (int)$id, false);
    if (!in_array($sub['status'], ['submitted', 'graded'], true)) fail('This attempt has not been submitted yet', 409);
    $d = requestData(); $marks = (array)($d['marks'] ?? []); $fb = (array)($d['feedback'] ?? []);
    if (!$marks && !$fb) fail('Nothing to grade', 422);
    db()->beginTransaction();
    try {
        qv('SELECT id FROM submissions WHERE id=? FOR UPDATE', [$sub['id']]);
        foreach ($marks + array_fill_keys(array_keys($fb), null) as $qid => $m) {
            $q = q1("SELECT id,marks FROM questions WHERE id=? AND exam_id=? AND question_type='essay'", [(int)$qid, $sub['exam_id']]);
            if (!$q) { db()->rollBack(); fail('Only essay questions of this exam can be graded manually', 422); }
            if (isset($marks[$qid])) {
                if (!is_numeric($marks[$qid]) || (float)$marks[$qid] < 0 || (float)$marks[$qid] > (float)$q['marks']) { db()->rollBack(); fail("Marks must be between 0 and {$q['marks']}", 422); }
                qx('UPDATE answers SET awarded_marks=?, is_correct=? WHERE submission_id=? AND question_id=?', [(float)$marks[$qid], (float)$marks[$qid] >= (float)$q['marks'] ? '1' : '0', $sub['id'], $q['id']]);
            }
            if (isset($fb[$qid])) qx('UPDATE answers SET feedback=? WHERE submission_id=? AND question_id=?', [cleanText((string)$fb[$qid], 1000) ?: null, $sub['id'], $q['id']]);
        }
        $pending = (int)qv("SELECT COUNT(*) FROM answers a JOIN questions q ON q.id=a.question_id WHERE a.submission_id=? AND q.question_type='essay' AND a.is_correct IS NULL AND a.awarded_marks IS NULL", [$sub['id']]);
        $result = ['pending' => $pending, 'status' => $sub['status']];
        if ($pending === 0) {
            $score = (float)qv('SELECT COALESCE(SUM(awarded_marks),0) FROM answers WHERE submission_id=?', [$sub['id']]);
            qx("UPDATE submissions SET status='graded', score=? WHERE id=?", [$score, $sub['id']]);
            $pct = percentScore($score, (float)$sub['total_marks']);
            if ($sub['status'] === 'submitted') notify((int)$sub['student_id'], 'Result ready', "{$sub['title']}: graded — " . rtrim(rtrim(number_format($score, 2, '.', ''), '0'), '.') . "/" . rtrim(rtrim((string)$sub['total_marks'], '0'), '.') . " ($pct%)", 'result');
            $result = array_merge($result, ['status' => 'graded', 'score' => $score, 'percent' => $pct, 'passed' => hasPassed($pct, (int)$sub['passing_percent'])]);
        }
        db()->commit();
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
    jsonResponse(['message' => $pending ? 'Grades saved' : 'Attempt fully graded', 'result' => $result]);
}
