<?php
/**
 * Read one message. The body is shown inside a sandboxed iframe (no scripts,
 * no forms) on top of the sanitizing the agent already did.
 */
declare(strict_types=1);
define('MAIL_APP', true);
require __DIR__ . '/private/lib.php';

require_login();

$id = (int)($_GET['id'] ?? 0);
$box = in_array($_GET['box'] ?? '', ['inbox', 'archive', 'trash'], true) ? $_GET['box'] : 'inbox';

$st = db()->prepare('SELECT * FROM mail_messages WHERE id = ?');
$st->execute([$id]);
$m = $st->fetch();
if (!$m) {
    http_response_code(404);
    page_header('Not found', true);
    echo '<div class="mail-card"><p>That message isn’t here anymore.</p><a class="btn btn-ghost" href="index.php">← Back to mail</a></div>';
    page_footer();
    exit;
}

if (!$m['is_read']) {
    db()->prepare('UPDATE mail_messages SET is_read = 1 WHERE id = ?')->execute([$id]);
}

$st = db()->prepare('SELECT id, filename, mime, size, content_id, stored_name FROM mail_attachments WHERE message_id = ? ORDER BY id');
$st->execute([$id]);
$attachments = $st->fetchAll();

// ── Build the message document ───────────────────────────────────────────────
$html = (string)($m['body_html'] ?? '');
if ($html !== '') {
    // Inline images (cid:) become data: URIs so they show inside the sandbox.
    foreach ($attachments as $a) {
        if ($a['content_id'] && str_starts_with($a['mime'], 'image/') && (int)$a['size'] <= 3 * 1024 * 1024) {
            $path = STORAGE_DIR . '/' . $a['stored_name'];
            if (preg_match('/^[a-f0-9]{64}$/', $a['stored_name']) && is_file($path)) {
                $uri = 'data:' . $a['mime'] . ';base64,' . base64_encode((string)file_get_contents($path));
                $html = str_ireplace('cid:' . $a['content_id'], $uri, $html);
            }
        }
    }
} else {
    $text = h((string)$m['body_text']);
    $text = preg_replace('~https?://[^\s<>"\']+~i', '<a href="$0">$0</a>', $text);
    $html = '<div class="plain">' . $text . '</div>';
}

$doc = '<!DOCTYPE html><html><head><meta charset="utf-8">'
    . '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src https: data:; style-src \'unsafe-inline\'; font-src https: data:">'
    . '<base target="_blank">'
    . '<style>html,body{margin:0}body{padding:18px;font-family:Barlow,"Segoe UI",system-ui,sans-serif;'
    . 'font-size:16px;line-height:1.55;color:#2b2620;background:#fff;overflow-wrap:anywhere}'
    . 'img{max-width:100%;height:auto}table{max-width:100%}a{color:#c4651f}'
    . '.plain{white-space:pre-wrap}</style></head><body>' . $html . '</body></html>';

$visible = array_values(array_filter($attachments, fn($a) => !$a['content_id'] || !str_starts_with($a['mime'], 'image/')));
$dropped = $m['dropped_attachments'] ? (json_decode($m['dropped_attachments'], true) ?: []) : [];

page_header($m['subject'] !== '' ? $m['subject'] : '(no subject)', true);
?>
      <p class="mail-back"><a href="index.php?box=<?= h($box) ?>">← Back to <?= h(ucfirst($box)) ?></a></p>
      <article class="mail-card mail-reader">
        <header class="mail-head">
          <h1 class="mail-subject-big"><?= h($m['subject'] !== '' ? $m['subject'] : '(no subject)') ?></h1>
          <div class="mail-meta">
            <strong><?= h(sender_label($m)) ?></strong>
            <?php if ($m['from_name'] !== ''): ?><span class="muted">&lt;<?= h($m['from_addr']) ?>&gt;</span><?php endif; ?>
            <div class="muted"><?= h(fmt_date($m['sent_at'] ?: $m['delivered_at'], true)) ?></div>
          </div>
          <div class="mail-actions">
<?php
$actions = $m['deleted_at']
    ? ['restore' => 'Restore']
    : ($m['is_archived'] ? ['unarchive' => 'Move to Inbox', 'unread' => 'Mark unread', 'delete' => 'Delete']
                         : ['archive' => 'Archive', 'unread' => 'Mark unread', 'delete' => 'Delete']);
foreach ($actions as $op => $label): ?>
            <form method="post" action="action.php">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <input type="hidden" name="op" value="<?= h($op) ?>">
              <input type="hidden" name="box" value="<?= h($box) ?>">
              <button type="submit" class="btn btn-ghost btn-small<?= $op === 'delete' ? ' btn-danger' : '' ?>"><?= h($label) ?></button>
            </form>
<?php endforeach; ?>
          </div>
        </header>

        <iframe class="mail-frame" title="Message" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
                referrerpolicy="no-referrer" srcdoc="<?= h($doc) ?>"></iframe>

<?php if ($visible || $dropped): ?>
        <footer class="mail-attachments">
          <h2>Attachments</h2>
          <ul>
<?php foreach ($visible as $a): ?>
            <li><a href="attachment.php?id=<?= (int)$a['id'] ?>" target="_blank" rel="noopener">📎 <?= h($a['filename']) ?></a>
                <span class="muted"><?= h(human_size((int)$a['size'])) ?></span></li>
<?php endforeach; ?>
<?php foreach ($dropped as $name): ?>
            <li class="muted">🚫 <?= h((string)$name) ?> — removed for safety</li>
<?php endforeach; ?>
          </ul>
        </footer>
<?php endif; ?>
      </article>
<?php
page_footer();
