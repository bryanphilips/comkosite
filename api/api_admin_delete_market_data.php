<?php
declare(strict_types=1);

/**
 * api_admin_delete_market_data.php — delete sale data (one sale or a whole
 * year for one tea type / dataset) or one weekly market report.
 *
 * Why this exists: the upload endpoint (api_admin_upload_market_data.php)
 * merges by "year|sale" — it updates matching sale numbers and adds new
 * ones, but never removes a sale number that isn't present in the newly
 * uploaded file. If a wrong file was uploaded (e.g. 54 sales for 2022 when
 * only 51 are correct), re-uploading the correct file leaves the 3 stale
 * sales behind. This endpoint clears an entire year for one dataset so the
 * corrected file can be re-uploaded cleanly.
 *
 * Guardrails (this is a destructive, irreversible action):
 *  - Requires an authenticated admin session (require_admin-equivalent check).
 *  - Requires a valid CSRF token.
 *  - Requires the current admin password to be re-entered and verified,
 *    even though the session is already logged in.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/helpers.php';

function admin_del_back(string $err = '', string $ok = ''): void {
  $qs = [];
  if ($ok !== '')  $qs['ok']  = $ok;
  if ($err !== '') $qs['err'] = $err;
  header('Location: /?p=admin-upload' . ($qs ? ('&' . http_build_query($qs)) : ''));
  exit;
}

/** Atomic JSON write (temp file + rename). */
function admin_del_write_json_atomic(string $path, array $data): bool {
  $tmp = $path . '.tmp' . bin2hex(random_bytes(4));
  $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  if ($json === false) return false;
  if (@file_put_contents($tmp, $json, LOCK_EX) === false) return false;
  if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
  return true;
}

if (session_status() === PHP_SESSION_NONE) session_start();

if (!admin_is_logged_in()) {
  header('Location: /?p=admin-login');
  exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
  admin_del_back('Invalid request method.');
}

try {
  csrf_require((string)($_POST['csrf'] ?? ''));
} catch (Throwable $e) {
  admin_del_back('Security token expired; please try again.');
}

// Re-confirm identity before doing anything destructive. Logged-in session
// alone is not enough here — the currently logged-in admin must also type
// their password again.
$confirmPassword = (string)($_POST['confirm_password'] ?? '');
if (!admin_verify_password($confirmPassword)) {
  admin_del_back('Incorrect password; nothing was deleted.');
}

$what = (string)($_POST['what'] ?? 'sales');
if (!in_array($what, ['sales', 'weekly'], true)) {
  admin_del_back('Please choose what to delete.');
}

$year = (int)($_POST['year'] ?? 0);
if ($year < 2000 || $year > 2100) {
  admin_del_back('Please choose a valid year.');
}

// Optional single sale; empty or "all" means the whole year (sale data only).
$saleRaw = trim((string)($_POST['sale'] ?? ''));
$sale = ($saleRaw === '' || $saleRaw === 'all') ? 0 : (int)$saleRaw;
if ($saleRaw !== '' && $saleRaw !== 'all' && ($sale < 1 || $sale > 99)) {
  admin_del_back('Please choose a valid sale.');
}

/* ---------- weekly market report: one sale at a time ---------- */
if ($what === 'weekly') {
  require_once __DIR__ . '/../lib/weekly_report.php';
  if ($sale === 0) admin_del_back('Please choose the weekly report (sale) to delete.');
  $path = wr_store_path();
  $all = is_file($path) ? json_decode((string)@file_get_contents($path), true) : [];
  if (!is_array($all)) $all = [];
  $kept = array_values(array_filter($all, fn($e) => !((int)($e['year'] ?? 0) === $year && (int)($e['sale'] ?? 0) === $sale)));
  if (count($kept) === count($all)) {
    admin_del_back(sprintf('No weekly report found for sale %02d/%d; nothing to delete.', $sale, $year));
  }
  if (!admin_del_write_json_atomic($path, $kept)) {
    admin_del_back('Could not save the weekly report file; check folder permissions.');
  }
  admin_del_back('', sprintf('Weekly report for sale %02d/%d deleted.', $sale, $year));
}

/* ---------- sale data: one sale or a whole year ---------- */
$teaType = (string)($_POST['tea_type'] ?? '');
if (!in_array($teaType, ['ctc', 'orthodox'], true)) {
  admin_del_back('Please choose a valid tea type.');
}

$dataset = (string)($_POST['dataset'] ?? '');
if (!in_array($dataset, ['broker', 'auction'], true)) {
  admin_del_back('Please choose a valid dataset.');
}

$dataPath = __DIR__ . '/../assets/data/' . $teaType . '-' . $dataset . '.json';

if (!is_file($dataPath)) {
  admin_del_back('No data file found for that tea type / dataset.');
}

$existing = json_decode((string)@file_get_contents($dataPath), true);
if (!is_array($existing)) $existing = [];

$kept = [];
$removed = 0;
foreach ($existing as $row) {
  $match = (int)($row['year'] ?? 0) === $year && ($sale === 0 || (int)($row['sale'] ?? 0) === $sale);
  if ($match) $removed++; else $kept[] = $row;
}

$scope = $sale ? sprintf('sale %02d/%d', $sale, $year) : (string)$year;
if ($removed === 0) {
  admin_del_back("No records found for {$scope} in that dataset; nothing to delete.");
}

if (!admin_del_write_json_atomic($dataPath, array_values($kept))) {
  admin_del_back('Could not save the data file; check folder permissions.');
}

$teaLabel = $teaType === 'ctc' ? 'CTC' : 'Orthodox';
$datasetLabel = $dataset === 'broker' ? 'Combrok' : 'Mombasa Auction';
admin_del_back('', "{$teaLabel} · {$datasetLabel}: deleted {$removed} sale record(s) for {$scope}.");
