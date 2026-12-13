<?php
/**
 * Shared helpers for Dalton's web inbox.
 * This folder is not web-accessible (see private/.htaccess).
 */
declare(strict_types=1);

if (!defined('MAIL_APP')) {
    http_response_code(403);
    exit;
}

$cfgFile = __DIR__ . '/config.php';
if (!is_file($cfgFile)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Mail isn't set up yet. Copy private/config.sample.php to private/config.php.");
}
$GLOBALS['MAIL_CONFIG'] = require $cfgFile;
date_default_timezone_set(cfg('timezone', 'America/New_York'));

const STORAGE_DIR = __DIR__ . '/storage';

function cfg(string $key, $default = null)
{
    return $GLOBALS['MAIL_CONFIG'][$key] ?? $default;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            cfg('db_host'), (int)cfg('db_port', 3306), cfg('db_name'));
        $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** True when the visitor reached us over HTTPS (directly or via Cloudflare). */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
        return true;
    }
    return str_contains($_SERVER['HTTP_CF_VISITOR'] ?? '', '"https"');
}

function client_ip(): string
{
    return substr((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function private_headers(): void
{
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: SAMEORIGIN');
}

// ─── Sessions & auth ─────────────────────────────────────────────────────────

const SESSION_DAYS = 30;

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // Keep sessions in our own folder so the host's short default cleanup
    // doesn't log Dalton out every half hour.
    $dir = __DIR__ . '/sessions';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700);
    }
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
        ini_set('session.gc_maxlifetime', (string)(SESSION_DAYS * 86400));
    }
    session_name('dtmail');
    session_set_cookie_params([
        'lifetime' => SESSION_DAYS * 86400,
        'path' => '/mail/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function is_logged_in(): bool
{
    return !empty($_SESSION['auth']);
}

function require_login(): void
{
    start_session();
    if (!is_logged_in()) {
        header('Location: index.php');
        exit;
    }
}

function stored_password_hash(): ?string
{
    $row = db()->query("SELECT value FROM mail_settings WHERE name = 'password_hash'")->fetch();
    return $row ? $row['value'] : null;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function check_csrf(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(400);
        exit('Your session expired. Go back and try again.');
    }
}

const MAX_LOGIN_ATTEMPTS = 5;      // per IP …
const LOGIN_WINDOW_MIN = 15;       // … per this many minutes

function too_many_attempts(string $ip): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM mail_login_attempts
                         WHERE ip = ? AND attempted_at > (UTC_TIMESTAMP() - INTERVAL ? MINUTE)');
    $st->execute([$ip, LOGIN_WINDOW_MIN]);
    return (int)$st->fetchColumn() >= MAX_LOGIN_ATTEMPTS;
}

function record_failed_login(string $ip): void
{
    db()->prepare('INSERT INTO mail_login_attempts (ip, attempted_at) VALUES (?, UTC_TIMESTAMP())')
        ->execute([$ip]);
    db()->exec('DELETE FROM mail_login_attempts WHERE attempted_at < (UTC_TIMESTAMP() - INTERVAL 1 DAY)');
}

// ─── Formatting ──────────────────────────────────────────────────────────────

/** Convert a UTC DATETIME from MySQL to a friendly local string. */
function fmt_date(?string $utc, bool $long = false): string
{
    if (!$utc) {
        return '';
    }
    try {
        $dt = new DateTime($utc, new DateTimeZone('UTC'));
    } catch (Exception $e) {
        return '';
    }
    $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
    if ($long) {
        return $dt->format('l, F j, Y \a\t g:i A');
    }
    $now = new DateTime('now');
    if ($dt->format('Y-m-d') === $now->format('Y-m-d')) {
        return $dt->format('g:i A');
    }
    if ($dt->format('Y') === $now->format('Y')) {
        return $dt->format('M j');
    }
    return $dt->format('M j, Y');
}

function human_size(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return round($bytes / 1024) . ' KB';
    }
    return round($bytes / 1048576, 1) . ' MB';
}

function sender_label(array $m): string
{
    return $m['from_name'] !== '' ? $m['from_name'] : $m['from_addr'];
}

// ─── Page chrome (matches the rest of daltonthompson.com) ────────────────────

function page_header(string $title, bool $showLogout = false): void
{
    private_headers();
    header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; "
        . "script-src 'self'; frame-src 'self'; form-action 'self'; base-uri 'none'; object-src 'none'");
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="robots" content="noindex, nofollow" />
  <title><?= h($title) ?> — Dalton Thompson</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Archivo+Black&family=Barlow:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="../assets/css/style.css" />
  <link rel="stylesheet" href="mail.css" />
</head>
<body>
  <header class="site-header">
    <div class="container nav-wrap">
      <a class="brand" href="../index.html">Dalton<span>Thompson</span></a>
      <nav class="nav" aria-label="Main">
        <a href="../index.html">Home</a>
        <a href="../games.html">Games</a>
        <a href="../blog.html">Blog</a>
        <a href="../about.html">About</a>
        <a href="index.php" class="active">Mail</a>
      </nav>
    </div>
  </header>
  <main class="mail-main">
    <div class="container">
<?php if ($showLogout): ?>
      <form class="mail-logout" method="post" action="logout.php"><?= csrf_field() ?><button type="submit" class="link-btn">Log out</button></form>
<?php endif; ?>
<?php
}

function page_footer(): void
{
    ?>
    </div>
  </main>
  <footer class="site-footer">
    <div class="container">
      <p>&copy; <?= date('Y') ?> Dalton Thompson · Made with ♥ (and a little help from Dad)</p>
    </div>
  </footer>
  <script src="mail.js"></script>
</body>
</html>
<?php
}
