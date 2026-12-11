<?php
declare(strict_types=1);
// API integration tests against a running server and a migrated + seeded database.
//   PHP_CLI_SERVER_WORKERS=4 TRUST_PROXY=1 php -S 127.0.0.1:8099 router.php &
//   BASE_URL=http://127.0.0.1:8099 php tests/api_test.php
require __DIR__ . '/../api/db.php';
$base = rtrim(getenv('BASE_URL') ?: 'http://127.0.0.1:8099', '/');
$pass = 0; $fail = 0;
function check(string $name, bool $ok, string $extra = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($ok ? '' : "  <- $extra") . "\n"; }

class Client {
    public string $jar; public string $csrf = ''; public string $ip;
    function __construct() { $this->jar = tempnam(sys_get_temp_dir(), 'jar'); $this->ip = '10.' . random_int(1, 250) . '.' . random_int(1, 250) . '.' . random_int(1, 250); }
    function ch(string $method, string $route) {
        global $base; $h = ['X-Forwarded-For: ' . $this->ip]; if ($this->csrf) $h[] = 'X-CSRF-Token: ' . $this->csrf;
        $ch = curl_init($base . '/api/v1' . $route);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $h, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar]);
        return $ch;
    }
    function run($ch): array {
        $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch);
        $json = json_decode($raw, true) ?: []; if (!empty($json['csrf'])) $this->csrf = $json['csrf'];
        return [$code, $json, $raw, $type];
    }
    function call(string $method, string $route, ?array $body = null): array {
        $ch = $this->ch($method, $route);
        $h = ['Content-Type: application/json', 'X-Forwarded-For: ' . $this->ip]; if ($this->csrf) $h[] = 'X-CSRF-Token: ' . $this->csrf;
        curl_setopt($ch, CURLOPT_HTTPHEADER, $h); if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        return $this->run($ch);
    }
    function upload(string $route, array $fields): array { $ch = $this->ch('POST', $route); curl_setopt($ch, CURLOPT_POSTFIELDS, $fields); return $this->run($ch); }
    function login(string $e, string $p): array { $this->call('GET', '/auth/csrf'); return $this->call('POST', '/auth/login', ['email' => $e, 'password' => $p]); }
}
function makeTmp(string $bytes, string $ext): string { $f = tempnam(sys_get_temp_dir(), 'up') . '.' . $ext; file_put_contents($f, $bytes); return $f; }
$PNG = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$suffix = bin2hex(random_bytes(3));

// ---------- Health, routing, security basics ----------
$anon = new Client;
[$c, $j] = $anon->call('GET', '/health');
check('health endpoint reports database up', $c === 200 && ($j['database'] ?? '') === 'up');
$legacy = file_get_contents($base . '/api/index.php?route=%2Fhealth');
check('legacy ?route= style still works', str_contains((string)$legacy, '"status":"ok"'));
check('unauthenticated /exams returns 401', $anon->call('GET', '/exams')[0] === 401);
check('unknown endpoint returns 404', $anon->call('GET', '/nope')[0] === 404);
check('wrong method returns 405', $anon->call('DELETE', '/health')[0] === 405);
$anon->call('GET', '/auth/csrf');
check('wrong password returns 401', $anon->call('POST', '/auth/login', ['email' => 'admin@examora.local', 'password' => 'nope12345'])[0] === 401);
[$c, $j] = (new Client)->call('POST', '/auth/login', ['email' => 'a@b.co', 'password' => 'x']);
check('POST without CSRF token is rejected (403 csrf_invalid)', $c === 403 && ($j['code'] ?? '') === 'csrf_invalid');
$rl = new Client; $rl->call('GET', '/auth/csrf'); $last = 0;
for ($i = 0; $i < 12; $i++) $last = $rl->call('POST', '/auth/login', ['email' => 'x@y.zz', 'password' => 'wrong12345'])[0];
check('login is rate limited per IP (429)', $last === 429, (string)$last);

// ---------- Roles ----------
$admin = new Client; [$c, $j] = $admin->login('admin@examora.local', 'Admin12345');
check('admin login succeeds', $c === 200 && ($j['user']['role'] ?? '') === 'admin');
$staff = new Client; [$c, $j] = $staff->login('doctor@examora.local', 'Doctor12345');
check('staff login succeeds', $c === 200 && ($j['user']['role'] ?? '') === 'staff');
$email = "stu$suffix@test.com"; $stu = new Client; $stu->call('GET', '/auth/csrf');
[$c, $j] = $stu->call('POST', '/auth/register', ['name' => 'Test Student', 'email' => $email, 'password' => 'Passw0rd123', 'role' => 'student']);
check('student registration succeeds (201)', $c === 201 && ($j['user']['role'] ?? '') === 'student');
$dup = new Client; $dup->call('GET', '/auth/csrf');
check('duplicate email returns 409', $dup->call('POST', '/auth/register', ['name' => 'D', 'email' => $email, 'password' => 'Passw0rd123', 'role' => 'student'])[0] === 409);
check('admin role cannot self-register (403)', $dup->call('POST', '/auth/register', ['name' => 'E', 'email' => "e$suffix@t.com", 'password' => 'Passw0rd123', 'role' => 'admin'])[0] === 403);
check('weak password rejected (422)', $dup->call('POST', '/auth/register', ['name' => 'W', 'email' => "w$suffix@t.com", 'password' => 'short', 'role' => 'student'])[0] === 422);
check('student cannot list users (403)', $stu->call('GET', '/users')[0] === 403);
check('staff cannot list users (403)', $staff->call('GET', '/users')[0] === 403);
check('student cannot create exams (403)', $stu->call('POST', '/exams', ['title' => 'Hack'])[0] === 403);
check('responses never leak password hashes', !str_contains($admin->call('GET', '/users')[2], 'password'));

// ---------- Courses & enrolment ----------
$code = 'T' . strtoupper($suffix);
[$c, $j] = $staff->call('POST', '/courses', ['code' => $code, 'title' => 'Test Course', 'description' => 'x']);
check('staff creates a course (201)', $c === 201); $courseId = (int)($j['id'] ?? 0);
check('duplicate course code returns 409', $staff->call('POST', '/courses', ['code' => $code, 'title' => 'Again'])[0] === 409);
check('student can enrol in a course', $stu->call('POST', "/courses/$courseId/enroll")[0] === 200);
$roster = $staff->call('GET', "/courses/$courseId/students")[1]['students'] ?? [];
check('staff sees the enrolled student in the roster', count(array_filter($roster, fn($s) => $s['email'] === $email)) === 1);

// ---------- Exams, questions, RBAC ownership ----------
$questions = [
    ['question_type' => 'mcq', 'prompt' => '2 + 2 = ?', 'options' => ['3', '4', '5'], 'correct_answer' => '1', 'marks' => 2],
    ['question_type' => 'true_false', 'prompt' => 'The sky is green.', 'correct_answer' => 'false', 'marks' => 1],
    ['question_type' => 'short_answer', 'prompt' => 'Capital of Egypt?', 'correct_answer' => 'Cairo', 'marks' => 2],
];
$title = "Exam $suffix";
check('invalid duration rejected (422)', $staff->call('POST', '/exams', ['title' => 'X', 'duration_minutes' => 0])[0] === 422);
check('invalid exam date rejected (422)', $staff->call('POST', '/exams', ['title' => 'X', 'exam_date' => 'not-a-date'])[0] === 422);
check('invalid question rejected (422)', $staff->call('POST', '/exams', ['title' => 'X', 'questions' => [['question_type' => 'mcq', 'prompt' => 'Q', 'options' => ['only'], 'correct_answer' => '0']]])[0] === 422);
check('cannot publish an exam without questions (422)', $staff->call('POST', '/exams', ['title' => 'Empty', 'status' => 'published'])[0] === 422);
[$c, $j] = $staff->call('POST', '/exams', ['title' => $title, 'course_code' => $code, 'duration_minutes' => 30, 'status' => 'draft', 'questions' => $questions]);
check('staff creates exam with questions (201)', $c === 201 && !empty($j['id'])); $examId = (int)($j['id'] ?? 0);
$ex = $staff->call('GET', "/exams/$examId")[1]['exam'] ?? [];
check('total marks are computed from questions', (float)($ex['total_marks'] ?? 0) === 5.0 && count($ex['questions'] ?? []) === 3);
check('staff view includes correct answers', ($ex['questions'][0]['correct_answer'] ?? null) === '1');
check('draft exam is hidden from students (404)', $stu->call('GET', "/exams/$examId")[0] === 404);

$staff2 = new Client; $mail2 = "staff$suffix@test.com";
check('admin creates a second staff user (201)', $admin->call('POST', '/users', ['name' => 'Other Doctor', 'email' => $mail2, 'password' => 'Passw0rd123', 'role' => 'staff'])[0] === 201);
$staff2->login($mail2, 'Passw0rd123');
check('another staff member cannot edit this exam (404)', $staff2->call('PATCH', "/exams/$examId", ['title' => 'Hijack'])[0] === 404);
check('another staff member cannot use this course (403)', $staff2->call('POST', '/exams', ['title' => 'X', 'course_code' => $code])[0] === 403);

check('staff publishes the exam', $staff->call('PATCH', "/exams/$examId", ['status' => 'published'])[0] === 200);
$vis = $stu->call('GET', "/exams/$examId")[1]['exam'] ?? [];
check('student sees published exam without answers', ($vis['title'] ?? '') === $title && !isset($vis['questions']) && !str_contains(json_encode($vis), 'correct_answer'));

// ---------- Pagination & filtering ----------
[$c, $j] = $admin->call('GET', '/exams?per_page=2&page=1');
check('exam list is paginated server-side', $c === 200 && count($j['data']) <= 2 && ($j['meta']['per_page'] ?? 0) === 2 && ($j['meta']['total'] ?? 0) >= 3 && ($j['meta']['pages'] ?? 0) >= 2);
$j = $admin->call('GET', '/exams?q=' . rawurlencode($title) . '&status=published')[1];
check('exam search and status filters combine', count($j['data'] ?? []) === 1 && $j['data'][0]['id'] == $examId);
$j = $admin->call('GET', '/users?role=student&per_page=3')[1];
check('user list supports role filter and paging', ($j['meta']['per_page'] ?? 0) === 3 && !array_filter($j['data'], fn($u) => $u['role'] !== 'student'));

// ---------- Taking an exam & grading ----------
$qs = $ex['questions'];
[$c, $j] = $stu->call('POST', "/exams/$examId/start");
check('student starts the exam', $c === 200 && count($j['attempt']['questions'] ?? []) === 3); $att = $j['attempt'] ?? []; $attId = (int)($att['id'] ?? 0);
check('attempt questions hide correct answers', !str_contains(json_encode($att['questions']), 'correct_answer'));
check('staff cannot take exams (403)', $staff->call('POST', "/exams/$examId/start")[0] === 403);
$answers = [(string)$qs[0]['id'] => '1', (string)$qs[1]['id'] => 'true', (string)$qs[2]['id'] => ' cairo '];
check('answers autosave', ($stu->call('PUT', "/submissions/$attId/answers", ['answers' => $answers])[1]['saved'] ?? 0) === 3);
check('questions are locked once students started (409)', $staff->call('POST', "/exams/$examId/questions", $questions[1])[0] === 409);
[$c, $j] = $stu->call('POST', "/submissions/$attId/submit");
check('submission is auto-graded (4/5 marks)', $c === 200 && abs(($j['result']['score'] ?? -1) - 4.0) < 0.01 && (float)($j['result']['percent'] ?? 0) === 80.0 && ($j['result']['passed'] ?? false) === true, json_encode($j));
check('re-submitting returns 409', $stu->call('POST', "/submissions/$attId/submit")[0] === 409);
check('restarting a finished exam returns 409', $stu->call('POST', "/exams/$examId/start")[0] === 409);
$rev = $stu->call('GET', "/submissions/$attId")[1]['attempt'] ?? [];
check('graded attempt reveals review with correct answers', ($rev['status'] ?? '') === 'graded' && ($rev['questions'][1]['correct_answer'] ?? null) === 'false' && ($rev['questions'][1]['is_correct'] ?? null) === false);
check('another student cannot read this attempt (404)', (function () use ($attId) { $o = new Client; $o->call('GET', '/auth/csrf'); $o->call('POST', '/auth/register', ['name' => 'O', 'email' => 'o' . random_int(1, 999999999) . '@t.com', 'password' => 'Passw0rd123', 'role' => 'student']); return $o->call('GET', "/submissions/$attId")[0] === 404; })());
$mine = $stu->call('GET', '/submissions/mine')[1];
check('student sees own results list', ($mine['meta']['total'] ?? 0) === 1 && ($mine['data'][0]['percent'] ?? 0) == 80);
$res = $staff->call('GET', "/exams/$examId/results")[1];
check('staff sees exam results', ($res['meta']['total'] ?? 0) === 1 && ($res['data'][0]['student_email'] ?? '') === $email && ($res['data'][0]['passed'] ?? false) === true);

// ---------- Notifications (list + real-time stream) ----------
$n = $stu->call('GET', '/notifications')[1];
check('student received a result notification', count(array_filter($n['data'] ?? [], fn($x) => $x['type'] === 'result')) === 1 && ($n['unread_count'] ?? 0) >= 1);
check('notifications can be marked read', $stu->call('POST', '/notifications/read', [])[0] === 200 && ($stu->call('GET', '/notifications')[1]['unread_count'] ?? 1) === 0);
check('staff was notified of the submission', count(array_filter($staff->call('GET', '/notifications')[1]['data'] ?? [], fn($x) => $x['type'] === 'submission')) >= 1);

[$c, $j] = $staff->call('POST', '/exams', ['title' => "Live $suffix", 'course_code' => $code, 'status' => 'draft', 'questions' => [$questions[1]]]); $liveId = (int)$j['id'];
$sse = $stu->ch('GET', '/notifications/stream'); $buf = '';
curl_setopt($sse, CURLOPT_RETURNTRANSFER, false); curl_setopt($sse, CURLOPT_TIMEOUT, 20); curl_setopt($sse, CURLOPT_WRITEFUNCTION, function ($ch, $d) use (&$buf) { $buf .= $d; return strlen($d); });
$mh = curl_multi_init(); curl_multi_add_handle($mh, $sse); $t0 = microtime(true); $fired = false; $running = 1;
while ($running && microtime(true) - $t0 < 12 && !str_contains($buf, 'New exam published')) {
    curl_multi_exec($mh, $running); curl_multi_select($mh, 0.2);
    if (!$fired && microtime(true) - $t0 > 1.5) { $staff->call('PATCH', "/exams/$liveId", ['status' => 'published']); $fired = true; }
}
curl_multi_remove_handle($mh, $sse); curl_multi_close($mh);
check('SSE pushes a notification in real time', str_contains($buf, 'event: notification') && str_contains($buf, 'New exam published'));

// ---------- Analytics ----------
$a = $staff->call('GET', '/analytics/overview')[1];
check('staff analytics overview has aggregates', ($a['totals']['exams'] ?? 0) >= 2 && count($a['distribution'] ?? []) === 7 && isset($a['trend'], $a['per_exam']));
check('admin analytics includes users by role', count($admin->call('GET', '/analytics/overview')[1]['users_by_role'] ?? []) === 3);
check('student cannot open staff analytics (403)', $stu->call('GET', '/analytics/overview')[0] === 403);
$me = $stu->call('GET', '/analytics/me')[1];
check('student analytics summarise own attempts', ($me['attempts'] ?? 0) === 1 && ($me['best_percent'] ?? 0) == 80);

// ---------- Cloud file uploads ----------
$png = makeTmp($PNG, 'png');
[$c, $j] = $stu->upload('/uploads', ['kind' => 'avatar', 'file' => new CURLFile($png, 'image/png', 'me.png')]);
check('avatar upload accepted (201)', $c === 201 && ($j['upload']['mime'] ?? '') === 'image/png'); $upId = (int)($j['upload']['id'] ?? 0);
$ch = $stu->ch('GET', "/uploads/$upId"); [$c, , $raw, $type] = $stu->run($ch);
check('uploaded file is served with the right type', $c === 200 && str_starts_with($type, 'image/png') && $raw === $PNG);
check('avatar is linked to the user profile', ($stu->call('GET', '/auth/me')[1]['user']['avatar_upload_id'] ?? 0) == $upId);
check('HTML disguised as PNG is rejected (415)', $stu->upload('/uploads', ['kind' => 'avatar', 'file' => new CURLFile(makeTmp('<?php echo 1;', 'png'), 'image/png', 'x.png')])[0] === 415);
check('oversized file is rejected (413)', $stu->upload('/uploads', ['kind' => 'avatar', 'file' => new CURLFile(makeTmp($PNG . str_repeat('0', 2600000), 'png'), 'image/png', 'big.png')])[0] === 413);
$pdf = makeTmp("%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF", 'pdf');
check('staff attaches PDF material to an exam', $staff->upload('/uploads', ['kind' => 'exam_material', 'exam_id' => (string)$examId, 'file' => new CURLFile($pdf, 'application/pdf', 'notes.pdf')])[0] === 201);
check('students cannot attach exam material (403)', $stu->upload('/uploads', ['kind' => 'exam_material', 'exam_id' => (string)$examId, 'file' => new CURLFile($pdf, 'application/pdf', 'n.pdf')])[0] === 403);
check('enrolled student can list exam materials', count($stu->call('GET', "/exams/$examId/materials")[1]['materials'] ?? []) === 1);

// ---------- Background jobs ----------
check('student cannot queue reports (403)', $stu->call('POST', '/jobs/reports', ['exam_id' => $examId])[0] === 403);
check('staff cannot queue a report for someone else\'s exam (404)', $staff2->call('POST', '/jobs/reports', ['exam_id' => $examId])[0] === 404);
[$c, $j] = $staff->call('POST', '/jobs/reports', ['exam_id' => $examId]);
check('report job is queued (202)', $c === 202 && ($j['job']['status'] ?? '') === 'queued'); $jobId = (int)($j['job']['id'] ?? 0);
check('report is not downloadable before the worker runs (409)', $staff->call('GET', "/jobs/$jobId/download")[0] === 409);
// make the student's finished attempt irrelevant; create an overdue in-progress attempt to test auto-submit
$ovStu = new Client; $ovStu->call('GET', '/auth/csrf'); $ovStu->call('POST', '/auth/register', ['name' => 'Late', 'email' => "late$suffix@test.com", 'password' => 'Passw0rd123', 'role' => 'student']);
$ovStu->call('POST', "/courses/$courseId/enroll"); $ovAtt = (int)($ovStu->call('POST', "/exams/$liveId/start")[1]['attempt']['id'] ?? 0);
qx("UPDATE submissions SET deadline_at = now() - interval '10 minutes' WHERE id=?", [$ovAtt]);
$out = shell_exec('cd ' . escapeshellarg(dirname(__DIR__)) . ' && php bin/worker.php --once 2>&1');
check('worker processes the queue and sweeps overdue attempts', str_contains((string)$out, 'processed') && str_contains((string)$out, 'auto-submitted'), (string)$out);
check('overdue attempt was auto-submitted and graded', qv('SELECT status FROM submissions WHERE id=?', [$ovAtt]) === 'graded');
$job = $staff->call('GET', "/jobs/$jobId")[1]['job'] ?? [];
check('job finished successfully', ($job['status'] ?? '') === 'done' && ($job['has_result'] ?? false) === true);
$ch = $staff->ch('GET', "/jobs/$jobId/download"); [$c, , $csv, $type] = $staff->run($ch);
check('report CSV can be downloaded', $c === 200 && str_starts_with($type, 'text/csv') && str_contains($csv, 'Student,Email,Status') && str_contains($csv, $email));
check('admin can trigger the worker via API', array_key_exists('jobs_processed', $admin->call('POST', '/jobs/run')[1]));

// ---------- Enrolment approval ----------
[$c, $j] = $staff->call('POST', '/courses', ['code' => 'A' . strtoupper($suffix), 'title' => 'Approval Course', 'requires_approval' => true]); $apCourse = (int)($j['id'] ?? 0);
check('course can require enrolment approval (201)', $c === 201);
$apStu = new Client; $apStu->call('GET', '/auth/csrf'); $apMail = "ap$suffix@test.com";
$apStu->call('POST', '/auth/register', ['name' => 'Approval Student', 'email' => $apMail, 'password' => 'Passw0rd123', 'role' => 'student']);
[$c, $j] = $apStu->call('POST', "/courses/$apCourse/enroll");
check('enrolment becomes pending', $c === 200 && ($j['status'] ?? '') === 'pending');
$list = $apStu->call('GET', '/courses?q=' . rawurlencode('A' . strtoupper($suffix)))[1];
check('student sees pending state and the list is paginated', ($list['courses'][0]['pending'] ?? false) === true && isset($list['meta']['total']));
[$c, $j] = $staff->call('POST', '/exams', ['title' => "Gated $suffix", 'course_code' => 'A' . strtoupper($suffix), 'status' => 'draft', 'questions' => [$questions[1]]]); $gated = (int)$j['id'];
$staff->call('PATCH', "/exams/$gated", ['status' => 'published']);
check('pending student cannot see the course exam (404)', $apStu->call('GET', "/exams/$gated")[0] === 404);
check('instructor notified of the request', count(array_filter($staff->call('GET', '/notifications')[1]['data'] ?? [], fn($x) => $x['type'] === 'enrolment')) >= 1);
$apId = (int)qv('SELECT id FROM users WHERE email=?', [$apMail]);
check('other staff cannot approve (404)', $staff2->call('POST', "/courses/$apCourse/students/$apId/approve")[0] === 404);
check('owner approves the student', $staff->call('POST', "/courses/$apCourse/students/$apId/approve")[0] === 200);
check('approved student can now see the exam', $apStu->call('GET', "/exams/$gated")[0] === 200);
check('owner can remove a student from the course', $staff->call('DELETE', "/courses/$apCourse/students/$apId")[0] === 200 && $apStu->call('GET', "/exams/$gated")[0] === 404);

// ---------- Essay questions with manual grading, shuffle, import ----------
$essayExam = "Essay $suffix";
[$c, $j] = $staff->call('POST', '/exams', ['title' => $essayExam, 'course_code' => $code, 'status' => 'draft', 'shuffle_questions' => true, 'questions' => [
    ['question_type' => 'essay', 'prompt' => 'Explain BFS.', 'correct_answer' => 'queue, levels', 'marks' => 5],
    ['question_type' => 'true_false', 'prompt' => 'BFS uses a queue.', 'correct_answer' => 'true', 'marks' => 1]]]);
check('exam with an essay question is created', $c === 201); $esId = (int)($j['id'] ?? 0);
$staff->call('PATCH', "/exams/$esId", ['status' => 'published']);
$esQ = $staff->call('GET', "/exams/$esId")[1]['exam']['questions'];
$stu2 = new Client; $stu2->call('GET', '/auth/csrf'); $stu2->call('POST', '/auth/register', ['name' => 'Essay Student', 'email' => "es$suffix@test.com", 'password' => 'Passw0rd123', 'role' => 'student']); $stu2->call('POST', "/courses/$courseId/enroll");
$esAtt = $stu2->call('POST', "/exams/$esId/start")[1]['attempt'] ?? []; $esAttId = (int)$esAtt['id'];
check('attempt returns all questions (shuffled order is stable)', count($esAtt['questions']) === 2 && array_column($stu2->call('GET', "/submissions/$esAttId")[1]['attempt']['questions'], 'id') === array_column($esAtt['questions'], 'id'));
$ans = []; foreach ($esQ as $q) $ans[(string)$q['id']] = $q['question_type'] === 'essay' ? 'BFS visits level by level using a queue.' : 'true';
[$c, $j] = $stu2->call('POST', "/submissions/$esAttId/submit", ['answers' => $ans]);
check('essay attempt waits for manual grading', $c === 200 && ($j['result']['pending_manual'] ?? false) === true && $j['result']['score'] === null, json_encode($j));
check('attempt status is "submitted" until graded', ($stu2->call('GET', "/submissions/$esAttId")[1]['attempt']['status'] ?? '') === 'submitted');
$res = $staff->call('GET', "/exams/$esId/results")[1];
check('results show pending grading count', ($res['pending_grading'] ?? 0) === 1 && array_key_exists('passed', $res['data'][0]) && $res['data'][0]['passed'] === null);
$essayId = 0; foreach ($esQ as $q) if ($q['question_type'] === 'essay') $essayId = $q['id'];
check('students cannot grade (403)', $stu2->call('PUT', "/submissions/$esAttId/grade", ['marks' => [(string)$essayId => 5]])[0] === 403);
check('marks above the maximum are rejected (422)', $staff->call('PUT', "/submissions/$esAttId/grade", ['marks' => [(string)$essayId => 9]])[0] === 422);
check('other staff cannot grade this attempt (404)', $staff2->call('PUT', "/submissions/$esAttId/grade", ['marks' => [(string)$essayId => 3]])[0] === 404);
[$c, $j] = $staff->call('PUT', "/submissions/$esAttId/grade", ['marks' => [(string)$essayId => 4], 'feedback' => [(string)$essayId => 'Good, mention complexity.']]);
check('instructor grades the essay and finalises the attempt', $c === 200 && ($j['result']['status'] ?? '') === 'graded' && abs(($j['result']['score'] ?? 0) - 5.0) < 0.01, json_encode($j));
$rv = $stu2->call('GET', "/submissions/$esAttId")[1]['attempt'];
check('student sees marks and feedback after grading', ($rv['status'] ?? '') === 'graded' && count(array_filter($rv['questions'], fn($q) => ($q['feedback'] ?? '') === 'Good, mention complexity.')) === 1);
check('student was notified that the result is ready', count(array_filter($stu2->call('GET', '/notifications')[1]['data'] ?? [], fn($x) => $x['title'] === 'Result ready')) === 1);

[$c, $j] = $staff->call('POST', '/exams', ['title' => "Import $suffix", 'status' => 'draft']); $impId = (int)$j['id'];
check('questions can be imported from another exam', ($staff->call('POST', "/exams/$impId/questions/import", ['from_exam_id' => $esId])[1]['imported'] ?? 0) === 2 && count($staff->call('GET', "/exams/$impId")[1]['exam']['questions']) === 2);
check('import from someone else\'s exam is refused (404)', $staff2->call('POST', "/exams/$impId/questions/import", ['from_exam_id' => $esId])[0] === 404);
check('materials list is paginated', isset($staff->call('GET', "/exams/$examId/materials")[1]['meta']['total']));

// ---------- Account security: lockout, change password, admin reset, DB-backed sessions ----------
$lockMail = "lock$suffix@test.com"; $lk = new Client; $lk->call('GET', '/auth/csrf'); $lk->call('POST', '/auth/register', ['name' => 'Lock', 'email' => $lockMail, 'password' => 'Passw0rd123', 'role' => 'student']);
for ($i = 0; $i < 5; $i++) (new Client)->login($lockMail, 'WrongPass999');
[$c, $j] = (new Client)->login($lockMail, 'Passw0rd123');
check('account locks after 5 failed attempts (429)', $c === 429 && str_contains($j['error'] ?? '', 'locked'), "$c " . json_encode($j));
$lockId = (int)qv('SELECT id FROM users WHERE email=?', [$lockMail]);
check('admin password reset unlocks the account', $admin->login('admin@examora.local', 'Admin12345')[0] === 200 && $admin->call('PATCH', "/users/$lockId", ['password' => 'NewPass12345'])[0] === 200 && (new Client)->login($lockMail, 'NewPass12345')[0] === 200);
$cp = new Client; $cp->login($lockMail, 'NewPass12345');
check('change password needs the current password (403)', $cp->call('POST', '/auth/password', ['current_password' => 'nope', 'new_password' => 'Another12345'])[0] === 403);
check('weak new password rejected (422)', $cp->call('POST', '/auth/password', ['current_password' => 'NewPass12345', 'new_password' => 'short'])[0] === 422);
check('password can be changed', $cp->call('POST', '/auth/password', ['current_password' => 'NewPass12345', 'new_password' => 'Another12345'])[0] === 200 && (new Client)->login($lockMail, 'Another12345')[0] === 200);
check('sessions are stored in the database', (int)qv("SELECT COUNT(*) FROM sessions") > 0);


// ---------- Admin user management ----------
$uid = (int)qv('SELECT id FROM users WHERE email=?', [$email]);
check('admin cannot change own status (409)', $admin->call('PATCH', '/users/' . qv("SELECT id FROM users WHERE email='admin@examora.local'"), ['status' => 'inactive'])[0] === 409);
check('admin deactivates a student', $admin->call('PATCH', "/users/$uid", ['status' => 'inactive'])[0] === 200);
check('deactivated user loses access immediately (401)', $stu->call('GET', '/exams')[0] === 401);
check('deactivated user cannot log in (403)', (new Client)->login($email, 'Passw0rd123')[0] === 403);
check('admin deletes an exam; staff cannot delete others\' (404)', $staff2->call('DELETE', "/exams/$liveId")[0] === 404 && $admin->call('DELETE', "/exams/$liveId")[0] === 200);
check('logout ends the session', $admin->call('POST', '/auth/logout')[0] === 200 && $admin->call('GET', '/auth/me')[0] === 401);

echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
