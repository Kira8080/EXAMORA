<?php
// Minimal fake of the Supabase Storage REST API (used only by tests/storage_test.php).
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); $method = $_SERVER['REQUEST_METHOD'];
$store = sys_get_temp_dir() . '/mock_supabase_store'; @mkdir($store, 0777, true);
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
header('Content-Type: application/json');
if ($method !== 'GET' && $auth !== 'Bearer svc-test-key') { http_response_code(401); echo json_encode(['error' => 'bad key']); return true; }
if ($method === 'POST' && preg_match('#^/storage/v1/object/sign/([^/]+)/(.+)$#', $uri, $m)) {
    $body = json_decode(file_get_contents('php://input'), true);
    if (empty($body['expiresIn'])) { http_response_code(400); echo '{}'; return true; }
    echo json_encode(['signedURL' => "/object/sign/{$m[1]}/{$m[2]}?token=abc"]); return true;
}
if ($method === 'POST' && preg_match('#^/storage/v1/object/([^/]+)/(.+)$#', $uri, $m)) {
    $f = $store . '/' . md5(urldecode($m[2])); file_put_contents($f, file_get_contents('php://input')); file_put_contents("$f.type", $_SERVER['CONTENT_TYPE'] ?? '');
    echo json_encode(['Key' => $m[1] . '/' . $m[2]]); return true;
}
if ($method === 'GET' && preg_match('#^/storage/v1/object/sign/([^/]+)/(.+)$#', $uri, $m) && ($_GET['token'] ?? '') === 'abc') {
    $f = $store . '/' . md5(urldecode($m[2])); if (!is_file($f)) { http_response_code(404); echo '{}'; return true; }
    header('Content-Type: ' . file_get_contents("$f.type")); readfile($f); return true;
}
http_response_code(404); echo json_encode(['error' => 'unhandled ' . $method . ' ' . $uri]);
