<?php
declare(strict_types=1);

function h_upload_create(): never {
    $u = requireAuth(); rateLimit('upload', 30, 3600);
    $kind = (string)($_POST['kind'] ?? 'avatar');
    if (!in_array($kind, ['avatar', 'exam_material'], true)) fail('Invalid upload kind', 422);
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) fail('No file received', 422);
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > UPLOAD_MAX_BYTES) fail('File too large (max 2 MB)', 413);
    if ($f['error'] !== UPLOAD_ERR_OK) fail('Upload failed', 400);
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); // real content type, not the client-supplied one
    if (!isset(UPLOAD_MIME[$mime])) fail('Only PNG, JPEG, WebP images or PDF files are allowed', 415);
    $examId = null;
    if ($kind === 'avatar') { if ($mime === 'application/pdf') fail('Avatar must be an image', 415); }
    else { requireRole(['admin', 'staff']); $examId = (int)($_POST['exam_id'] ?? 0); editableExam($u, $examId); }
    $path = $u['id'] . '/' . bin2hex(random_bytes(16)) . '.' . UPLOAD_MIME[$mime];
    try { $storage = storeFile($f['tmp_name'], $path, $mime); } catch (Throwable $e) { error_log((string)$e); fail('Could not store the file', 502); }
    $id = (int)qv('INSERT INTO uploads(owner_id,exam_id,kind,original_name,mime,size_bytes,storage,path) VALUES(?,?,?,?,?,?,?,?) RETURNING id',
        [$u['id'], $examId, $kind, cleanText(basename((string)$f['name']), 200) ?: 'file', $mime, (int)$f['size'], $storage, $path]);
    if ($kind === 'avatar') qx('UPDATE users SET avatar_upload_id=? WHERE id=?', [$id, $u['id']]);
    jsonResponse(['message' => 'Uploaded', 'upload' => ['id' => $id, 'kind' => $kind, 'mime' => $mime, 'size_bytes' => (int)$f['size'], 'storage' => $storage]], 201);
}
function h_upload_get(string $id): never {
    $u = requireAuth(); $f = q1('SELECT * FROM uploads WHERE id=?', [(int)$id]); if (!$f) fail('File not found', 404);
    $ok = $u['role'] === 'admin' || (int)$f['owner_id'] === (int)$u['id'] || $f['kind'] === 'avatar' || ($f['exam_id'] && visibleExam($u, (int)$f['exam_id']));
    if (!$ok) fail('File not found', 404);
    $signed = null;
    if ($f['storage'] === 'supabase') { try { $signed = signedFileUrl($f['path']); } catch (Throwable $e) { error_log((string)$e); fail('File storage unavailable', 502); } }
    if ($signed) { header('Location: ' . $signed, true, 302); exit; }
    $file = __DIR__ . '/../../uploads/' . $f['path'];
    if (!is_file($file)) fail('File not found', 404);
    header_remove('Content-Type'); header('Content-Type: ' . $f['mime']); header('Content-Length: ' . filesize($file));
    header('Content-Disposition: inline; filename="' . str_replace('"', '', $f['original_name']) . '"'); header('Cache-Control: private, max-age=300');
    readfile($file); exit;
}
function h_exam_materials(string $id): never {
    $u = requireAuth(); $e = visibleExam($u, (int)$id); if (!$e) fail('Exam not found', 404);
    [$page, $per, $off] = pageParams(20); $total = (int)qv("SELECT COUNT(*) FROM uploads WHERE exam_id=? AND kind='exam_material'", [$e['id']]);
    $rows = qa("SELECT id,original_name,mime,size_bytes,created_at FROM uploads WHERE exam_id=? AND kind='exam_material' ORDER BY id DESC LIMIT $per OFFSET $off", [$e['id']]);
    jsonResponse(['materials' => $rows, 'meta' => ['page' => $page, 'per_page' => $per, 'total' => $total, 'pages' => max(1, (int)ceil($total / $per))]]);
}
