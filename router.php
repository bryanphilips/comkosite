<?php
/**
 * router.php — local development router for PHP's built-in server:
 *   php -S localhost:8080 router.php
 *
 * Mirrors the production Nginx rules (deploy/nginx-comksite.conf) so the
 * site behaves the same locally:
 *   - private/internal paths are refused (403), like Nginx's deny rules
 *   - real static files are served as-is; /api/*.php endpoints run directly
 *   - clean URLs (/services) are mapped to index.php?p=services
 */
$uri  = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$path = __DIR__ . $uri;

// Same deny list as production: dotfiles, tooling, docs, backups, vendor.
if (preg_match('#(^|/)\.(?!well-known)|^/(vendor|deploy|tools|templates|lib|documentation|invoices|_backups|cache)(/|$)|^/(composer\.(json|lock)|Dockerfile|router\.php|config\.php|submit\.php|request_submit\.php|[^/]+\.sh)$#i', $uri)) {
  http_response_code(403);
  echo 'Forbidden';
  return true;
}

if ($uri !== '/' && is_file($path)) {
  return false;
}

// Clean URL: /services or /services/ -> index.php?p=services
if (preg_match('#^/([a-z0-9-]+)/?$#', $uri, $m)) {
  $_GET['p'] = $m[1];
}

require __DIR__ . '/index.php';
