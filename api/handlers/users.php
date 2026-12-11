<?php
declare(strict_types=1);

function h_users_list(): never {
    requireRole(['admin']); [$page, $per, $off] = pageParams(10); $where = []; $p = [];
    if (in_array($_GET['role'] ?? '', ['admin', 'staff', 'student'], true)) { $where[] = 'role=?'; $p[] = $_GET['role']; }
    if (in_array($_GET['status'] ?? '', ['active', 'inactive', 'pending'], true)) { $where[] = 'status=?'; $p[] = $_GET['status']; }
    if (($_GET['q'] ?? '') !== '') { $where[] = '(name ILIKE ? OR email ILIKE ?)'; $p[] = $l = likePattern((string)$_GET['q']); $p[] = $l; }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $total = (int)qv("SELECT COUNT(*) FROM users $w", $p);
    pageResponse(qa("SELECT id,name,email,role,status,created_at,last_login_at FROM users $w ORDER BY created_at DESC, id DESC LIMIT $per OFFSET $off", $p), $total, $page, $per);
}
function h_user_create(): never {
    requireRole(['admin']); $d = requestData();
    $name = cleanText((string)($d['name'] ?? ''), 100); $email = strtolower(trim((string)($d['email'] ?? ''))); $pw = (string)($d['password'] ?? ''); $role = (string)($d['role'] ?? 'staff');
    if ($name === '' || !validEmail($email)) fail('Enter a valid name and email', 422);
    if (!validPassword($pw)) fail('Password must be at least 8 characters and include letters and numbers', 422);
    if (!in_array($role, ['admin', 'staff', 'student'], true)) fail('Invalid role', 422);
    try { $id = (int)qv('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?) RETURNING id', [$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role]); }
    catch (PDOException $e) { if (($e->errorInfo[0] ?? '') === '23505') fail('This email is already registered', 409); throw $e; }
    jsonResponse(['message' => 'User created', 'id' => $id], 201);
}
function h_user_update(string $id): never {
    $admin = requireRole(['admin']); $d = requestData(); $id = (int)$id;
    if (!qv('SELECT 1 FROM users WHERE id=?', [$id])) fail('User not found', 404);
    if ($id === (int)$admin['id']) fail('You cannot change your own role or status', 409);
    $sets = []; $p = [];
    if (isset($d['role'])) { if (!in_array($d['role'], ['admin', 'staff', 'student'], true)) fail('Invalid role', 422); $sets[] = 'role=?'; $p[] = $d['role']; }
    if (isset($d['status'])) { if (!in_array($d['status'], ['active', 'inactive'], true)) fail('Invalid status', 422); $sets[] = 'status=?'; $p[] = $d['status']; }
    if (isset($d['password'])) { if (!validPassword((string)$d['password'])) fail('Password must be at least 8 characters and include letters and numbers', 422); $sets[] = 'password_hash=?'; $p[] = password_hash((string)$d['password'], PASSWORD_DEFAULT); $sets[] = 'failed_logins=0'; $sets[] = 'locked_until=NULL'; }
    if (!$sets) fail('Nothing to update', 422);
    $p[] = $id; qx('UPDATE users SET ' . implode(',', $sets) . ' WHERE id=?', $p);
    jsonResponse(['message' => 'User updated']);
}
