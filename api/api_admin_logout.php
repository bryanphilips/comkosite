<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/helpers.php';

// Logout must be a POST with a valid CSRF token, so a third-party page
// can't sign an admin out by embedding <img src="/api/api_admin_logout.php">.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
  header('Location: /admin-upload');
  exit;
}
try {
  csrf_require((string)($_POST['csrf'] ?? ''));
} catch (Throwable $e) {
  header('Location: /admin-upload');
  exit;
}

admin_logout();
header('Location: /admin-login');
exit;
