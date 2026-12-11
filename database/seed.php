<?php
declare(strict_types=1);
// Seeds realistic demo data (users, courses, enrollments, exams with questions, graded history) — safe to re-run.
// Usage: DATABASE_URL="postgresql://..." php database/seed.php
require __DIR__ . '/../api/db.php';

$users = [
    ['Nour Elsayed', 'admin@examora.local', 'Admin12345', 'admin'],
    ['Dr. Layla Hassan', 'doctor@examora.local', 'Doctor12345', 'staff'],
    ['Sara Mansour', 'student@examora.local', 'Student12345', 'student'],
    ['Omar Khaled', 'omar@examora.local', 'Student12345', 'student'],
    ['Nada Ibrahim', 'nada@examora.local', 'Student12345', 'student'],
    ['Youssef Adel', 'youssef@examora.local', 'Student12345', 'student'],
    ['Mariam Samir', 'mariam@examora.local', 'Student12345', 'student'],
    ['Karim Nabil', 'karim@examora.local', 'Student12345', 'student'],
];
foreach ($users as [$n, $e, $p, $r]) qx('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)
    ON CONFLICT (email) DO UPDATE SET name=EXCLUDED.name, password_hash=EXCLUDED.password_hash, role=EXCLUDED.role', [$n, $e, password_hash($p, PASSWORD_DEFAULT), $r]);

foreach ([['CS-301', 'Graph Algorithms', 'Graph traversal, shortest paths and network flow.'], ['CS-402', 'Neural Networks', 'Foundations of machine learning and neural networks.'],
          ['CS-350', 'Software Engineering', 'Design, testing and software lifecycle.'], ['CS-210', 'Discrete Mathematics', 'Logic, sets, relations and combinatorics.']] as [$c, $t, $d])
    qx('INSERT INTO courses(code,title,description,owner_id) VALUES(?,?,?,(SELECT id FROM users WHERE email=?)) ON CONFLICT (code) DO NOTHING', [$c, $t, $d, 'doctor@examora.local']);

db()->exec("INSERT INTO enrollments(student_id,course_id) SELECT u.id, c.id FROM users u CROSS JOIN courses c WHERE u.role='student' ON CONFLICT DO NOTHING");

$mcq = fn($p, $o, $c, $m = 2) => ['mcq', $p, $o, (string)$c, $m];
$tf = fn($p, $c, $m = 1) => ['true_false', $p, null, $c, $m];
$sa = fn($p, $c, $m = 2) => ['short_answer', $p, null, $c, $m];
$exams = [
    ['Graph Algorithms — Midterm', 'CS-301', '-1 day', 45, 'published', [
        $mcq('Which algorithm finds shortest paths from one source with non-negative weights?', ['DFS', "Dijkstra's algorithm", 'Kruskal', 'Topological sort'], 1),
        $mcq('Time complexity of BFS on a graph with V vertices and E edges?', ['O(V)', 'O(E)', 'O(V + E)', 'O(V * E)'], 2),
        $tf('A tree is a connected acyclic graph.', 'true'),
        $tf('Dijkstra works correctly with negative edge weights.', 'false'),
        $sa('Name the data structure BFS uses to store the frontier.', 'queue'),
    ]],
    ['Software Engineering Quiz', 'CS-350', '-20 days', 30, 'published', [
        $mcq('Which testing level checks a single function in isolation?', ['Unit', 'System', 'Acceptance', 'Load'], 0),
        $mcq('Which HTTP status means "created"?', ['200', '201', '204', '400'], 1),
        $tf('Passwords should be stored as salted hashes.', 'true'),
        $sa('What does CI stand for? (two words)', 'continuous integration'),
    ]],
    ['Neural Networks — Practice Draft', 'CS-402', null, 40, 'draft', [
        $mcq('Which function is commonly used as a non-linear activation?', ['ReLU', 'Sum', 'Mean', 'Sort'], 0),
        $tf('Backpropagation uses the chain rule.', 'true'),
        $sa('Name the optimisation method that follows the negative gradient.', 'gradient descent'),
    ]],
    ['Discrete Mathematics — Final', 'CS-210', '+10 days', 60, 'published', [
        $mcq('How many subsets does a set of 4 elements have?', ['8', '12', '16', '24'], 2),
        $tf('The empty set is a subset of every set.', 'true'),
        $sa('Name the logical operator that is true only when both inputs are true.', 'and'),
        ['essay', 'Explain the difference between a permutation and a combination, with one example each.', null, 'Order matters for permutations, not for combinations.', 6],
    ]],
];
foreach ($exams as [$title, $code, $when, $dur, $status, $qs]) {
    if (qv('SELECT 1 FROM exams WHERE title=?', [$title])) continue;
    $id = (int)qv("INSERT INTO exams(course_id,created_by,title,exam_date,duration_minutes,status,passing_percent)
        VALUES((SELECT id FROM courses WHERE code=?),(SELECT id FROM users WHERE email='doctor@examora.local'),?,?,?,?,50) RETURNING id",
        [$code, $title, $when ? gmdate('Y-m-d H:i:s', strtotime($when)) : null, $dur, $status]);
    foreach ($qs as $i => [$type, $prompt, $opts, $correct, $marks])
        qx('INSERT INTO questions(exam_id,question_type,prompt,options_json,correct_answer,marks,position) VALUES(?,?,?,?,?,?,?)', [$id, $type, $prompt, $opts ? json_encode($opts) : null, $correct, $marks, $i + 1]);
    qx('UPDATE exams SET total_marks=(SELECT SUM(marks) FROM questions WHERE exam_id=?) WHERE id=?', [$id, $id]);
}

// Graded history so dashboards have data (Sara has only the older quiz; the midterm is open for her to take).
mt_srand(42);
$history = [
    'Software Engineering Quiz' => ['student@examora.local', 'omar@examora.local', 'nada@examora.local', 'youssef@examora.local', 'mariam@examora.local', 'karim@examora.local'],
    'Graph Algorithms — Midterm' => ['omar@examora.local', 'nada@examora.local', 'youssef@examora.local', 'mariam@examora.local'],
];
foreach ($history as $title => $emails) {
    $exam = q1('SELECT id,duration_minutes FROM exams WHERE title=?', [$title]); if (!$exam) continue;
    foreach ($emails as $email) {
        $sid = (int)qv('SELECT id FROM users WHERE email=?', [$email]);
        $daysAgo = mt_rand(2, 140); $skill = mt_rand(35, 98) / 100;
        $sub = qv("INSERT INTO submissions(exam_id,student_id,started_at,submitted_at,deadline_at,status)
            VALUES(?,?, now() - (? * interval '1 day'), now() - (? * interval '1 day') + interval '20 minutes', now() - (? * interval '1 day') + (? * interval '1 minute'), 'in_progress')
            ON CONFLICT (student_id,exam_id) DO NOTHING RETURNING id", [$exam['id'], $sid, $daysAgo, $daysAgo, $daysAgo, $exam['duration_minutes']]);
        if (!$sub) continue;
        $score = 0.0;
        foreach (qa('SELECT * FROM questions WHERE exam_id=?', [$exam['id']]) as $q) {
            $ok = mt_rand(0, 100) / 100 < $skill; $m = $ok ? (float)$q['marks'] : 0.0; $score += $m;
            $ans = $ok ? $q['correct_answer'] : ($q['question_type'] === 'true_false' ? ($q['correct_answer'] === 'true' ? 'false' : 'true') : ($q['question_type'] === 'mcq' ? (string)(((int)$q['correct_answer'] + 1) % 4) : 'not sure'));
            qx('INSERT INTO answers(submission_id,question_id,answer_text,is_correct,awarded_marks) VALUES(?,?,?,?,?)', [$sub, $q['id'], $ans, $ok ? '1' : '0', $m]);
        }
        qx("UPDATE submissions SET status='graded', score=? WHERE id=?", [$score, $sub]);
    }
}
echo "Seed completed.\n";
