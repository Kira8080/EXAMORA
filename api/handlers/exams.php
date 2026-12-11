<?php
declare(strict_types=1);

/** Exam row the user may see, or null. Students: published + enrolled. Staff: own. Admin: all. */
function visibleExam(array $u, int $id): ?array {
    $e = q1('SELECT e.*, c.code AS course_code, c.title AS course_title FROM exams e LEFT JOIN courses c ON c.id=e.course_id WHERE e.id=?', [$id]);
    if (!$e) return null;
    if ($u['role'] === 'admin') return $e;
    if ($u['role'] === 'staff') return canEditExam($u, $e) ? $e : null;
    if ($e['status'] !== 'published') return null;
    if ($e['course_id'] !== null && !qv("SELECT 1 FROM enrollments WHERE student_id=? AND course_id=? AND status='approved'", [$u['id'], $e['course_id']])) return null;
    return $e;
}
function editableExam(array $u, int $id): array {
    $e = q1('SELECT * FROM exams WHERE id=?', [$id]);
    if (!$e || !canEditExam($u, $e)) fail('Exam not found or not permitted', 404);
    return $e;
}
function recomputeMarks(int $examId): void { qx('UPDATE exams SET total_marks=COALESCE((SELECT SUM(marks) FROM questions WHERE exam_id=?),0) WHERE id=?', [$examId, $examId]); }
function questionRow(array $q, bool $withAnswer): array {
    $out = ['id' => (int)$q['id'], 'question_type' => $q['question_type'], 'prompt' => $q['prompt'], 'options' => $q['options_json'] ? json_decode($q['options_json'], true) : null, 'marks' => (float)$q['marks'], 'position' => (int)$q['position']];
    if ($withAnswer) $out['correct_answer'] = $q['correct_answer'];
    return $out;
}
function resolveCourseId(array $u, string $code): ?int {
    if ($code === '') return null;
    $c = q1('SELECT id,owner_id FROM courses WHERE code=?', [$code]);
    if (!$c) fail('Unknown course code', 422);
    if ($u['role'] === 'staff' && (int)$c['owner_id'] !== (int)$u['id']) fail('You can only use your own courses', 403);
    return (int)$c['id'];
}
function insertQuestion(int $examId, array $q): int {
    $pos = (int)qv('SELECT COALESCE(MAX(position),0)+1 FROM questions WHERE exam_id=?', [$examId]);
    return (int)qv('INSERT INTO questions(exam_id,question_type,prompt,options_json,correct_answer,marks,position) VALUES(?,?,?,?,?,?,?) RETURNING id',
        [$examId, $q['question_type'], $q['prompt'], $q['options'] === null ? null : json_encode($q['options'], JSON_UNESCAPED_UNICODE), $q['correct_answer'], $q['marks'], $pos]);
}
function notifyExamPublished(array $e): void {
    $body = $e['title'] . ($e['exam_date'] ? ' — ' . substr((string)$e['exam_date'], 0, 16) : '');
    if ($e['course_id']) qx("INSERT INTO notifications(user_id,title,body,type) SELECT student_id,'New exam published',?,'exam' FROM enrollments WHERE course_id=? AND status='approved'", [cleanText($body, 500), $e['course_id']]);
    else qx("INSERT INTO notifications(user_id,title,body,type) SELECT id,'New exam published',?,'exam' FROM users WHERE role='student' AND status='active'", [cleanText($body, 500)]);
}

function h_exams_list(): never {
    $u = requireAuth(); [$page, $per, $off] = pageParams(10);
    $sel = ''; $selP = []; $where = []; $p = [];
    if ($u['role'] === 'student') {
        $sel = ",(SELECT s.status FROM submissions s WHERE s.exam_id=e.id AND s.student_id=?) AS my_status,(SELECT s.score FROM submissions s WHERE s.exam_id=e.id AND s.student_id=?) AS my_score"; $selP = [$u['id'], $u['id']];
        $where[] = "e.status='published'"; $where[] = '(e.course_id IS NULL OR e.course_id IN (SELECT course_id FROM enrollments WHERE student_id=? AND status=\'approved\'))'; $p[] = $u['id'];
    } elseif ($u['role'] === 'staff') { $where[] = 'e.created_by=?'; $p[] = $u['id']; }
    $status = (string)($_GET['status'] ?? '');
    if ($u['role'] !== 'student' && in_array($status, ['draft', 'published', 'closed'], true)) { $where[] = 'e.status=?'; $p[] = $status; }
    if (($_GET['course'] ?? '') !== '') { $where[] = 'c.code=?'; $p[] = cleanText((string)$_GET['course'], 30); }
    if (($_GET['q'] ?? '') !== '') { $where[] = 'e.title ILIKE ?'; $p[] = likePattern((string)$_GET['q']); }
    $order = ['recent' => 'e.created_at DESC', 'name' => 'e.title ASC', 'date' => 'e.exam_date DESC NULLS LAST'][(string)($_GET['sort'] ?? 'recent')] ?? 'e.created_at DESC';
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $total = (int)qv("SELECT COUNT(*) FROM exams e LEFT JOIN courses c ON c.id=e.course_id $w", $p);
    $rows = qa("SELECT e.id,e.title,e.exam_date,e.duration_minutes,e.status,e.total_marks,e.passing_percent,e.created_at,c.code AS course_code,c.title AS course_title,
        (SELECT COUNT(*) FROM questions q WHERE q.exam_id=e.id) AS question_count,
        (SELECT COUNT(*) FROM submissions s WHERE s.exam_id=e.id AND s.status<>'in_progress') AS submissions_count $sel
        FROM exams e LEFT JOIN courses c ON c.id=e.course_id $w ORDER BY $order, e.id DESC LIMIT $per OFFSET $off", array_merge($selP, $p));
    pageResponse($rows, $total, $page, $per);
}

function h_exam_get(string $id): never {
    $u = requireAuth(); $e = visibleExam($u, (int)$id); if (!$e) fail('Exam not found', 404);
    $staff = $u['role'] !== 'student';
    $e['question_count'] = (int)qv('SELECT COUNT(*) FROM questions WHERE exam_id=?', [$e['id']]);
    if ($staff) {
        $e['questions'] = array_map(fn($q) => questionRow($q, true), qa('SELECT * FROM questions WHERE exam_id=? ORDER BY position,id', [$e['id']]));
        $e['has_submissions'] = (bool)qv('SELECT 1 FROM submissions WHERE exam_id=? LIMIT 1', [$e['id']]);
    } else {
        $e['my_submission'] = q1('SELECT id,status,score,submitted_at,deadline_at FROM submissions WHERE exam_id=? AND student_id=?', [$e['id'], $u['id']]);
    }
    unset($e['created_by']);
    jsonResponse(['exam' => $e]);
}

function h_exam_create(): never {
    $u = requireRole(['admin', 'staff']); $d = requestData();
    [$f, $err] = validateExamFields($d, false); if ($err) fail($err, 422);
    if ($f['status'] === 'closed') fail('A new exam cannot be created closed', 422);
    $courseId = resolveCourseId($u, $f['course_code'] ?? '');
    $questions = [];
    foreach ((array)($d['questions'] ?? []) as $i => $qd) { [$q, $qe] = validateQuestion((array)$qd); if ($qe) fail('Question ' . ($i + 1) . ': ' . $qe, 422); $questions[] = $q; }
    if ($f['status'] === 'published' && !$questions) fail('Add at least one question before publishing', 422);
    db()->beginTransaction();
    try {
        $id = (int)qv('INSERT INTO exams(course_id,created_by,title,exam_date,duration_minutes,status,passing_percent,shuffle_questions) VALUES(?,?,?,?,?,?,?,?) RETURNING id',
            [$courseId, $u['id'], $f['title'], $f['exam_date'], $f['duration_minutes'], $f['status'], $f['passing_percent'], $f['shuffle_questions'] ?? '0']);
        foreach ($questions as $q) insertQuestion($id, $q);
        recomputeMarks($id);
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    if ($f['status'] === 'published') notifyExamPublished(['title' => $f['title'], 'exam_date' => $f['exam_date'], 'course_id' => $courseId]);
    jsonResponse(['message' => 'Exam created', 'id' => $id], 201);
}

function h_exam_update(string $id): never {
    $u = requireRole(['admin', 'staff']); $e = editableExam($u, (int)$id); $d = requestData();
    [$f, $err] = validateExamFields($d, true); if ($err) fail($err, 422);
    $locked = (bool)qv('SELECT 1 FROM submissions WHERE exam_id=? LIMIT 1', [$e['id']]);
    if ($locked && (isset($f['duration_minutes']) || array_key_exists('course_code', $f))) fail('Duration and course cannot change after students have started', 409);
    if (array_key_exists('course_code', $f)) { $f['course_id'] = resolveCourseId($u, $f['course_code']); unset($f['course_code']); }
    if (($f['status'] ?? '') === 'published' && !(int)qv('SELECT COUNT(*) FROM questions WHERE exam_id=?', [$e['id']])) fail('Add at least one question before publishing', 422);
    if (!$f) fail('Nothing to update', 422);
    $sets = []; $p = [];
    foreach ($f as $k => $v) { $sets[] = "$k=?"; $p[] = $v; }
    $p[] = $e['id'];
    qx('UPDATE exams SET ' . implode(',', $sets) . ' WHERE id=?', $p);
    if (($f['status'] ?? '') === 'published' && $e['status'] !== 'published') {
        $fresh = q1('SELECT * FROM exams WHERE id=?', [$e['id']]); notifyExamPublished($fresh);
    }
    jsonResponse(['message' => 'Exam updated']);
}

function h_exam_delete(string $id): never {
    $u = requireRole(['admin', 'staff']); editableExam($u, (int)$id);
    qx('DELETE FROM exams WHERE id=?', [(int)$id]);
    jsonResponse(['message' => 'Exam deleted']);
}

function h_question_create(string $examId): never {
    $u = requireRole(['admin', 'staff']); $e = editableExam($u, (int)$examId);
    if (qv('SELECT 1 FROM submissions WHERE exam_id=? LIMIT 1', [$e['id']])) fail('Questions are locked once students have started', 409);
    [$q, $err] = validateQuestion(requestData()); if ($err) fail($err, 422);
    $qid = insertQuestion((int)$e['id'], $q); recomputeMarks((int)$e['id']);
    jsonResponse(['message' => 'Question added', 'id' => $qid], 201);
}
function editableQuestion(array $u, int $id): array {
    $q = q1('SELECT q.*, e.created_by, e.status AS exam_status FROM questions q JOIN exams e ON e.id=q.exam_id WHERE q.id=?', [$id]);
    if (!$q || !canEditExam($u, $q)) fail('Question not found or not permitted', 404);
    if (qv('SELECT 1 FROM submissions WHERE exam_id=? LIMIT 1', [$q['exam_id']])) fail('Questions are locked once students have started', 409);
    return $q;
}
function h_question_update(string $id): never {
    $u = requireRole(['admin', 'staff']); $old = editableQuestion($u, (int)$id);
    $d = array_merge(['question_type' => $old['question_type'], 'prompt' => $old['prompt'], 'options' => $old['options_json'] ? json_decode($old['options_json'], true) : null, 'correct_answer' => $old['correct_answer'], 'marks' => $old['marks']], requestData());
    [$q, $err] = validateQuestion($d); if ($err) fail($err, 422);
    qx('UPDATE questions SET question_type=?,prompt=?,options_json=?,correct_answer=?,marks=? WHERE id=?',
        [$q['question_type'], $q['prompt'], $q['options'] === null ? null : json_encode($q['options'], JSON_UNESCAPED_UNICODE), $q['correct_answer'], $q['marks'], $old['id']]);
    recomputeMarks((int)$old['exam_id']);
    jsonResponse(['message' => 'Question updated']);
}
function h_question_delete(string $id): never {
    $u = requireRole(['admin', 'staff']); $q = editableQuestion($u, (int)$id);
    if ($q['exam_status'] === 'published' && (int)qv('SELECT COUNT(*) FROM questions WHERE exam_id=?', [$q['exam_id']]) <= 1) fail('Unpublish the exam before deleting its last question', 409);
    qx('DELETE FROM questions WHERE id=?', [$q['id']]); recomputeMarks((int)$q['exam_id']);
    jsonResponse(['message' => 'Question deleted']);
}

function h_exam_results(string $id): never {
    $u = requireRole(['admin', 'staff']); $e = editableExam($u, (int)$id); [$page, $per, $off] = pageParams(10);
    $total = (int)qv("SELECT COUNT(*) FROM submissions WHERE exam_id=? AND status<>'in_progress'", [$e['id']]);
    $pending = (int)qv("SELECT COUNT(*) FROM submissions WHERE exam_id=? AND status='submitted'", [$e['id']]);
    $rows = qa("SELECT s.id,u.name AS student_name,u.email AS student_email,s.status,s.score,s.submitted_at,
        CASE WHEN ?::numeric>0 THEN ROUND(s.score/?::numeric*100,1) END AS percent
        FROM submissions s JOIN users u ON u.id=s.student_id WHERE s.exam_id=? AND s.status<>'in_progress' ORDER BY s.score DESC NULLS LAST, s.id LIMIT $per OFFSET $off",
        [$e['total_marks'], $e['total_marks'], $e['id']]);
    foreach ($rows as &$r) $r['passed'] = $r['status'] === 'graded' && $r['percent'] !== null ? hasPassed((float)$r['percent'], (int)$e['passing_percent']) : null;
    pageResponse($rows, $total, $page, $per, ['pending_grading' => $pending]);
}

/** Copy questions from another exam the user can edit (simple question bank). */
function h_question_import(string $examId): never {
    $u = requireRole(['admin', 'staff']); $e = editableExam($u, (int)$examId); $d = requestData();
    if (qv('SELECT 1 FROM submissions WHERE exam_id=? LIMIT 1', [$e['id']])) fail('Questions are locked once students have started', 409);
    $from = editableExam($u, (int)($d['from_exam_id'] ?? 0));
    if ((int)$from['id'] === (int)$e['id']) fail('Choose a different exam to import from', 422);
    $only = array_map('intval', (array)($d['question_ids'] ?? [])); $n = 0;
    foreach (qa('SELECT * FROM questions WHERE exam_id=? ORDER BY position,id', [$from['id']]) as $q) {
        if ($only && !in_array((int)$q['id'], $only, true)) continue;
        insertQuestion((int)$e['id'], ['question_type' => $q['question_type'], 'prompt' => $q['prompt'], 'options' => $q['options_json'] ? json_decode($q['options_json'], true) : null, 'correct_answer' => (string)$q['correct_answer'], 'marks' => (float)$q['marks']]); $n++;
    }
    recomputeMarks((int)$e['id']);
    jsonResponse(['message' => "$n question(s) imported", 'imported' => $n], 201);
}
