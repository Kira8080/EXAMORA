<?php
declare(strict_types=1);
// Verifies the Supabase Storage integration against a local fake of the Storage API.
//   php tests/storage_test.php        (needs DATABASE_URL, a migrated + seeded database)
$root = dirname(__DIR__); $pass = 0; $fail = 0;
function check(string $n, bool $ok, string $x = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '[PASS] ' : '[FAIL] ') . $n . ($ok ? '' : "  <- $x") . "\n"; }
$env = array_merge(getenv(), ['SUPABASE_URL' => 'http://127.0.0.1:8097', 'SUPABASE_SERVICE_KEY' => 'svc-test-key', 'SUPABASE_BUCKET' => 'examora-uploads', 'TRUST_PROXY' => '1', 'PHP_CLI_SERVER_WORKERS' => '3']);
$spawn = fn(string $cmd, array $e) => proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p, $root, $e);
$localBefore = count(glob($root . '/uploads/*/*') ?: []);
$mock = $spawn('php -S 127.0.0.1:8097 tests/mock_supabase.php', $env); $api = $spawn('php -S 127.0.0.1:8098 router.php', $env); usleep(1500000);
$base = 'http://127.0.0.1:8098/api/v1'; $jar = tempnam(sys_get_temp_dir(), 'j'); $csrf = '';
function call(string $m, string $path, $body = null, bool $json = true, bool $follow = false): array {
    global $base, $jar, $csrf; $ch = curl_init($base . $path); $h = ['X-Forwarded-For: 10.77.' . random_int(1, 250) . '.' . random_int(1, 250), 'X-CSRF-Token: ' . $csrf];
    if ($json && $body !== null) $h[] = 'Content-Type: application/json';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CUSTOMREQUEST => $m, CURLOPT_HTTPHEADER => $h, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_POSTFIELDS => $body === null ? null : ($json ? json_encode($body) : $body)]);
    $raw = (string)curl_exec($ch); $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $head = substr($raw, 0, $hs); $bodyOut = substr($raw, $hs); $j = json_decode($bodyOut, true) ?: []; if (!empty($j['csrf'])) $csrf = $j['csrf'];
    return [$code, $j, $bodyOut, $head];
}
call('GET', '/auth/csrf'); call('POST', '/auth/login', ['email' => 'student@examora.local', 'password' => 'Student12345']);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$f = tempnam(sys_get_temp_dir(), 'p') . '.png'; file_put_contents($f, $png);
[$c, $j] = call('POST', '/uploads', ['kind' => 'avatar', 'file' => new CURLFile($f, 'image/png', 'a.png')], false);
check('upload is accepted and reports supabase storage', $c === 201 && ($j['upload']['storage'] ?? '') === 'supabase', "$c " . json_encode($j)); $id = (int)($j['upload']['id'] ?? 0);
[$c, , , $head] = call('GET', "/uploads/$id", null, true, false);
check('download redirects (302) to a signed Supabase URL', $c === 302 && str_contains($head, 'Location: http://127.0.0.1:8097/storage/v1/object/sign/examora-uploads/') && str_contains($head, 'token=abc'), $head);
[$c, , $bytes] = call('GET', "/uploads/$id", null, true, true);
check('signed URL serves the original bytes', $c === 200 && $bytes === $png);
check('no file was written to local disk', count(glob($root . '/uploads/*/*') ?: []) === $localBefore);
$bad = $env; $bad['SUPABASE_SERVICE_KEY'] = 'wrong'; // storage failure must surface as 502, never a fake success
proc_terminate($api); usleep(500000); $api2 = $spawn('php -S 127.0.0.1:8099 router.php', $bad); $base = 'http://127.0.0.1:8099/api/v1'; $jar = tempnam(sys_get_temp_dir(), 'j'); usleep(1500000);
call('GET', '/auth/csrf'); call('POST', '/auth/login', ['email' => 'student@examora.local', 'password' => 'Student12345']);
[$c] = call('POST', '/uploads', ['kind' => 'avatar', 'file' => new CURLFile($f, 'image/png', 'a.png')], false);
check('storage errors return 502', $c === 502, (string)$c);
foreach ([$api ?? null, $api2 ?? null, $mock] as $pr) if ($pr) { $st = proc_get_status($pr); if ($st['running']) { shell_exec('pkill -P ' . (int)$st['pid'] . ' 2>/dev/null'); proc_terminate($pr); } }
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
