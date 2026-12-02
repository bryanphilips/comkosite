<?php
declare(strict_types=1);

/**
 * Admin: upload the weekly CTC market report workbook. Parsed by
 * lib/weekly_report.php into assets/data/sale-highlights.json, which
 * feeds the rotating "live market" card on the home page.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/weekly_report.php';

function wr_back(string $err = '', string $ok = ''): void {
  $qs = array_filter(['ok' => $ok, 'err' => $err], fn($v) => $v !== '');
  header('Location: /admin-upload' . ($qs ? '?' . http_build_query($qs) : ''));
  exit;
}

if (!admin_is_logged_in()) { header('Location: /admin-login'); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wr_back('Invalid request method.');
try { csrf_require((string)($_POST['csrf'] ?? '')); } catch (Throwable $e) { wr_back('Security token expired; please try again.'); }

$f = $_FILES['reportfile'] ?? null;
if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) wr_back('Please choose the weekly report .xlsx file.');
if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'xlsx') wr_back('Only .xlsx files are supported.');
if (($f['size'] ?? 0) > 8 * 1024 * 1024) wr_back('File is too large (max 8MB).');
if (!is_uploaded_file((string)$f['tmp_name'])) wr_back('Upload failed. Please try again.');
if ((string)@file_get_contents((string)$f['tmp_name'], false, null, 0, 2) !== 'PK') wr_back('That file does not look like a valid .xlsx workbook.');
if (!class_exists('ZipArchive')) wr_back('Server is missing the PHP zip extension needed to read Excel files.');

$work = sys_get_temp_dir() . '/weekly_' . bin2hex(random_bytes(6)) . '.xlsx';
if (!@copy((string)$f['tmp_name'], $work)) wr_back('Could not read the uploaded file.');

try {
  $entry = wr_parse($work);
} catch (Throwable $e) {
  wr_back('Could not read the report: ' . $e->getMessage());
} finally {
  @unlink($work);
}

if (!wr_save($entry)) wr_back('Could not save the report data; check folder permissions on assets/data.');

$top = $entry['top_prices'] ? max(array_column($entry['top_prices'], 'price_usc')) / 100 : null;
wr_back('', sprintf('Weekly report for Sale %d/%d saved: %d top prices, %d origins of grade averages%s.',
  $entry['sale'], $entry['year'], count($entry['top_prices']), count($entry['grade_avgs']),
  $top ? sprintf(', top price $%.2f/kg', $top) : ''));
