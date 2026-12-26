<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_all_read') {
        db()->exec('UPDATE notifications SET is_read = 1 WHERE is_read = 0');
        json_response(['ok' => true]);
    }
    if ($action === 'mark_read' && isset($_POST['id'])) {
        db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = ?')->execute([(int)$_POST['id']]);
        json_response(['ok' => true]);
    }
}

$rows = db()->query('SELECT * FROM notifications ORDER BY is_read ASC, created_at DESC LIMIT 15')->fetchAll();
json_response(['ok' => true, 'data' => $rows]);
