<?php
declare(strict_types=1);
const LOCK_AFTER = 5;      // failed password attempts before the account is locked
const LOCK_MINUTES = 15;

function h_health(): never {
    try { db()->query('SELECT 1'); $ok = true; } catch (Throwable $e) { error_log((string)$e); $ok = false; }
    jsonResponse(['status' => $ok ? 'ok' : 'degraded', 'database' => $ok ? 'up' : 'down', 'service' => 'EXAMORA API', 'version' => '1.1.0', 'time' => gmdate('c')], $ok ? 200 : 503);
}
function h_csrf(): never { $_SESSION['csrf'] = bin2hex(random_bytes(32)); jsonResponse(['csrf' => $_SESSION['csrf']]); }

function startSession(array $u): array {
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int)$u['id']]; $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'], 'avatar_upload_id' => $u['avatar_upload_id'] ?? null];
}
function h_register(): never {
    rateLimit('register', (int)(getenv('RATE_LIMIT_REGISTER') ?: 5), 3600); $d = requestData();
    $name = cleanText((string)($d['name'] ?? ''), 100); $email = strtolower(trim((string)($d['email'] ?? ''))); $password = (string)($d['password'] ?? ''); $role = (string)($d['role'] ?? 'student');
    if ($name === '' || !validEmail($email)) fail('Enter a valid name and email', 422);
    if (!validPassword($password)) fail('Password must be at least 8 characters and include letters and numbers', 422);
    if (!canSelfRegisterRole($role)) fail('This role cannot be self-registered', 403);
    try { $id = (int)qv('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?) RETURNING id', [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]); }
    catch (PDOException $e) { if (($e->errorInfo[0] ?? '') === '23505') fail('This email is already registered', 409); throw $e; }
    $user = startSession(['id' => $id, 'name' => $name, 'email' => $email, 'role' => $role]);
    jsonResponse(['message' => 'Account created', 'user' => $user, 'csrf' => $_SESSION['csrf']], 201);
}
function h_login(): never {
    rateLimit('login', (int)(getenv('RATE_LIMIT_LOGIN') ?: 10), 300); $d = requestData();
    $email = strtolower(trim((string)($d['email'] ?? ''))); $password = (string)($d['password'] ?? '');
    if (!validEmail($email) || $password === '') fail('Email and password are required', 422);
    $u = q1('SELECT id,name,email,password_hash,role,status,avatar_upload_id,failed_logins,locked_until,(locked_until > now()) AS is_locked,CEIL(EXTRACT(EPOCH FROM (locked_until - now()))/60) AS lock_minutes FROM users WHERE email=? LIMIT 1', [$email]);
    if ($u && $u['is_locked']) fail('Too many failed attempts. This account is locked for ' . max(1, (int)$u['lock_minutes']) . ' more minute(s).', 429);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        if ($u) qx('UPDATE users SET locked_until=CASE WHEN failed_logins+1 >= ? THEN now() + (? * interval \'1 minute\') ELSE locked_until END, failed_logins=CASE WHEN failed_logins+1 >= ? THEN 0 ELSE failed_logins+1 END WHERE id=?', [LOCK_AFTER, LOCK_MINUTES, LOCK_AFTER, $u['id']]);
        fail('Incorrect email or password', 401);
    }
    if ($u['status'] !== 'active') fail('This account is inactive. Contact an administrator.', 403);
    $user = startSession($u);
    qx('UPDATE users SET last_login_at=now(), failed_logins=0, locked_until=NULL WHERE id=?', [$u['id']]);
    jsonResponse(['user' => $user, 'csrf' => $_SESSION['csrf']]);
}
function h_logout(): never { requireAuth(); $_SESSION = []; session_destroy(); jsonResponse(['message' => 'Signed out']); }
function h_me(): never { jsonResponse(['user' => requireAuth(), 'csrf' => $_SESSION['csrf'] ?? null]); }

function h_change_password(): never {
    $u = requireAuth(); rateLimit('password', 10, 3600); $d = requestData();
    $hash = (string)qv('SELECT password_hash FROM users WHERE id=?', [$u['id']]);
    if (!password_verify((string)($d['current_password'] ?? ''), $hash)) fail('Current password is incorrect', 403);
    $new = (string)($d['new_password'] ?? '');
    if (!validPassword($new)) fail('Password must be at least 8 characters and include letters and numbers', 422);
    if ($new === (string)$d['current_password']) fail('Choose a password different from the current one', 422);
    qx('UPDATE users SET password_hash=? WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
    session_regenerate_id(true); $_SESSION['csrf'] = bin2hex(random_bytes(32));
    jsonResponse(['message' => 'Password changed', 'csrf' => $_SESSION['csrf']]);
}
