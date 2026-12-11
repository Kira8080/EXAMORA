<?php
declare(strict_types=1);

function ownedCourse(array $u, int $id): array {
    $c = q1('SELECT * FROM courses WHERE id=?', [$id]);
    if (!$c || ($u['role'] === 'staff' && (int)$c['owner_id'] !== (int)$u['id'])) fail('Course not found', 404);
    return $c;
}
function h_courses_list(): never {
    $u = requireAuth(); [$page, $per, $off] = pageParams(12);
    $isStudent = $u['role'] === 'student'; $where = []; $wp = [];
    if ($u['role'] === 'staff') { $where[] = 'c.owner_id=?'; $wp[] = $u['id']; }
    if (($_GET['q'] ?? '') !== '') { $where[] = '(c.code ILIKE ? OR c.title ILIKE ?)'; $wp[] = $l = likePattern((string)$_GET['q']); $wp[] = $l; }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $sel = $isStudent ? ',(SELECT en.status FROM enrollments en WHERE en.course_id=c.id AND en.student_id=?) AS enrollment_status' : ',NULL AS enrollment_status';
    $selP = $isStudent ? [$u['id']] : [];
    $total = (int)qv("SELECT COUNT(*) FROM courses c $w", $wp);
    $rows = qa("SELECT c.id,c.code,c.title,c.description,c.requires_approval,o.name AS owner_name,
        (SELECT COUNT(*) FROM exams e WHERE e.course_id=c.id AND (e.status='published' OR ?)) AS exam_count,
        (SELECT COUNT(*) FROM enrollments en WHERE en.course_id=c.id AND en.status='approved') AS student_count,
        (SELECT COUNT(*) FROM enrollments en WHERE en.course_id=c.id AND en.status='pending') AS pending_count $sel
        FROM courses c LEFT JOIN users o ON o.id=c.owner_id $w ORDER BY c.code LIMIT $per OFFSET $off",
        array_merge([$isStudent ? '0' : '1'], $selP, $wp));
    foreach ($rows as &$r) { $r['requires_approval'] = (bool)$r['requires_approval']; $r['enrolled'] = $r['enrollment_status'] === 'approved'; $r['pending'] = $r['enrollment_status'] === 'pending'; }
    jsonResponse(['courses' => $rows, 'meta' => ['page' => $page, 'per_page' => $per, 'total' => $total, 'pages' => max(1, (int)ceil($total / $per))]]);
}
function h_course_create(): never {
    $u = requireRole(['admin', 'staff']); $d = requestData();
    $code = strtoupper(cleanText((string)($d['code'] ?? ''), 30)); $title = cleanText((string)($d['title'] ?? ''), 160); $desc = cleanText((string)($d['description'] ?? ''), 1000);
    if (!validCourseCode($code) || $title === '') fail('Provide a course code (letters, digits, dashes) and a title', 422);
    try { $id = (int)qv('INSERT INTO courses(code,title,description,owner_id,requires_approval) VALUES(?,?,?,?,?) RETURNING id', [$code, $title, $desc ?: null, $u['id'], filter_var($d['requires_approval'] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0']); }
    catch (PDOException $e) { if (($e->errorInfo[0] ?? '') === '23505') fail('A course with this code already exists', 409); throw $e; }
    jsonResponse(['message' => 'Course created', 'id' => $id], 201);
}
function h_course_update(string $id): never {
    $u = requireRole(['admin', 'staff']); $c = ownedCourse($u, (int)$id); $d = requestData(); $sets = []; $p = [];
    if (isset($d['title'])) { $t = cleanText((string)$d['title'], 160); if ($t === '') fail('Title is required', 422); $sets[] = 'title=?'; $p[] = $t; }
    if (array_key_exists('description', $d)) { $sets[] = 'description=?'; $p[] = cleanText((string)$d['description'], 1000) ?: null; }
    if (isset($d['requires_approval'])) { $sets[] = 'requires_approval=?'; $p[] = filter_var($d['requires_approval'], FILTER_VALIDATE_BOOLEAN) ? '1' : '0'; }
    if (!$sets) fail('Nothing to update', 422);
    $p[] = $c['id']; qx('UPDATE courses SET ' . implode(',', $sets) . ' WHERE id=?', $p);
    jsonResponse(['message' => 'Course updated']);
}
function h_course_enroll(string $id): never {
    $u = requireRole(['student']); $c = q1('SELECT id,title,owner_id,requires_approval FROM courses WHERE id=?', [(int)$id]); if (!$c) fail('Course not found', 404);
    $status = $c['requires_approval'] ? 'pending' : 'approved';
    $inserted = qx('INSERT INTO enrollments(student_id,course_id,status) VALUES(?,?,?) ON CONFLICT DO NOTHING', [$u['id'], $c['id'], $status])->rowCount();
    if ($inserted && $status === 'pending') notify($c['owner_id'] !== null ? (int)$c['owner_id'] : null, 'Enrolment request', "{$u['name']} asked to join {$c['title']}", 'enrolment');
    $now = (string)qv('SELECT status FROM enrollments WHERE student_id=? AND course_id=?', [$u['id'], $c['id']]);
    jsonResponse(['message' => $now === 'pending' ? 'Request sent — waiting for approval' : 'Enrolled', 'status' => $now]);
}
function h_course_unenroll(string $id): never {
    $u = requireRole(['student']); qx('DELETE FROM enrollments WHERE student_id=? AND course_id=?', [$u['id'], (int)$id]);
    jsonResponse(['message' => 'Left the course']);
}
function h_course_students(string $id): never {
    $u = requireRole(['admin', 'staff']); $c = ownedCourse($u, (int)$id);
    jsonResponse(['students' => qa('SELECT u.id,u.name,u.email,en.status,en.enrolled_at FROM enrollments en JOIN users u ON u.id=en.student_id WHERE en.course_id=? ORDER BY (en.status=\'pending\') DESC, u.name', [$c['id']])]);
}
function h_course_approve(string $id, string $studentId): never {
    $u = requireRole(['admin', 'staff']); $c = ownedCourse($u, (int)$id);
    $n = qx("UPDATE enrollments SET status='approved' WHERE course_id=? AND student_id=? AND status='pending'", [$c['id'], (int)$studentId])->rowCount();
    if (!$n) fail('No pending request for this student', 404);
    notify((int)$studentId, 'Enrolment approved', "You can now access {$c['title']}", 'enrolment');
    jsonResponse(['message' => 'Student approved']);
}
function h_course_remove(string $id, string $studentId): never {
    $u = requireRole(['admin', 'staff']); $c = ownedCourse($u, (int)$id);
    if (!qx('DELETE FROM enrollments WHERE course_id=? AND student_id=?', [$c['id'], (int)$studentId])->rowCount()) fail('Student is not in this course', 404);
    jsonResponse(['message' => 'Student removed']);
}
