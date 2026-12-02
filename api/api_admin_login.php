<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
  header('Location: /admin-login');
  exit;
}

// Only allow same-site relative paths. "//evil.com" and "/\\evil.com" both
// start with "/" but browsers treat them as off-site URLs (open redirect).
$next = (string)($_POST['next'] ?? '/admin-upload');
if (!preg_match('#^/(?![/\\\\])[^\r\n]*$#', $next)) $next = '/admin-upload';

// Honeypot — bots that fill hidden fields are silently bounced.
if (!empty($_POST['hp'] ?? '')) {
  header('Location: /admin-login?err=1');
  exit;
}

$csrf = (string)($_POST['csrf'] ?? '');
try {
  csrf_require($csrf);
} catch (Throwable $e) {
  header('Location: /admin-login?err=2');
  exit;
}

if (!defined('ADMIN_PASSWORD_HASH') || ADMIN_PASSWORD_HASH === '') {
  header('Location: /admin-login?err=3');
  exit;
}

// IP-based lockout — independent of session/cookies, checked BEFORE
// touching the submitted credentials at all so a locked-out IP can't
// keep costing a bcrypt verify() call per attempt either.
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$lockedFor = admin_login_lockout_remaining($ip);
if ($lockedFor > 0) {
  $mins = (int)ceil($lockedFor / 60);
  header('Location: /admin-login?err=4&mins=' . $mins);
  exit;
}

// Basic throttle to slow down brute-force guessing (per-session).
$now = time();
$last = (int)($_SESSION['last_admin_attempt'] ?? 0);
$_SESSION['last_admin_attempt'] = $now;
if ($now - $last < 1) {
  usleep(500000); // small delay, doesn't block legitimate single attempts
}

$username = trim((string)($_POST['username'] ?? ''));
$password = (string)($_POST['password'] ?? '');

if ($username === '' || $password === '' || !admin_login_attempt($username, $password)) {
  admin_login_record_failure($ip);
  header('Location: /admin-login?err=1');
  exit;
}

admin_login_clear_failures($ip);
header('Location: ' . $next);
exit;
