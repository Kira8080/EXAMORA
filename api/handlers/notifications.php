<?php
declare(strict_types=1);

function h_notifications_list(): never {
    $u = requireAuth(); [$page, $per, $off] = pageParams(15);
    $where = 'user_id=?'; $p = [$u['id']];
    if (($_GET['unread'] ?? '') === '1') $where .= ' AND is_read=false';
    $total = (int)qv("SELECT COUNT(*) FROM notifications WHERE $where", $p);
    $rows = qa("SELECT id,title,body,type,is_read,created_at FROM notifications WHERE $where ORDER BY id DESC LIMIT $per OFFSET $off", $p);
    foreach ($rows as &$r) $r['is_read'] = (bool)$r['is_read'];
    jsonResponse(['data' => $rows, 'unread_count' => (int)qv('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=false', [$u['id']]),
        'latest_id' => (int)qv('SELECT COALESCE(MAX(id),0) FROM notifications WHERE user_id=?', [$u['id']]),
        'meta' => ['page' => $page, 'per_page' => $per, 'total' => $total, 'pages' => max(1, (int)ceil($total / $per))]]);
}
function h_notifications_read(): never {
    $u = requireAuth(); $ids = array_values(array_filter(array_map('intval', (array)(requestData()['ids'] ?? []))));
    if ($ids) qx('UPDATE notifications SET is_read=true WHERE user_id=? AND id = ANY(?::bigint[])', [$u['id'], '{' . implode(',', $ids) . '}']);
    else qx('UPDATE notifications SET is_read=true WHERE user_id=?', [$u['id']]);
    jsonResponse(['message' => 'Marked as read']);
}
/** Server-Sent Events: pushes new notifications in real time. Connection lasts ~25 s; EventSource reconnects automatically. */
function h_notifications_stream(): never {
    $u = requireAuth(); session_write_close(); // release the session lock so other requests are not blocked
    header('Content-Type: text/event-stream'); header('Cache-Control: no-cache'); header('X-Accel-Buffering: no');
    while (ob_get_level()) ob_end_flush();
    set_time_limit(40);
    $last = max((int)($_SERVER['HTTP_LAST_EVENT_ID'] ?? 0), (int)($_GET['after'] ?? 0));
    if ($last === 0) $last = (int)qv('SELECT COALESCE(MAX(id),0) FROM notifications WHERE user_id=?', [$u['id']]);
    echo "retry: 3000\n\n"; flush();
    $end = time() + 25;
    while (time() < $end && !connection_aborted()) {
        $rows = qa('SELECT id,title,body,type,created_at FROM notifications WHERE user_id=? AND id>? ORDER BY id LIMIT 20', [$u['id'], $last]);
        foreach ($rows as $r) { $last = (int)$r['id']; echo "id: $last\nevent: notification\ndata: " . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n\n"; }
        if (!$rows) echo ": keepalive\n\n";
        flush(); sleep(2);
    }
    exit;
}
