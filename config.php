<?php
/**
 * config.php — App bootstrap & helpers
 *
 * - Composer autoload (PHPMailer, Dotenv, etc)
 * - .env loading (safe)
 * - ENV helpers (envv)
 * - Core constants (APP, SMTP, SOCIAL, NOTIFY)
 * - reCAPTCHA v2 checkbox (SITE_KEY/SECRET)
 * - Session + CSRF helpers
 * - JSON helpers for API endpoints
 * - reCAPTCHA verify helper
 * - send_mail() — PHPMailer if available, fallback to mail()
 *
 * Place this file at project root and `require_once` it at the top of pages
 * that need sessions/CSRF/meta constants or email sending.
 */

/* ---------- Composer autoload (TOP OF FILE) ---------- */
$autoload = __DIR__ . '/vendor/autoload.php';
if (file_exists($autoload)) {
  require $autoload;
} else {
  http_response_code(500);
  echo "Missing Composer dependencies. Run <code>composer install</code> (or enable it via .cpanel.yml).";
  exit;
}

/* ---------- .env (TOP OF FILE) ---------- */
use Dotenv\Dotenv;
if (file_exists(__DIR__.'/.env')) {
  Dotenv::createImmutable(__DIR__)->safeLoad();
}

/* ---------- Small ENV helper ---------- */
function envv(string $key, $default = null) {
  $v = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
  return ($v !== false && $v !== null && $v !== '') ? $v : $default;
}

/**
 * Boolean env flag. A plain (bool) cast is wrong for .env values: the
 * string "false" is truthy in PHP, so APP_DEBUG=false used to switch debug
 * ON. Accepts 1/0, true/false, yes/no, on/off (case-insensitive).
 */
function env_bool(string $key, bool $default = false): bool {
  $v = envv($key);
  if ($v === null) return $default;
  if (is_bool($v)) return $v;
  return filter_var((string)$v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
}

/* ---------- App constants ---------- */
define('APP_NAME', envv('APP_NAME','Combrok Limited'));
define('APP_URL',  rtrim(envv('APP_URL','http://localhost:8080'), '/'));
define('APP_ENV',  envv('APP_ENV','production'));          // production|staging|development
define('APP_DEBUG', env_bool('APP_DEBUG', false));

/* ---------- SMTP / Email routing ---------- */
define('SMTP_HOST', envv('SMTP_HOST','smtp.gmail.com'));
define('SMTP_PORT', (int)envv('SMTP_PORT',587));
define('SMTP_USER', envv('SMTP_USER'));
define('SMTP_PASS', envv('SMTP_PASS'));
define('SMTP_SECURE', envv('SMTP_SECURE','tls'));           // tls|ssl|STARTTLS (PHPMailer will normalize)
// Temporary diagnostic flag — set SMTP_DEBUG="1" in .env to log the raw
// SMTP conversation (incl. the server's actual auth failure reason) to
// error_log. Turn it back off (remove the line or set to "0") once the
// "Could not authenticate" issue is diagnosed — verbose SMTP output isn't
// something to leave running permanently.
define('SMTP_DEBUG_ENABLED', env_bool('SMTP_DEBUG', false));
define('SMTP_FROM_EMAIL', envv('SMTP_FROM_EMAIL', envv('SMTP_USER', 'no-reply@combrok.co.ke')));
define('SMTP_FROM_NAME',  envv('SMTP_FROM_NAME',  APP_NAME));
define('NOTIFY_TO_EMAIL', envv('NOTIFY_TO_EMAIL', envv('SMTP_USER', 'info@combrok.co.ke')));
define('NOTIFY_TO_NAME',  envv('NOTIFY_TO_NAME','Admin'));

// Per-form routing: Enquiry + Request Data go to the general tea inbox;
// Private Sale (request + offer) goes to the sales desk. Both fall back to
// NOTIFY_TO_EMAIL/NAME above if their specific env var isn't set, so this
// never breaks if only the old single address is configured.
define('NOTIFY_TEA_EMAIL', envv('NOTIFY_TEA_EMAIL', NOTIFY_TO_EMAIL));
define('NOTIFY_TEA_NAME',  envv('NOTIFY_TEA_NAME',  NOTIFY_TO_NAME));
define('NOTIFY_SALES_EMAIL', envv('NOTIFY_SALES_EMAIL', NOTIFY_TO_EMAIL));
define('NOTIFY_SALES_NAME',  envv('NOTIFY_SALES_NAME',  NOTIFY_TO_NAME));

// General communication address — a third public contact channel shown
// alongside tea@/sales@ (e.g. footer, structured data). Doesn't change any
// form's notification routing; defaults to empty so it simply doesn't
// render anywhere if not configured.
define('NOTIFY_GENERAL_EMAIL', envv('NOTIFY_GENERAL_EMAIL', ''));
define('NOTIFY_GENERAL_NAME',  envv('NOTIFY_GENERAL_NAME',  APP_NAME));

/* ---------- reCAPTCHA v2 (checkbox) ---------- */
define('RECAPTCHA_SITE_KEY', envv('RECAPTCHA_SITE_KEY',''));  // used in markup
define('RECAPTCHA_SECRET',   envv('RECAPTCHA_SECRET',''));    // used server-side

/* ---------- Admin (secure data-upload page) ---------- */
define('ADMIN_USERNAME',      envv('ADMIN_USERNAME','admin'));
define('ADMIN_PASSWORD_HASH', envv('ADMIN_PASSWORD_HASH',''));

/* ---------- Default page meta ---------- */
$GLOBALS['_PAGE_META'] = [
  'title' => APP_NAME.' | Tea Broker',
  'desc'  => 'Premium tea broker: auctions, tasting, market intelligence.',
  'image' => APP_URL.'/assets/img/og-share.jpg',
  'slug'  => '/'
];

/* ---------- Error display (driven by APP_DEBUG) ---------- */
// Never show PHP errors to visitors in production; always log them.
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('display_startup_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(APP_DEBUG ? E_ALL : (E_ALL & ~E_NOTICE & ~E_DEPRECATED));

/* ---------- Session & CSRF ---------- */
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
  $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || env_bool('FORCE_HTTPS', false)
          || str_starts_with(APP_URL, 'https://');
  session_name($isHttps ? '__Host-comk_sid' : 'comk_sid');
  session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',   // blocks cross-site POSTs carrying the session (CSRF defence in depth)
  ]);
  ini_set('session.use_strict_mode', '1');
  ini_set('session.use_only_cookies', '1');
  session_start();
}
if (empty($_SESSION['csrf'])) {
  $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
/** Get current CSRF token (for hidden input) */
function csrf_token(): string { return $_SESSION['csrf'] ?? ''; }

/** Validate a provided CSRF token (throws on fail) */
function csrf_require(string $token): void {
  if (empty($_SESSION['csrf']) || empty($token) || !hash_equals($_SESSION['csrf'], $token)) {
    http_response_code(403);
    throw new RuntimeException('Security token mismatch.');
  }
}

/* ---------- JSON response helpers (for /api/*) ---------- */
function json_ok(array $data = []): void {
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['success' => true] + $data, JSON_UNESCAPED_SLASHES);
  exit;
}

/* ---------- reCAPTCHA verify helper ---------- */
function recaptcha_verify(string $response, string $remoteIp = ''): array {
  if (!RECAPTCHA_SECRET) {
    // If you intentionally run without CAPTCHA in dev
    if (APP_ENV !== 'production') return ['ok' => true];
    return ['ok' => false, 'err' => 'CAPTCHA server key not configured.'];
  }
  if ($response === '') return ['ok' => false, 'err' => 'CAPTCHA response missing.'];

  $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => [
      'secret'   => RECAPTCHA_SECRET,
      'response' => $response,
      'remoteip' => $remoteIp,
    ],
    CURLOPT_TIMEOUT        => 10,
  ]);
  $raw = curl_exec($ch);
  if ($raw === false) {
    $e = curl_error($ch);
    return ['ok' => false, 'err' => 'CAPTCHA verify error: '.$e];
  }
  $res = json_decode($raw, true);
  // (curl_close() removed: a no-op since PHP 8.0 and deprecated in PHP 8.5,
  // which production runs — the handle is freed when $ch goes out of scope.)

  if (!empty($res['success'])) return ['ok' => true];
  return ['ok' => false, 'err' => 'CAPTCHA not valid'];
}

/* ---------- Mail helper (PHPMailer if available, else mail()) ---------- */
function email_template_render(string $path, array $vars, array $rawKeys = []): string {
  $html = @file_get_contents($path);
  if ($html === false) return '';

  $repl = [];
  foreach ($vars as $k => $v) {
    $placeholder = '{{'.strtoupper($k).'}}';

    // treat *_html keys as RAW automatically, or if explicitly listed
    $isRaw = in_array($k, $rawKeys, true) || str_ends_with((string)$k, '_html');

    if (is_string($v)) {
      $repl[$placeholder] = $isRaw
        ? $v
        : nl2br(htmlspecialchars($v, ENT_QUOTES, 'UTF-8'));
    } else {
      $str = (string)$v;
      $repl[$placeholder] = $isRaw
        ? $str
        : nl2br(htmlspecialchars($str, ENT_QUOTES, 'UTF-8'));
    }
  }

  return strtr($html, $repl);
}
/**
 * Configure a PHPMailer instance's transport from the SMTP_* env vars.
 * Single source of truth — every mail-sending call site should go through
 * this instead of duplicating the isSMTP()/isMail() branching.
 *
 * Three modes, in order:
 *   1. Authenticated SMTP  — SMTP_HOST + SMTP_USER + SMTP_PASS all set.
 *   2. Unauthenticated relay ("Direct Send") — SMTP_HOST set but
 *      SMTP_USER/SMTP_PASS blank. Used for e.g. Microsoft 365 Direct Send,
 *      where Exchange Online trusts mail from an allowlisted source IP
 *      instead of a login — no username/password is sent at all. Requires
 *      the mail admin to have configured that allowlisting on their end;
 *      this code has no way to verify that itself.
 *   3. PHP's native mail() — only if SMTP_HOST isn't set at all. Requires
 *      a local MTA (sendmail/postfix) on the server; will throw "Could not
 *      instantiate mail function" if none is installed, which is why this
 *      is a last-resort fallback, not a silent default.
 */
function configure_mailer(\PHPMailer\PHPMailer\PHPMailer $mail): void {
  // Without this, PHPMailer defaults to ISO-8859-1. Every template file in
  // this app is saved as UTF-8 (curly quotes, em dashes, etc.), so without
  // an explicit UTF-8 declaration those bytes get mislabeled and show up
  // as mojibake ("â€™" instead of "'", "â€"" instead of "—") in the
  // recipient's inbox — not a real typo, just a missing charset flag that
  // only some of the direct-PHPMailer call sites were setting.
  $mail->CharSet  = 'UTF-8';
  $mail->Encoding = 'base64';

  if (SMTP_HOST && SMTP_USER && SMTP_PASS) {
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->Port       = (int)SMTP_PORT;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $sec = strtolower((string)SMTP_SECURE);
    $mail->SMTPSecure = ($sec === 'ssl')
      ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
      : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
  } elseif (SMTP_HOST) {
    $mail->isSMTP();
    $mail->Host        = SMTP_HOST;
    $mail->Port        = (int)SMTP_PORT;
    $mail->SMTPAuth    = false;
    $mail->SMTPAutoTLS = true;  // opportunistic STARTTLS if the server offers it
    $mail->SMTPSecure  = '';    // don't force STARTTLS/SMTPS — direct-send relays often run plain on port 25
  } else {
    $mail->isMail();
  }

  if (SMTP_DEBUG_ENABLED && $mail instanceof \PHPMailer\PHPMailer\PHPMailer) {
    $mail->SMTPDebug   = 2; // client -> server and server -> client lines, no full envelope/body
    $mail->Debugoutput = function (string $str): void {
      error_log('SMTP DEBUG: ' . trim($str));
    };
  }
}

function send_mail(string $toEmail, string $toName, string $subject, string $body, ?string $altBody = null): bool {
  if (class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
      configure_mailer($mail);

      // ✅ enforce UTF-8 + base64
      $mail->CharSet  = 'UTF-8';
      $mail->Encoding = 'base64';

      $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
      $mail->addAddress($toEmail, $toName ?: $toEmail);
      $mail->addReplyTo(SMTP_FROM_EMAIL, SMTP_FROM_NAME);

      $mail->Subject = $subject;

      // If body looks like HTML, send as HTML; else plain
      if (strip_tags($body) !== $body || str_contains($body, '<')) {
        $mail->isHTML(true);
        $mail->Body    = $body;
        $mail->AltBody = $altBody ?: strip_tags($body);
      } else {
        $mail->isHTML(false);
        $mail->Body    = $body;
        $mail->AltBody = $altBody ?: $body;
      }

      return $mail->send();
    } catch (\Throwable $e) {
      error_log('send_mail PHPMailer error: '.$e->getMessage());
      return false;
    }
  }

  // Fallback to native mail() (still set UTF-8 headers)
  $headers = [
    'From: '.SMTP_FROM_NAME.' <'.SMTP_FROM_EMAIL.'>',
    'Reply-To: '.SMTP_FROM_EMAIL,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: base64',
  ];
  $subject = '=?UTF-8?B?'.base64_encode($subject).'?=';
  $body    = base64_encode($body);

  return @mail($toEmail, $subject, $body, implode("\r\n", $headers));
}
