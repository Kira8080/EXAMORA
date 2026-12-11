<?php
declare(strict_types=1);
// Pure quiz logic (no database): question validation, grading, scoring. Unit-tested in tests/run.php.

function normalizeAnswer(string $s): string { return preg_replace('/\s+/u', ' ', mb_strtolower(trim($s))); }

/** @return array{0:bool,1:float} [is_correct, awarded_marks] */
function gradeAnswer(array $q, ?string $answer): array {
    if ($answer === null || trim($answer) === '') return [false, 0.0];
    $correct = (string)($q['correct_answer'] ?? '');
    if (($q['question_type'] ?? '') === 'short_answer') {            // several accepted answers may be separated by |
        $ok = in_array(normalizeAnswer($answer), array_map('normalizeAnswer', explode('|', $correct)), true);
    } else {                                                         // mcq (option index) and true_false
        $ok = normalizeAnswer($answer) === normalizeAnswer($correct);
    }
    return [$ok, $ok ? (float)$q['marks'] : 0.0];
}
function isManualType(array $q): bool { return ($q['question_type'] ?? '') === 'essay'; }
/** Deterministic per-attempt shuffle (same order on every request for the same attempt). */
function orderQuestions(array $questions, bool $shuffle, int $seed): array {
    if (!$shuffle) return $questions;
    usort($questions, fn($a, $b) => strcmp(md5($seed . '-' . $a['id']), md5($seed . '-' . $b['id'])));
    return $questions;
}
function percentScore(float $score, float $total): float { return $total > 0 ? round($score / $total * 100, 1) : 0.0; }
function hasPassed(float $pct, int $passingPercent): bool { return $pct >= $passingPercent; }
function scoreBand(float $pct): string {
    foreach ([[40, '0-39'], [50, '40-49'], [60, '50-59'], [70, '60-69'], [80, '70-79'], [90, '80-89']] as [$lim, $label]) if ($pct < $lim) return $label;
    return '90-100';
}

/** @return array{0:?array,1:?string} [clean question, error message] */
function validateQuestion(array $d): array {
    $type = (string)($d['question_type'] ?? 'mcq');
    if (!in_array($type, ['mcq', 'true_false', 'short_answer', 'essay'], true)) return [null, 'Invalid question type'];
    $prompt = cleanText((string)($d['prompt'] ?? ''), 1000);
    if ($prompt === '') return [null, 'Question text is required'];
    $marks = (float)($d['marks'] ?? 1);
    if ($marks <= 0 || $marks > 100) return [null, 'Marks must be between 0 and 100'];
    $options = null; $correct = trim((string)($d['correct_answer'] ?? ''));
    if ($type === 'mcq') {
        $opts = array_values(array_filter(array_map(fn($o) => cleanText((string)$o, 300), (array)($d['options'] ?? [])), fn($o) => $o !== ''));
        if (count($opts) < 2 || count($opts) > 6) return [null, 'Multiple choice needs 2 to 6 options'];
        if (!ctype_digit($correct) || (int)$correct >= count($opts)) return [null, 'Choose the correct option'];
        $options = $opts;
    } elseif ($type === 'true_false') {
        $correct = strtolower($correct);
        if (!in_array($correct, ['true', 'false'], true)) return [null, 'Correct answer must be true or false'];
    } elseif ($type === 'essay') {
        $correct = cleanText($correct, 1000); // optional model answer / grading notes (staff only)
    } else {
        $correct = cleanText($correct, 300);
        if ($correct === '') return [null, 'Provide the accepted answer'];
    }
    return [['question_type' => $type, 'prompt' => $prompt, 'options' => $options, 'correct_answer' => $correct, 'marks' => $marks], null];
}

/** Validates exam fields. $partial=true validates only the keys that are present (PATCH). */
function validateExamFields(array $d, bool $partial): array {
    $out = [];
    if (!$partial || array_key_exists('title', $d)) { $t = cleanText((string)($d['title'] ?? ''), 180); if ($t === '') return [null, 'Exam title is required']; $out['title'] = $t; }
    if (!$partial || array_key_exists('duration_minutes', $d)) { $m = (int)($d['duration_minutes'] ?? 60); if ($m < 1 || $m > 600) return [null, 'Duration must be 1 to 600 minutes']; $out['duration_minutes'] = $m; }
    if (!$partial || array_key_exists('passing_percent', $d)) { $p = (int)($d['passing_percent'] ?? 50); if ($p < 0 || $p > 100) return [null, 'Passing percent must be 0 to 100']; $out['passing_percent'] = $p; }
    if (!$partial || array_key_exists('status', $d)) { $s = (string)($d['status'] ?? 'draft'); if (!in_array($s, ['draft', 'published', 'closed'], true)) return [null, 'Invalid status']; $out['status'] = $s; }
    if (array_key_exists('exam_date', $d)) {
        $raw = trim((string)$d['exam_date']);
        if ($raw === '') $out['exam_date'] = null;
        else { $ts = strtotime($raw); if ($ts === false) return [null, 'Invalid exam date']; $out['exam_date'] = gmdate('Y-m-d H:i:s', $ts); }
    } elseif (!$partial) $out['exam_date'] = null;
    if (array_key_exists('shuffle_questions', $d)) $out['shuffle_questions'] = filter_var($d['shuffle_questions'], FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
    if (array_key_exists('course_code', $d)) $out['course_code'] = cleanText((string)$d['course_code'], 30);
    return [$out, null];
}
