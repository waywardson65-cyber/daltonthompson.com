<?php
/**
 * Message actions: read/unread, archive, delete (to Trash), restore.
 */
declare(strict_types=1);
define('MAIL_APP', true);
require __DIR__ . '/private/lib.php';

require_login();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}
check_csrf();

$id = (int)($_POST['id'] ?? 0);
$op = (string)($_POST['op'] ?? '');
$box = in_array($_POST['box'] ?? '', ['inbox', 'archive', 'trash'], true) ? $_POST['box'] : 'inbox';

$sql = [
    'read' => 'UPDATE mail_messages SET is_read = 1 WHERE id = ?',
    'unread' => 'UPDATE mail_messages SET is_read = 0 WHERE id = ?',
    'archive' => 'UPDATE mail_messages SET is_archived = 1 WHERE id = ?',
    'unarchive' => 'UPDATE mail_messages SET is_archived = 0 WHERE id = ?',
    'delete' => 'UPDATE mail_messages SET deleted_at = UTC_TIMESTAMP() WHERE id = ?',
    'restore' => 'UPDATE mail_messages SET deleted_at = NULL WHERE id = ?',
][$op] ?? null;

if ($sql === null || $id <= 0) {
    http_response_code(400);
    exit('Unknown action.');
}
db()->prepare($sql)->execute([$id]);

header('Location: index.php?box=' . urlencode($box));
