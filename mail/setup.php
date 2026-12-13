<?php
/**
 * One-time setup: sets Dalton's mail password.
 * Only works while no password exists. To reset, delete the 'password_hash'
 * row from mail_settings (phpMyAdmin), then visit this page again.
 */
declare(strict_types=1);
define('MAIL_APP', true);
require __DIR__ . '/private/lib.php';

start_session();
$hasPassword = stored_password_hash() !== null;
$error = '';
$done = false;

if (!$hasPassword && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    $code = (string)($_POST['setup_code'] ?? '');
    $pw = (string)($_POST['password'] ?? '');
    $pw2 = (string)($_POST['password2'] ?? '');
    $realCode = (string)cfg('setup_code', '');
    $ip = client_ip();

    if (too_many_attempts($ip)) {
        $error = 'Too many tries. Wait 15 minutes.';
    } elseif ($realCode === '' || str_starts_with($realCode, 'CHANGE-ME') || !hash_equals($realCode, $code)) {
        record_failed_login($ip);
        $error = 'That setup code is not right.';
    } elseif (strlen($pw) < 8) {
        $error = 'Use at least 8 characters.';
    } elseif ($pw !== $pw2) {
        $error = "The two passwords don't match.";
    } else {
        db()->prepare("INSERT INTO mail_settings (name, value) VALUES ('password_hash', ?)")
            ->execute([password_hash($pw, PASSWORD_DEFAULT)]);
        $done = true;
    }
}

page_header('Set up mail');
?>
      <section class="mail-card mail-narrow">
        <h1 class="mail-title">Set up mail</h1>
<?php if ($done): ?>
        <p>All set! The password is saved.</p>
        <a class="btn btn-primary" href="index.php">Go to mail →</a>
<?php elseif ($hasPassword): ?>
        <p>Mail is already set up.</p>
        <a class="btn btn-primary" href="index.php">Go to mail →</a>
<?php else: ?>
        <p class="muted">Pick Dalton's password for the web inbox. You'll need the setup code from <code>private/config.php</code>.</p>
<?php if ($error): ?><p class="mail-error"><?= h($error) ?></p><?php endif; ?>
        <form method="post" class="mail-form" autocomplete="off">
          <?= csrf_field() ?>
          <label>Setup code<input type="password" name="setup_code" required></label>
          <label>New password<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
          <label>Type it again<input type="password" name="password2" minlength="8" required autocomplete="new-password"></label>
          <button class="btn btn-primary" type="submit">Save password</button>
        </form>
<?php endif; ?>
      </section>
<?php
page_footer();
