<?php
/**
 * Serves an attachment to the logged-in user. Files live in private/storage/
 * under random names; only types allowed at ingest are ever stored.
 */
declare(strict_types=1);
define('MAIL_APP', true);
require __DIR__ . '/private/lib.php';

require_login();

$st = db()->prepare('SELECT a.filename, a.mime, a.size, a.stored_name
                     FROM mail_attachments a JOIN mail_messages m ON m.id = a.message_id
                     WHERE a.id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$a = $st->fetch();

$path = $a ? STORAGE_DIR . '/' . $a['stored_name'] : '';
if (!$a || !preg_match('/^[a-f0-9]{64}$/', $a['stored_name']) || !is_file($path)) {
    http_response_code(404);
    exit('Attachment not found.');
}

$inline = str_starts_with($a['mime'], 'image/') || $a['mime'] === 'application/pdf' || $a['mime'] === 'text/plain';
$ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $a['filename']) ?: 'attachment';

private_headers();
header('Content-Type: ' . $a['mime'] . ($a['mime'] === 'text/plain' ? '; charset=utf-8' : ''));
header('Content-Length: ' . filesize($path));
header(sprintf('Content-Disposition: %s; filename="%s"; filename*=UTF-8\'\'%s',
    $inline ? 'inline' : 'attachment', $ascii, rawurlencode($a['filename'])));
if ($a['mime'] !== 'application/pdf') {
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
}
readfile($path);
