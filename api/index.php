<?php
declare(strict_types=1);
// EXAMORA REST API v1 — front controller. Routes: /api/v1/... (legacy ?route=/... still accepted).
require __DIR__ . '/bootstrap.php';
foreach (['auth', 'exams', 'attempts', 'courses', 'analytics', 'users', 'notifications', 'uploads', 'jobs'] as $h) require_once __DIR__ . "/handlers/$h.php";
require_once __DIR__ . '/lib/jobs.php';

$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = isset($_GET['route']) ? (string)$_GET['route'] : (string)preg_replace('#^.*?/api(?:/index\.php)?(?:/v1)?(?=/|$)#', '', $uri);
$path = '/' . trim($path, '/');

// [method, regex, handler]
$routes = [
    ['GET', '/health', 'h_health'],
    ['GET', '/auth/csrf', 'h_csrf'], ['POST', '/auth/register', 'h_register'], ['POST', '/auth/login', 'h_login'], ['POST', '/auth/logout', 'h_logout'], ['POST', '/auth/password', 'h_change_password'], ['GET', '/auth/me', 'h_me'],
    ['GET', '/exams', 'h_exams_list'], ['POST', '/exams', 'h_exam_create'],
    ['GET', '/exams/(\d+)', 'h_exam_get'], ['PATCH', '/exams/(\d+)', 'h_exam_update'], ['DELETE', '/exams/(\d+)', 'h_exam_delete'],
    ['POST', '/exams/(\d+)/questions', 'h_question_create'], ['POST', '/exams/(\d+)/questions/import', 'h_question_import'], ['PATCH', '/questions/(\d+)', 'h_question_update'], ['DELETE', '/questions/(\d+)', 'h_question_delete'],
    ['POST', '/exams/(\d+)/start', 'h_attempt_start'], ['GET', '/exams/(\d+)/results', 'h_exam_results'], ['GET', '/exams/(\d+)/materials', 'h_exam_materials'],
    ['GET', '/submissions/mine', 'h_attempts_mine'], ['GET', '/submissions/(\d+)', 'h_attempt_get'],
    ['PUT', '/submissions/(\d+)/answers', 'h_attempt_save'], ['POST', '/submissions/(\d+)/submit', 'h_attempt_submit'], ['PUT', '/submissions/(\d+)/grade', 'h_attempt_grade'],
    ['GET', '/courses', 'h_courses_list'], ['POST', '/courses', 'h_course_create'], ['PATCH', '/courses/(\d+)', 'h_course_update'],
    ['POST', '/courses/(\d+)/students/(\d+)/approve', 'h_course_approve'], ['DELETE', '/courses/(\d+)/students/(\d+)', 'h_course_remove'],
    ['POST', '/courses/(\d+)/enroll', 'h_course_enroll'], ['DELETE', '/courses/(\d+)/enroll', 'h_course_unenroll'], ['GET', '/courses/(\d+)/students', 'h_course_students'],
    ['GET', '/analytics/overview', 'h_analytics_overview'], ['GET', '/analytics/me', 'h_analytics_me'],
    ['GET', '/users', 'h_users_list'], ['POST', '/users', 'h_user_create'], ['PATCH', '/users/(\d+)', 'h_user_update'],
    ['GET', '/notifications', 'h_notifications_list'], ['POST', '/notifications/read', 'h_notifications_read'], ['GET', '/notifications/stream', 'h_notifications_stream'],
    ['POST', '/uploads', 'h_upload_create'], ['GET', '/uploads/(\d+)', 'h_upload_get'],
    ['POST', '/jobs/reports', 'h_job_report'], ['POST', '/jobs/run', 'h_jobs_run'], ['GET', '/jobs', 'h_jobs_list'], ['GET', '/jobs/(\d+)', 'h_job_get'], ['GET', '/jobs/(\d+)/download', 'h_job_download'],
];

try {
    $matched = null; $pathExists = false;
    foreach ($routes as [$m, $pattern, $handler]) {
        if (!preg_match('#^' . $pattern . '$#', $path, $mm)) continue;
        $pathExists = true;
        if ($m === $method) { $matched = [$handler, array_slice($mm, 1)]; break; }
    }
    if (!$matched) fail($pathExists ? 'Method not allowed' : 'Endpoint not found', $pathExists ? 405 : 404);
    if ($matched[0] !== 'h_health' && $matched[0] !== 'h_notifications_stream') rateLimit('api', (int)(getenv('RATE_LIMIT_API') ?: 300), 60);
    csrfCheck();
    ($matched[0])(...$matched[1]);
} catch (Throwable $e) { error_log((string)$e); fail('Server error. Check the application log.', 500); }
