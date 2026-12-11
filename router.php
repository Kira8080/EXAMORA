<?php
// Router for PHP's built-in dev server:  php -S localhost:8000 router.php
// (Apache uses .htaccess instead.) Serves the API, then the built frontend from ./dist if present.
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
if (preg_match('#^/api(/|$)#', $uri)) { require __DIR__ . '/api/index.php'; return true; }
$file = __DIR__ . '/dist' . $uri;
if ($uri !== '/' && is_file($file)) { return false; }
$index = __DIR__ . '/dist/index.html';
if (is_file($index)) { header('Content-Type: text/html'); readfile($index); return true; }
http_response_code(404); echo 'Frontend not built. Run: cd frontend && npm run build';
