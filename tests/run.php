<?php
declare(strict_types=1);
// Unit / policy tests (no server or database needed):  php tests/run.php
require __DIR__ . '/../api/helpers.php';
require __DIR__ . '/../api/lib/quiz.php';
require __DIR__ . '/../api/lib/storage.php';
require __DIR__ . '/../api/lib/jobs.php';
$passed = 0; $failed = 0;
function test(string $name, bool $ok): void { global $passed, $failed; if ($ok) { $passed++; echo "[PASS] $name\n"; } else { $failed++; echo "[FAIL] $name\n"; } }

// Validation and sanitisation
test('accepts valid email', validEmail('student@example.edu'));
test('rejects malformed email', !validEmail('student.example.edu'));
test('accepts password with letters and digits', validPassword('Examora2026'));
test('rejects short password', !validPassword('Ab123'));
test('rejects password without digits', !validPassword('ExamoraPass'));
test('rejects password without letters', !validPassword('123456789'));
test('trims user text', cleanText('  Sara  ') === 'Sara');
test('strips HTML from user text', cleanText('<b>Student</b>') === 'Student');
test('limits user text length', strlen(cleanText(str_repeat('x', 250), 100)) === 100);
test('course code validation', validCourseCode('CS-301') && !validCourseCode('bad code!') && !validCourseCode('x'));
test('LIKE pattern escapes wildcards', likePattern('50%_off') === '%50\\%\\_off%');

// Authorisation policy
test('student can self-register', canSelfRegisterRole('student'));
test('admin cannot self-register', !canSelfRegisterRole('admin'));
test('student cannot manage exams', !canManageExams('student') && canManageExams('staff') && canManageExams('admin'));
test('only admin can view user directory', canViewUserDirectory('admin') && !canViewUserDirectory('staff'));
$exam = ['created_by' => 7];
test('staff may edit only own exams', canEditExam(['id' => 7, 'role' => 'staff'], $exam) && !canEditExam(['id' => 8, 'role' => 'staff'], $exam));
test('admin may edit any exam; student never', canEditExam(['id' => 1, 'role' => 'admin'], $exam) && !canEditExam(['id' => 7, 'role' => 'student'], $exam));

// Grading logic
$mcq = ['question_type' => 'mcq', 'correct_answer' => '2', 'marks' => '3'];
test('mcq correct option awards marks', gradeAnswer($mcq, '2') === [true, 3.0]);
test('mcq wrong option awards zero', gradeAnswer($mcq, '1') === [false, 0.0]);
test('unanswered awards zero', gradeAnswer($mcq, null) === [false, 0.0] && gradeAnswer($mcq, '  ') === [false, 0.0]);
test('true/false is case-insensitive', gradeAnswer(['question_type' => 'true_false', 'correct_answer' => 'true', 'marks' => 1], 'TRUE')[0] === true);
$sa = ['question_type' => 'short_answer', 'correct_answer' => 'Continuous Integration|CI', 'marks' => 2];
test('short answer ignores case and extra spaces', gradeAnswer($sa, '  continuous   integration ')[0] === true);
test('short answer accepts alternatives', gradeAnswer($sa, 'ci')[0] === true && gradeAnswer($sa, 'continuous delivery')[0] === false);
test('percentScore and hasPassed', percentScore(7, 8) === 87.5 && percentScore(1, 0) === 0.0 && hasPassed(50.0, 50) && !hasPassed(49.9, 50));
test('score bands', scoreBand(0) === '0-39' && scoreBand(39.9) === '0-39' && scoreBand(40) === '40-49' && scoreBand(89.9) === '80-89' && scoreBand(100) === '90-100');

// Question / exam validation
[$q, $e] = validateQuestion(['question_type' => 'mcq', 'prompt' => 'Q?', 'options' => ['a', 'b', 'c'], 'correct_answer' => '1', 'marks' => 2]);
test('valid mcq accepted', $e === null && $q['options'] === ['a', 'b', 'c']);
test('mcq needs 2+ options', validateQuestion(['question_type' => 'mcq', 'prompt' => 'Q', 'options' => ['a'], 'correct_answer' => '0'])[1] !== null);
test('mcq correct index must exist', validateQuestion(['question_type' => 'mcq', 'prompt' => 'Q', 'options' => ['a', 'b'], 'correct_answer' => '5'])[1] !== null);
test('true/false answer must be true|false', validateQuestion(['question_type' => 'true_false', 'prompt' => 'Q', 'correct_answer' => 'maybe'])[1] !== null);
test('question HTML is stripped', validateQuestion(['question_type' => 'short_answer', 'prompt' => '<script>x</script>Hi', 'correct_answer' => 'a'])[0]['prompt'] === 'xHi');
test('marks must be positive', validateQuestion(['question_type' => 'true_false', 'prompt' => 'Q', 'correct_answer' => 'true', 'marks' => 0])[1] !== null);
test('exam validation rejects bad duration/date', validateExamFields(['title' => 'T', 'duration_minutes' => 0], false)[1] !== null && validateExamFields(['title' => 'T', 'exam_date' => 'nope'], false)[1] !== null);
test('partial exam validation only checks present keys', validateExamFields(['status' => 'closed'], true)[0] === ['status' => 'closed']);

// Essay questions, shuffling, import helpers
test('essay needs only prompt and marks', validateQuestion(['question_type' => 'essay', 'prompt' => 'Discuss BFS', 'marks' => 5])[1] === null);
test('essay is a manual type', isManualType(['question_type' => 'essay']) && !isManualType(['question_type' => 'mcq']));
$qsList = array_map(fn($i) => ['id' => $i], range(1, 12));
test('shuffle is deterministic per attempt', orderQuestions($qsList, true, 7) === orderQuestions($qsList, true, 7));
test('shuffle differs between attempts and keeps all questions', orderQuestions($qsList, true, 7) !== orderQuestions($qsList, true, 8) && count(orderQuestions($qsList, true, 7)) === 12 && orderQuestions($qsList, false, 7) === $qsList);
test('shuffle flag is validated as a boolean', validateExamFields(['shuffle_questions' => 'false'], true)[0] === ['shuffle_questions' => '0'] && validateExamFields(['shuffle_questions' => true], true)[0] === ['shuffle_questions' => '1']);

// Files
test('upload MIME allow-list', isset(UPLOAD_MIME['image/png']) && !isset(UPLOAD_MIME['text/html']) && !isset(UPLOAD_MIME['application/x-php']));
test('csv formula injection neutralised', csvSafe('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")" && csvSafe('Sara') === 'Sara');

// Database design
$sql = ''; foreach (glob(__DIR__ . '/../supabase/migrations/*.sql') as $f) $sql .= file_get_contents($f);
test('schema defines twelve entities', substr_count($sql, 'CREATE TABLE IF NOT EXISTS') === 12);
test('schema enforces foreign keys', substr_count($sql, 'REFERENCES') >= 12);
test('RLS enabled on every table', substr_count($sql, 'ENABLE ROW LEVEL SECURITY') === 12);
test('every migration has a rollback script', count(glob(__DIR__ . '/../supabase/rollbacks/*.down.sql')) === count(glob(__DIR__ . '/../supabase/migrations/*.sql')));
test('API exposes health endpoint', str_contains(file_get_contents(__DIR__ . '/../api/index.php'), "'/health'"));

echo "\n{$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0);
