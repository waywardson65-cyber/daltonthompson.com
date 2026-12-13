<?php
/**
 * Receives approved messages from the Mail Guardian agent.
 *
 *   POST, JSON body
 *   X-Timestamp: unix seconds (must be within 5 minutes)
 *   X-Signature: hex(HMAC-SHA256(ingest_secret, timestamp . "." . body))
 *
 * Idempotent: re-sending the same msg_key returns the existing id.
 */
declare(strict_types=1);
define('MAIL_APP', true);
require __DIR__ . '/private/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function reply(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    reply(405, ['ok' => false, 'error' => 'POST only']);
}
if (cfg('require_https', true) && !is_https()) {
    reply(403, ['ok' => false, 'error' => 'HTTPS required']);
}

$secret = (string)cfg('ingest_secret', '');
if (strlen($secret) < 32 || str_starts_with($secret, 'CHANGE-ME')) {
    reply(503, ['ok' => false, 'error' => 'ingest_secret not configured']);
}

$body = file_get_contents('php://input', false, null, 0, (int)cfg('max_request_bytes', 12582912) + 1);
if ($body === false || $body === '') {
    reply(400, ['ok' => false, 'error' => 'empty body']);
}
if (strlen($body) > (int)cfg('max_request_bytes', 12582912)) {
    reply(413, ['ok' => false, 'error' => 'too large']);
}

$ts = (string)($_SERVER['HTTP_X_TIMESTAMP'] ?? '');
$sig = strtolower((string)($_SERVER['HTTP_X_SIGNATURE'] ?? ''));
if (!ctype_digit($ts) || abs(time() - (int)$ts) > 300) {
    reply(403, ['ok' => false, 'error' => 'stale or missing timestamp']);
}
if (!hash_equals(hash_hmac('sha256', $ts . '.' . $body, $secret), $sig)) {
    reply(403, ['ok' => false, 'error' => 'bad signature']);
}

try {
    $d = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    reply(400, ['ok' => false, 'error' => 'bad JSON']);
}

$key = (string)($d['msg_key'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $key)) {
    reply(400, ['ok' => false, 'error' => 'bad msg_key']);
}

$pdo = db();
$st = $pdo->prepare('SELECT id FROM mail_messages WHERE msg_key = ?');
$st->execute([$key]);
if ($existing = $st->fetchColumn()) {
    reply(200, ['ok' => true, 'id' => (int)$existing, 'duplicate' => true]);
}

function clip(?string $s, int $max): string
{
    $s = (string)$s;
    if (function_exists('mb_substr')) {
        return mb_strlen($s) > $max ? mb_substr($s, 0, $max) : $s;
    }
    return strlen($s) > $max ? substr($s, 0, $max) : $s;
}

function to_utc(?string $iso): ?string
{
    if (!$iso) {
        return null;
    }
    try {
        $dt = new DateTime($iso);
    } catch (Exception $e) {
        return null;
    }
    return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

$allowedMime = cfg('allowed_mime', []);
$maxAtt = (int)cfg('max_attachment_bytes', 5242880);
$dropped = array_values(array_filter((array)($d['dropped_attachments'] ?? []), 'is_string'));

// Decode and check attachments before touching the database.
$files = [];
foreach ((array)($d['attachments'] ?? []) as $a) {
    if (!is_array($a)) {
        continue;
    }
    $name = clip(basename(str_replace('\\', '/', (string)($a['filename'] ?? 'attachment'))), 200);
    $mime = strtolower((string)($a['mime'] ?? ''));
    $data = base64_decode((string)($a['data'] ?? ''), true);
    if (!in_array($mime, $allowedMime, true) || $data === false || strlen($data) > $maxAtt) {
        $dropped[] = $name;
        continue;
    }
    $files[] = [
        'filename' => $name !== '' ? $name : 'attachment',
        'mime' => $mime,
        'content_id' => clip((string)($a['content_id'] ?? ''), 250),
        'data' => $data,
    ];
}

if (!is_dir(STORAGE_DIR) && !@mkdir(STORAGE_DIR, 0700, true)) {
    reply(500, ['ok' => false, 'error' => 'storage folder missing']);
}

$written = [];
try {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO mail_messages
        (msg_key, from_name, from_addr, subject, sent_at, delivered_at, body_text, body_html, dropped_attachments)
        VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?)')
        ->execute([
            $key,
            clip($d['from_name'] ?? '', 255),
            clip($d['from_addr'] ?? '', 320),
            clip($d['subject'] ?? '', 998),
            to_utc($d['sent_at'] ?? null),
            (string)($d['body_text'] ?? ''),
            ($d['body_html'] ?? '') !== '' ? (string)$d['body_html'] : null,
            $dropped ? json_encode($dropped) : null,
        ]);
    $id = (int)$pdo->lastInsertId();

    $ins = $pdo->prepare('INSERT INTO mail_attachments
        (message_id, filename, mime, size, content_id, stored_name) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($files as $f) {
        $stored = bin2hex(random_bytes(32));
        $path = STORAGE_DIR . '/' . $stored;
        if (file_put_contents($path, $f['data']) === false) {
            throw new RuntimeException('could not write attachment');
        }
        $written[] = $path;
        $ins->execute([$id, $f['filename'], $f['mime'], strlen($f['data']),
            $f['content_id'] !== '' ? $f['content_id'] : null, $stored]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($written as $p) {
        @unlink($p);
    }
    error_log('mail ingest failed: ' . $e->getMessage());
    reply(500, ['ok' => false, 'error' => 'store failed']);
}

reply(200, ['ok' => true, 'id' => $id]);
