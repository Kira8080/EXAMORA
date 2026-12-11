<?php
declare(strict_types=1);
// File storage: Supabase Storage (private bucket, service-role key) when configured, local disk otherwise.
const UPLOAD_MAX_BYTES = 2 * 1024 * 1024;
const UPLOAD_MIME = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

function supabaseStorageConfigured(): bool { return getenv('SUPABASE_URL') && getenv('SUPABASE_SERVICE_KEY'); }
function supabaseBucket(): string { return getenv('SUPABASE_BUCKET') ?: 'examora-uploads'; }
function supabaseObjectUrl(string $path): string { return rtrim((string)getenv('SUPABASE_URL'), '/') . '/storage/v1/object/' . supabaseBucket() . '/' . implode('/', array_map('rawurlencode', explode('/', $path))); }

function httpJson(string $method, string $url, $body, array $headers): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => $body]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$code, (string)$raw];
}
/** Stores bytes and returns the storage driver used. */
function storeFile(string $tmpFile, string $path, string $mime): string {
    if (supabaseStorageConfigured()) {
        [$code, $raw] = httpJson('POST', supabaseObjectUrl($path), file_get_contents($tmpFile),
            ['Authorization: Bearer ' . getenv('SUPABASE_SERVICE_KEY'), 'Content-Type: ' . $mime, 'x-upsert: false']);
        if ($code < 200 || $code >= 300) throw new RuntimeException("Supabase Storage upload failed ($code): $raw");
        return 'supabase';
    }
    $dest = __DIR__ . '/../../uploads/' . $path; @mkdir(dirname($dest), 0775, true);
    if (!move_uploaded_file($tmpFile, $dest) && !copy($tmpFile, $dest)) throw new RuntimeException('Could not save file');
    return 'local';
}
/** Returns a short-lived signed URL (supabase) or null (local files are streamed by the API). */
function signedFileUrl(string $path): ?string {
    if (!supabaseStorageConfigured()) return null;
    $url = rtrim((string)getenv('SUPABASE_URL'), '/') . '/storage/v1/object/sign/' . supabaseBucket() . '/' . implode('/', array_map('rawurlencode', explode('/', $path)));
    [$code, $raw] = httpJson('POST', $url, json_encode(['expiresIn' => 60]), ['Authorization: Bearer ' . getenv('SUPABASE_SERVICE_KEY'), 'Content-Type: application/json']);
    $j = json_decode($raw, true);
    if ($code !== 200 || empty($j['signedURL'])) throw new RuntimeException("Could not sign URL ($code)");
    return rtrim((string)getenv('SUPABASE_URL'), '/') . '/storage/v1' . $j['signedURL'];
}
