<?php
/* pages/admin-login.php — restricted staff sign-in for the data-upload tool */

$next = $_GET['next'] ?? '/admin-upload';
$next = (is_string($next) && str_starts_with($next, '/')) ? $next : '/admin-upload';

$err  = $_GET['err'] ?? '';
$mins = max(1, (int)($_GET['mins'] ?? 15));
$errMsg = match ($err) {
  '1' => 'Incorrect username or password.',
  '2' => 'Security token expired; please try again.',
  '3' => 'Admin login is not configured yet.',
  '4' => "Too many failed attempts from this network. Please try again in about {$mins} minute" . ($mins === 1 ? '' : 's') . '.',
  default => '',
};

$alreadyIn = function_exists('admin_is_logged_in') && admin_is_logged_in();
?>

<section class="admin-auth-wrap">
  <div class="admin-auth-card">
    <span class="admin-auth-glow" aria-hidden="true"></span>

    <h1 class="admin-auth-title">Staff Sign-in</h1>
    <p class="admin-auth-sub muted">Restricted area for market report &amp; auction schedule data uploads.</p>

    <?php if ($alreadyIn): ?>
      <div class="admin-auth-note">
        You're already signed in.
        <a class="btn btn-brand admin-auth-submit" href="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">
          <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M13 5l7 7-7 7M20 12H4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
          <span>Go to Data Upload</span>
        </a>
        <a class="admin-auth-logout" href="/api/api_admin_logout.php">Sign out</a>
      </div>
    <?php else: ?>

      <?php if ($errMsg !== ''): ?>
        <div class="admin-auth-error" role="alert"><?= htmlspecialchars($errMsg, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <form class="admin-auth-form" method="post" action="/api/api_admin_login.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="next" value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">

        <!-- Honeypot (hidden from real users) -->
        <div class="hp-field" aria-hidden="true">
          <label for="admin-hp">Leave blank</label>
          <input type="text" id="admin-hp" name="hp" tabindex="-1" autocomplete="off">
        </div>

        <label class="admin-field">
          <span>Username</span>
          <input type="text" name="username" required autocomplete="username" autofocus>
        </label>

        <label class="admin-field">
          <span>Password</span>
          <input type="password" name="password" required autocomplete="current-password">
        </label>

        <button class="btn btn-brand admin-auth-submit" type="submit">
          <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M10 17l5-5-5-5M15 12H3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
          <span>Sign In to Dashboard</span>
        </button>
      </form>

    <?php endif; ?>
  </div>
</section>
