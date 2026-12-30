<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_all_read') {
        db()->exec('UPDATE notifications SET is_read = 1 WHERE is_read = 0');
        json_response(['ok' => true, 'unread_count' => 0]);
    }
    if ($action === 'mark_read' && isset($_POST['id'])) {
        db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = ?')->execute([(int)$_POST['id']]);
        $unread = (int)db()->query('SELECT COUNT(*) FROM notifications WHERE is_read = 0')->fetchColumn();
        json_response(['ok' => true, 'unread_count' => $unread]);
    }
    if ($action === 'delete' && isset($_POST['id'])) {
        db()->prepare('DELETE FROM notifications WHERE id = ?')->execute([(int)$_POST['id']]);
        $unread = (int)db()->query('SELECT COUNT(*) FROM notifications WHERE is_read = 0')->fetchColumn();
        json_response(['ok' => true, 'unread_count' => $unread]);
    }
}

$rows = db()->query('SELECT * FROM notifications ORDER BY is_read ASC, created_at DESC LIMIT 15')->fetchAll();
$unread = (int)db()->query('SELECT COUNT(*) FROM notifications WHERE is_read = 0')->fetchColumn();
json_response(['ok' => true, 'unread_count' => $unread, 'data' => $rows]);
