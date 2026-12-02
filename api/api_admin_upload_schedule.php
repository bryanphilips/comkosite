<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/helpers.php';

function admin_back(string $err = '', string $ok = ''): void {
  $qs = [];
  if ($ok !== '')  $qs['ok']  = $ok;
  if ($err !== '') $qs['err'] = $err;
  header('Location: /?p=admin-upload' . ($qs ? ('&' . http_build_query($qs)) : ''));
  exit;
}

if (session_status() === PHP_SESSION_NONE) session_start();

if (!admin_is_logged_in()) {
  header('Location: /?p=admin-login');
  exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
  admin_back('Invalid request method.');
}

try {
  csrf_require((string)($_POST['csrf'] ?? ''));
} catch (Throwable $e) {
  admin_back('Security token expired; please try again.');
}

$label = trim((string)($_POST['label'] ?? ''));
if ($label === '' || mb_strlen($label) > 160) {
  admin_back('Please provide a short period label (e.g. "July 2026 – December 2026").');
}

if (empty($_FILES['schedulefile']) || ($_FILES['schedulefile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
  admin_back('Please choose a PDF file to upload.');
}

$fileTmp  = (string)$_FILES['schedulefile']['tmp_name'];
$fileName = (string)$_FILES['schedulefile']['name'];
$ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

if ($ext !== 'pdf') {
  admin_back('Only .pdf files are supported.');
}
if (($_FILES['schedulefile']['size'] ?? 0) > 15 * 1024 * 1024) {
  admin_back('File is too large (max 15MB).');
}
if (!is_uploaded_file($fileTmp)) {
  admin_back('Upload failed. Please try again.');
}

// Light content check: PDFs start with "%PDF-"
$head = @file_get_contents($fileTmp, false, null, 0, 5);
if ($head !== '%PDF-') {
  admin_back('That file does not look like a valid PDF.');
}

$destPath = __DIR__ . '/../assets/data/auction-schedule-current.pdf';
if (!@move_uploaded_file($fileTmp, $destPath)) {
  admin_back('Could not save the PDF; check folder permissions.');
}
@chmod($destPath, 0644);

$metaPath = __DIR__ . '/../assets/data/auction-schedule-meta.json';
$meta = [
  'label'     => $label,
  'file'      => 'auction-schedule-current.pdf',
  'updatedAt' => date('j M Y'),
];
@file_put_contents($metaPath, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);

admin_back('', 'Auction Schedule PDF updated.');
