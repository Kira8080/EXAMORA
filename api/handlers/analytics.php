<?php
declare(strict_types=1);

function h_analytics_overview(): never {
    $u = requireRole(['admin', 'staff']); $admin = $u['role'] === 'admin';
    $ex = $admin ? 'TRUE' : 'e.created_by=?'; $p = $admin ? [] : [$u['id']];
    $pct = 's.score/NULLIF(e.total_marks,0)*100';
    $from = "FROM submissions s JOIN exams e ON e.id=s.exam_id WHERE s.status='graded' AND $ex";
    $students = $admin ? (int)qv("SELECT COUNT(*) FROM users WHERE role='student'")
        : (int)qv('SELECT COUNT(*) FROM (SELECT en.student_id FROM enrollments en JOIN courses c ON c.id=en.course_id WHERE c.owner_id=? AND en.status=\'approved\' UNION SELECT s.student_id FROM submissions s JOIN exams e ON e.id=s.exam_id WHERE e.created_by=?) t', [$u['id'], $u['id']]);
    $bands = array_fill_keys(['0-39', '40-49', '50-59', '60-69', '70-79', '80-89', '90-100'], 0);
    foreach (qa("SELECT $pct AS p $from", $p) as $r) $bands[scoreBand((float)$r['p'])]++;
    $trend = array_map(fn($r) => ['month' => $r['month'], 'avg_percent' => (float)$r['avg_percent'], 'attempts' => (int)$r['attempts']],
        qa("SELECT to_char(date_trunc('month',s.submitted_at),'YYYY-MM') AS month, ROUND(AVG($pct),1) AS avg_percent, COUNT(*) AS attempts $from AND s.submitted_at >= date_trunc('month',now()) - interval '5 months' GROUP BY 1 ORDER BY 1", $p));
    $perExam = array_map(fn($r) => ['id' => (int)$r['id'], 'title' => $r['title'], 'attempts' => (int)$r['attempts'], 'avg_percent' => $r['avg_percent'] !== null ? (float)$r['avg_percent'] : null],
        qa("SELECT e.id,e.title,COUNT(s.id) AS attempts, ROUND(AVG(s.score/NULLIF(e.total_marks,0)*100),1) AS avg_percent FROM exams e LEFT JOIN submissions s ON s.exam_id=e.id AND s.status='graded' WHERE $ex GROUP BY e.id ORDER BY e.created_at DESC LIMIT 8", $p));
    $out = [
        'totals' => [
            'students' => $students,
            'exams' => (int)qv("SELECT COUNT(*) FROM exams e WHERE $ex", $p),
            'published_exams' => (int)qv("SELECT COUNT(*) FROM exams e WHERE e.status='published' AND $ex", $p),
            'graded_attempts' => (int)qv("SELECT COUNT(*) $from", $p),
            'avg_percent' => (float)(qv("SELECT ROUND(AVG($pct),1) $from", $p) ?? 0),
            'pass_rate' => (float)(qv("SELECT ROUND(100.0*AVG(CASE WHEN $pct >= e.passing_percent THEN 1 ELSE 0 END),1) $from", $p) ?? 0),
        ],
        'distribution' => array_map(fn($k, $v) => ['band' => $k, 'count' => $v], array_keys($bands), array_values($bands)),
        'trend' => $trend, 'per_exam' => $perExam,
    ];
    if ($admin) $out['users_by_role'] = array_map(fn($r) => ['role' => $r['role'], 'count' => (int)$r['n']], qa('SELECT role, COUNT(*) AS n FROM users GROUP BY role ORDER BY role'));
    jsonResponse($out);
}
function h_analytics_me(): never {
    $u = requireRole(['student']); $pct = 's.score/NULLIF(e.total_marks,0)*100';
    $from = "FROM submissions s JOIN exams e ON e.id=s.exam_id WHERE s.status='graded' AND s.student_id=?";
    jsonResponse([
        'attempts' => (int)qv("SELECT COUNT(*) $from", [$u['id']]),
        'avg_percent' => (float)(qv("SELECT ROUND(AVG($pct),1) $from", [$u['id']]) ?? 0),
        'best_percent' => (float)(qv("SELECT ROUND(MAX($pct),1) $from", [$u['id']]) ?? 0),
        'passed' => (int)qv("SELECT COUNT(*) $from AND $pct >= e.passing_percent", [$u['id']]),
        'upcoming' => (int)qv("SELECT COUNT(*) FROM exams e WHERE e.status='published' AND (e.course_id IS NULL OR e.course_id IN (SELECT course_id FROM enrollments WHERE student_id=? AND status='approved')) AND NOT EXISTS (SELECT 1 FROM submissions s WHERE s.exam_id=e.id AND s.student_id=?)", [$u['id'], $u['id']]),
        'recent' => array_map(fn($r) => ['exam' => $r['title'], 'percent' => (float)$r['p'], 'date' => substr((string)$r['submitted_at'], 0, 10)],
            array_reverse(qa("SELECT e.title, ROUND($pct,1) AS p, s.submitted_at $from ORDER BY s.submitted_at DESC LIMIT 8", [$u['id']]))),
    ]);
}
