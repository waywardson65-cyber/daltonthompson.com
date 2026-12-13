<?php
/**
 * Dalton's web inbox: login + message list.
 */
declare(strict_types=1);
define('MAIL_APP', true);
require __DIR__ . '/private/lib.php';

start_session();

if (stored_password_hash() === null) {
    header('Location: setup.php');
    exit;
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['do'] ?? '') === 'login') {
    check_csrf();
    $ip = client_ip();
    if (too_many_attempts($ip)) {
        $error = 'Too many wrong tries. Wait 15 minutes and try again.';
    } elseif (password_verify((string)($_POST['password'] ?? ''), (string)stored_password_hash())) {
        session_regenerate_id(true);
        $_SESSION['auth'] = true;
        unset($_SESSION['csrf']);
        header('Location: index.php');
        exit;
    } else {
        record_failed_login($ip);
        usleep(400000);
        $error = "That password didn't work. Try again.";
    }
}

if (!is_logged_in()) {
    page_header('Mail');
    ?>
      <section class="mail-card mail-narrow">
        <h1 class="mail-title">Dalton's Mail</h1>
        <p class="muted">Log in to read your email.</p>
<?php if ($error): ?><p class="mail-error"><?= h($error) ?></p><?php endif; ?>
        <form method="post" class="mail-form">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="login">
          <label>Password<input type="password" name="password" required autofocus autocomplete="current-password"></label>
          <button class="btn btn-primary" type="submit">Log in</button>
        </form>
      </section>
<?php
    page_footer();
    exit;
}

// ── Logged in: list a mailbox ────────────────────────────────────────────────
$boxes = ['inbox' => 'Inbox', 'archive' => 'Archive', 'trash' => 'Trash'];
$box = $_GET['box'] ?? 'inbox';
if (!isset($boxes[$box])) {
    $box = 'inbox';
}
$where = [
    'inbox' => 'deleted_at IS NULL AND is_archived = 0',
    'archive' => 'deleted_at IS NULL AND is_archived = 1',
    'trash' => 'deleted_at IS NOT NULL',
][$box];

$messages = db()->query(
    "SELECT m.id, m.from_name, m.from_addr, m.subject, m.delivered_at, m.is_read,
            LEFT(m.body_text, 160) AS preview,
            (SELECT COUNT(*) FROM mail_attachments a WHERE a.message_id = m.id AND a.content_id IS NULL) AS n_att
     FROM mail_messages m WHERE $where ORDER BY m.delivered_at DESC LIMIT 300"
)->fetchAll();

$unread = (int)db()->query(
    'SELECT COUNT(*) FROM mail_messages WHERE deleted_at IS NULL AND is_archived = 0 AND is_read = 0'
)->fetchColumn();

page_header($unread ? "Mail ($unread)" : 'Mail', true);
?>
      <h1 class="mail-title">Mail</h1>
      <nav class="mail-tabs" aria-label="Mailboxes">
<?php foreach ($boxes as $k => $label): ?>
        <a href="index.php?box=<?= h($k) ?>" class="<?= $k === $box ? 'active' : '' ?>"><?= h($label) ?><?php
            if ($k === 'inbox' && $unread): ?> <span class="mail-count"><?= $unread ?></span><?php endif; ?></a>
<?php endforeach; ?>
      </nav>

<?php if (!$messages): ?>
      <div class="mail-card mail-empty">
        <?php if ($box === 'inbox'): ?>
          <p><strong>No new mail.</strong> Check back later!</p>
        <?php else: ?>
          <p>Nothing in <?= h(strtolower($boxes[$box])) ?>.</p>
        <?php endif; ?>
      </div>
<?php else: ?>
      <ul class="mail-list">
<?php foreach ($messages as $m): ?>
        <li class="<?= $m['is_read'] ? '' : 'unread' ?>">
          <a href="view.php?id=<?= (int)$m['id'] ?>&amp;box=<?= h($box) ?>">
            <span class="mail-from"><?= h(sender_label($m)) ?></span>
            <span class="mail-date"><?= h(fmt_date($m['delivered_at'])) ?></span>
            <span class="mail-subject"><?= h($m['subject'] !== '' ? $m['subject'] : '(no subject)') ?><?php
                if ((int)$m['n_att'] > 0): ?> <span class="mail-clip" title="Has attachments">📎</span><?php endif; ?></span>
            <span class="mail-preview"><?= h(trim(preg_replace('/\s+/', ' ', (string)$m['preview']))) ?></span>
          </a>
        </li>
<?php endforeach; ?>
      </ul>
<?php if ($box === 'trash'): ?>
      <p class="muted mail-note">Messages in Trash can be put back. Open one and choose “Restore”.</p>
<?php endif; ?>
<?php endif; ?>
<?php
page_footer();
