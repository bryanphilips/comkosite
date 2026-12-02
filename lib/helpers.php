<?php
function set_meta($title=null,$desc=null,$image=null,$slug=null,$noindex=false){
  if($title) $GLOBALS['_PAGE_META']['title']=$title;
  if($desc)  $GLOBALS['_PAGE_META']['desc']=$desc;
  if($image) $GLOBALS['_PAGE_META']['image']=$image;
  if($slug)  $GLOBALS['_PAGE_META']['slug']=$slug;
  $GLOBALS['_PAGE_META']['noindex']=(bool)$noindex;
}

// Getters used by partials/head.php. Without these, head.php's
// function_exists() checks always fail and every page silently falls back
// to the same generic title/description/image regardless of set_meta().
function meta_title(){
  return $GLOBALS['_PAGE_META']['title'] ?? (defined('APP_NAME') ? APP_NAME : 'Combrok Limited');
}
function meta_desc(){
  return $GLOBALS['_PAGE_META']['desc'] ?? 'Transparent auctions, sampling, and market intelligence.';
}
function meta_image(){
  return $GLOBALS['_PAGE_META']['image'] ?? (defined('APP_URL') ? APP_URL.'/assets/img/og-share.jpg' : '/assets/img/og-share.jpg');
}
function meta_url(){
  $slug = $GLOBALS['_PAGE_META']['slug'] ?? '/';
  if (!defined('APP_URL')) return $slug;
  return $slug === '/' ? rtrim(APP_URL, '/') : rtrim(APP_URL, '/').$slug;
}

/**
 * Build a clean internal link for a page key (e.g. 'services' -> '/services',
 * 'home' -> '/'). Mirrors the slugs in index.php's $metaMap 1:1, so links
 * generated with this always match the URL the page's own canonical tag
 * claims — use this instead of hand-writing "/?p=..." in templates.
 */
function page_url(string $page): string {
  return $page === 'home' ? '/' : '/'.$page;
}
/**
 * Versioned URL for a local static asset: '/assets/css/style.css' ->
 * '/assets/css/style.css?v=1730700000' (file mtime). Replaces the old
 * hand-bumped "?v=17" query strings, which were easy to forget and left
 * visitors on stale CSS/JS after a deploy. Long cache lifetimes are then
 * safe because every change produces a new URL.
 */
function asset_url(string $path): string {
  $file = dirname(__DIR__) . $path;
  $v = is_file($file) ? (string)filemtime($file) : '1';
  return htmlspecialchars($path . '?v=' . $v, ENT_QUOTES, 'UTF-8');
}

/**
 * Responsive <picture> for an image in /assets/img/.
 *
 * Uses whatever variants exist on disk: "<base>-800" / "<base>-1600"
 * resized copies (see tools/make_responsive_images.py) plus the original,
 * each in AVIF and WebP, so phones download a small file and big screens
 * a sharp one. Emits width/height (no layout shift while loading).
 *
 * $eager: true for above-the-fold images (the home hero) — loads
 * immediately with high priority instead of lazily, which is what drives
 * the Largest Contentful Paint score.
 */
function pictureTag(string $base, string $alt = '', string $sizes = '(min-width: 992px) 560px, 100vw', string $class = '', bool $eager = false): void {
  $dir = dirname(__DIR__) . '/assets/img/';
  $url = '/assets/img/';
  $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

  // Fallback <img> source + intrinsic size
  $fallback = null;
  foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
    if (is_file($dir . "$base.$ext")) { $fallback = "$base.$ext"; break; }
  }
  [$w, $h] = $fallback ? (@getimagesize($dir . $fallback) ?: [0, 0]) : [0, 0];
  $w = (int)$w; $h = (int)$h;

  $srcset = static function (string $fmt) use ($dir, $url, $base, $w): string {
    $parts = [];
    foreach ([800, 1600] as $vw) {
      if (is_file($dir . "$base-$vw.$fmt")) $parts[] = $url . "$base-$vw.$fmt {$vw}w";
    }
    if (is_file($dir . "$base.$fmt")) $parts[] = $url . "$base.$fmt" . ($w ? " {$w}w" : '');
    return implode(', ', $parts);
  };

  echo '<picture' . ($class !== '' ? ' class="' . $e($class) . '"' : '') . '>';
  foreach (['avif', 'webp'] as $fmt) {
    $set = $srcset($fmt);
    if ($set !== '') echo '<source type="image/' . $fmt . '" srcset="' . $e($set) . '" sizes="' . $e($sizes) . '">';
  }
  echo '<img src="' . $e($url . ($fallback ?? "$base.jpg")) . '" alt="' . $e($alt) . '"'
     . ($w && $h ? ' width="' . $w . '" height="' . $h . '"' : '')
     . ($eager ? ' loading="eager" fetchpriority="high"' : ' loading="lazy"')
     . ' decoding="async" style="border-radius:20px">';
  echo '</picture>';
}

/* =========================================================
   Admin auth — single-account, session based (no database).
   Credentials come from .env (ADMIN_USERNAME / ADMIN_PASSWORD_HASH).
   ========================================================= */

/** Is the current session an authenticated admin session? */
function admin_is_logged_in(): bool {
  return !empty($_SESSION['admin_uid']);
}

/** Attempt an admin login. Returns true/false; does not redirect. */
function admin_login_attempt(string $username, string $password): bool {
  $hash = defined('ADMIN_PASSWORD_HASH') ? ADMIN_PASSWORD_HASH : '';
  $user = defined('ADMIN_USERNAME') ? ADMIN_USERNAME : 'admin';

  if ($hash === '') return false; // not configured
  if (!hash_equals($user, $username)) return false;
  if (!password_verify($password, $hash)) return false;

  if (session_status() === PHP_SESSION_ACTIVE) {
    session_regenerate_id(true);
  }
  $_SESSION['admin_uid'] = $user;
  return true;
}

/** Destroy the admin part of the session. */
function admin_logout(): void {
  $_SESSION = [];
  if (session_status() === PHP_SESSION_ACTIVE) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
      'expires' => time() - 3600, 'path' => $p['path'], 'domain' => $p['domain'],
      'secure' => $p['secure'], 'httponly' => $p['httponly'], 'samesite' => $p['samesite'] ?: 'Lax',
    ]);
    session_destroy();
  }
}

/**
 * Re-verify the currently configured admin password. Used to confirm
 * identity a second time before a destructive action (e.g. deleting a
 * year of uploaded data) even though the session is already authenticated.
 */
function admin_verify_password(string $password): bool {
  $hash = defined('ADMIN_PASSWORD_HASH') ? ADMIN_PASSWORD_HASH : '';
  if ($hash === '' || $password === '') return false;
  return password_verify($password, $hash);
}

/* =========================================================
   Admin login — IP-based rate limiting.

   The delay in api/api_admin_login.php slows down a single browser
   session, but does nothing against an attacker who just drops cookies
   between attempts. This blocks by source IP regardless of session
   state: file-based JSON bucket per IP (same pattern as the public form
   burst-throttle in api/api_enquiry.php) since this app has no database.
   ========================================================= */

const ADMIN_LOGIN_MAX_ATTEMPTS   = 5;
const ADMIN_LOGIN_WINDOW_SECONDS = 900; // 15 minutes

function admin_login_bucket_dir(): ?string {
  $tryDirs = [
    __DIR__ . '/../cache/admin_login_buckets',
    sys_get_temp_dir() . '/admin_login_buckets',
  ];
  foreach ($tryDirs as $d) {
    if (!is_dir($d)) @mkdir($d, 0775, true);
    if (is_dir($d) && is_writable($d)) return $d;
  }
  return null; // couldn't find a writable dir anywhere
}

function admin_login_bucket_file(string $ip): ?string {
  $dir = admin_login_bucket_dir();
  if (!$dir) return null;
  return $dir . '/' . preg_replace('/[^0-9a-f:\.]/i', '_', $ip) . '.json';
}

/**
 * Seconds remaining before this IP may try again, or 0 if not locked out.
 * Fails OPEN (returns 0) if the bucket directory isn't writable — a
 * disk/permissions problem should never lock every admin out entirely.
 */
function admin_login_lockout_remaining(string $ip): int {
  $file = admin_login_bucket_file($ip);
  if (!$file || !is_file($file)) return 0;

  $bucket = json_decode((string)@file_get_contents($file), true) ?: [];
  $count  = (int)($bucket['count'] ?? 0);
  $start  = (int)($bucket['start'] ?? 0);
  $now    = time();

  if ($now - $start > ADMIN_LOGIN_WINDOW_SECONDS) return 0; // window expired, stale bucket
  if ($count < ADMIN_LOGIN_MAX_ATTEMPTS) return 0;

  return max(0, ADMIN_LOGIN_WINDOW_SECONDS - ($now - $start));
}

/** Record one failed attempt for this IP, sliding the window as needed. */
function admin_login_record_failure(string $ip): void {
  $file = admin_login_bucket_file($ip);
  if (!$file) return;

  $now    = time();
  $bucket = ['count' => 0, 'start' => $now];

  if (is_file($file)) {
    $existing = json_decode((string)@file_get_contents($file), true) ?: null;
    if ($existing && ($now - (int)($existing['start'] ?? 0)) <= ADMIN_LOGIN_WINDOW_SECONDS) {
      $bucket = $existing; // still inside the current window — keep counting
    }
  }

  $bucket['count'] = (int)($bucket['count'] ?? 0) + 1;
  @file_put_contents($file, json_encode($bucket), LOCK_EX);
}

/** Clear this IP's failure history — called on every successful login. */
function admin_login_clear_failures(string $ip): void {
  $file = admin_login_bucket_file($ip);
  if ($file && is_file($file)) @unlink($file);
}

/**
 * Guard a page: call at the very top of index.php's routing (before any
 * HTML is emitted) for any page that requires admin auth. Redirects to
 * the login page and stops execution if not logged in.
 */
function require_admin(): void {
  if (!admin_is_logged_in()) {
    header('Location: /admin-login?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/admin-upload'));
    exit;
  }
}