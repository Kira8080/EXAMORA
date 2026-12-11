<?php
declare(strict_types=1);
// ---- Response / input helpers -------------------------------------------------
function jsonResponse(array $data, int $status = 200): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function fail(string $msg, int $status = 400): never { jsonResponse(['error' => $msg], $status); }
function requestData(): array { $raw = file_get_contents('php://input'); if (!$raw) return []; $data = json_decode($raw, true); if (!is_array($data)) fail('Invalid JSON body', 400); return $data; }

// ---- Validation / sanitisation (pure functions, unit-tested) -------------------
function validEmail(string $email): bool { return (bool)filter_var($email, FILTER_VALIDATE_EMAIL); }
function validPassword(string $password): bool { return strlen($password) >= 8 && preg_match('/[A-Za-z]/', $password) && preg_match('/[0-9]/', $password); }
function cleanText(string $value, int $max = 180): string { $value = trim(strip_tags($value)); return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max); }
function validCourseCode(string $c): bool { return (bool)preg_match('/^[A-Za-z0-9-]{2,30}$/', $c); }

// ---- Authorisation policy (pure functions, unit-tested) ------------------------
function canSelfRegisterRole(string $role): bool { return in_array($role, ['student', 'staff'], true); }
function canManageExams(string $role): bool { return in_array($role, ['admin', 'staff'], true); }
function canViewUserDirectory(string $role): bool { return $role === 'admin'; }
function canEditExam(array $user, array $exam): bool { return $user['role'] === 'admin' || ($user['role'] === 'staff' && (int)$exam['created_by'] === (int)$user['id']); }

// ---- Session user (re-read from the DB so suspensions / role changes apply at once) ----
function currentUser(): ?array {
    static $cache = null; static $loaded = false;
    if ($loaded) return $cache;
    $loaded = true;
    $id = $_SESSION['user']['id'] ?? null;
    if (!$id) return $cache = null;
    $r = q1('SELECT id,name,email,role,status,avatar_upload_id FROM users WHERE id=?', [$id]);
    if (!$r || $r['status'] !== 'active') { $_SESSION['user'] = null; return $cache = null; }
    unset($r['status']);
    return $cache = $r;
}
function requireAuth(): array { $u = currentUser(); if (!$u) fail('Authentication required', 401); return $u; }
function requireRole(array $roles): array { $u = requireAuth(); if (!in_array($u['role'], $roles, true)) fail('You do not have permission to perform this action', 403); return $u; }

// ---- CSRF + rate limiting (IP based, stored in the database) ---------------------
function csrfCheck(): void {
    if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'OPTIONS'], true)) return;
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) jsonResponse(['error' => 'Invalid security token. Refresh and try again.', 'code' => 'csrf_invalid'], 403); // 403, not 419: Apache turns non-standard codes into 500
}
function clientIp(): string {
    if (getenv('TRUST_PROXY') === '1' && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) { // last hop = address seen by our own proxy
        $parts = array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])); return (string)end($parts);
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
function rateLimit(string $bucket, int $limit, int $windowSeconds): void {
    $key = $bucket . '|' . clientIp();
    $n = (int)qv("SELECT COUNT(*) FROM rate_events WHERE bucket=? AND created_at > now() - (? * interval '1 second')", [$key, $windowSeconds]);
    if ($n >= $limit) { header('Retry-After: ' . $windowSeconds); fail('Too many requests. Try again shortly.', 429); }
    qx('INSERT INTO rate_events(bucket) VALUES(?)', [$key]);
    if (random_int(1, 100) === 1) qx("DELETE FROM rate_events WHERE created_at < now() - interval '2 hours'");
}

// ---- Pagination ------------------------------------------------------------------
function pageParams(int $defaultPer = 10): array {
    $page = max(1, (int)($_GET['page'] ?? 1)); $per = min(100, max(1, (int)($_GET['per_page'] ?? $defaultPer)));
    return [$page, $per, ($page - 1) * $per];
}
function pageResponse(array $rows, int $total, int $page, int $per, array $extra = []): never {
    jsonResponse(['data' => $rows, 'meta' => ['page' => $page, 'per_page' => $per, 'total' => $total, 'pages' => max(1, (int)ceil($total / $per))]] + $extra);
}
function likePattern(string $q): string { return '%' . addcslashes(cleanText($q, 80), '%_\\') . '%'; }
function notify(?int $userId, string $title, string $body, string $type = 'general'): void {
    if ($userId === null) return;
    qx('INSERT INTO notifications(user_id,title,body,type) VALUES(?,?,?,?)', [$userId, cleanText($title, 180), cleanText($body, 500), $type]);
}
