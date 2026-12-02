<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/xlsx_reader.php';

function admin_back(string $err = '', string $ok = ''): void {
  $qs = [];
  if ($ok !== '')  $qs['ok']  = $ok;
  if ($err !== '') $qs['err'] = $err;
  header('Location: /?p=admin-upload' . ($qs ? ('&' . http_build_query($qs)) : ''));
  exit;
}

/** Normalize a header label for loose matching: "Qty Offered (Kg)" -> "qtyofferedkg" */
function admin_norm_header(string $s): string {
  return strtolower(preg_replace('/[^a-z0-9]/i', '', $s) ?? '');
}

/** Find the first row-key whose normalized header matches one of $aliases. */
function admin_pick(array $row, array $aliases) {
  foreach ($row as $key => $val) {
    $norm = admin_norm_header((string)$key);
    if (in_array($norm, $aliases, true)) return $val;
  }
  return null;
}

/** Atomic JSON write (temp file + rename). */
function admin_write_json_atomic(string $path, array $data): bool {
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
  admin_back('Invalid request method.');
}

try {
  csrf_require((string)($_POST['csrf'] ?? ''));
} catch (Throwable $e) {
  admin_back('Security token expired; please try again.');
}

$teaType = (string)($_POST['tea_type'] ?? '');
if (!in_array($teaType, ['ctc', 'orthodox'], true)) {
  admin_back('Please choose a valid tea type.');
}

$dataset = (string)($_POST['dataset'] ?? '');
if (!in_array($dataset, ['broker', 'auction'], true)) {
  admin_back('Please choose a valid dataset.');
}

$yearExisting = (string)($_POST['year_existing'] ?? '');
$year = 0;
if ($yearExisting === '__new__') {
  $year = (int)($_POST['year_new'] ?? 0);
} else {
  $year = (int)$yearExisting;
}
if ($year < 2000 || $year > 2100) {
  admin_back('Please provide a valid year.');
}

if (empty($_FILES['datafile']) || ($_FILES['datafile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
  admin_back('Please choose an .xlsx file to upload.');
}

$fileTmp  = (string)$_FILES['datafile']['tmp_name'];
$fileName = (string)$_FILES['datafile']['name'];
$ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

if ($ext !== 'xlsx') {
  admin_back('Only .xlsx files are supported.');
}
if (($_FILES['datafile']['size'] ?? 0) > 8 * 1024 * 1024) {
  admin_back('File is too large (max 8MB).');
}
if (!is_uploaded_file($fileTmp)) {
  admin_back('Upload failed. Please try again.');
}

// .xlsx files are zip archives — a real one starts with the "PK" signature.
$sig = (string)@file_get_contents($fileTmp, false, null, 0, 2);
if ($sig !== 'PK') {
  admin_back('That file does not look like a valid .xlsx workbook.');
}

if (!extension_loaded('zip') || !class_exists('ZipArchive')) {
  admin_back('Server is missing the PHP zip extension needed to read Excel files. Please ask your host to enable ext-zip.');
}

// Copy to a real .xlsx-suffixed temp path (ZipArchive is happier with a real extension).
$workPath = sys_get_temp_dir() . '/admin_upload_' . bin2hex(random_bytes(6)) . '.xlsx';
if (!@copy($fileTmp, $workPath)) {
  admin_back('Could not read the uploaded file.');
}

try {
  $sheetRows = xlsx_read_first_sheet($workPath);
} catch (Throwable $e) {
  @unlink($workPath);
  admin_back('Could not parse the Excel file: ' . $e->getMessage());
} finally {
  @unlink($workPath);
}

if (!count($sheetRows)) {
  admin_back('The uploaded sheet has no data rows.');
}

$aliasMap = [
  'sale'         => ['sale', 'saleno', 'saleno', 'saleno', 'salenumber', 'salenumber', 'sale#'],
  'offered_lots' => ['offeredlots', 'lotsoffered'],
  'sold_lots'    => ['soldlots', 'lotssold'],
  'qty_offered'  => ['qtyofferedkg', 'qtyoffered', 'quantityofferedkg', 'quantityoffered'],
  'qty_sold'     => ['qtysoldkg', 'qtysold', 'quantitysoldkg', 'quantitysold'],
  'avg_prc'      => ['avgpriceusdkg', 'avgprice', 'averagepriceusdkg', 'avgprc', 'avgpriceusdperkg'],
];
// dedupe alias lists
foreach ($aliasMap as $k => $v) $aliasMap[$k] = array_values(array_unique($v));

$parsed = [];
foreach ($sheetRows as $row) {
  $sale = admin_pick($row, $aliasMap['sale']);
  $sale = (int)preg_replace('/[^\d\-]/', '', (string)$sale);
  if ($sale <= 0) continue; // skip rows without a sale number

  $parsed[] = [
    'year'         => $year,
    'sale'         => $sale,
    'offered_lots' => (int)round((float)str_replace(',', '', (string)admin_pick($row, $aliasMap['offered_lots']))),
    'sold_lots'    => (int)round((float)str_replace(',', '', (string)admin_pick($row, $aliasMap['sold_lots']))),
    'qty_offered'  => (int)round((float)str_replace(',', '', (string)admin_pick($row, $aliasMap['qty_offered']))),
    'qty_sold'     => (int)round((float)str_replace(',', '', (string)admin_pick($row, $aliasMap['qty_sold']))),
    'avg_prc'      => round((float)str_replace(',', '', (string)admin_pick($row, $aliasMap['avg_prc'])), 2),
  ];
}

if (!count($parsed)) {
  admin_back('No valid rows found; make sure the "Sale" column is filled in.');
}

$dataPath = __DIR__ . '/../assets/data/' . $teaType . '-' . $dataset . '.json';

$existing = [];
if (is_file($dataPath)) {
  $decoded = json_decode((string)@file_get_contents($dataPath), true);
  if (is_array($decoded)) $existing = $decoded;
}

// Index existing rows by "year|sale" so matching sales are updated in place,
// and every other year/sale already on file is left untouched.
$byKey = [];
foreach ($existing as $i => $row) {
  $k = ((int)($row['year'] ?? 0)) . '|' . ((int)($row['sale'] ?? 0));
  $byKey[$k] = $i;
}

$updated = 0;
$added = 0;
foreach ($parsed as $rec) {
  $k = $rec['year'] . '|' . $rec['sale'];
  if (isset($byKey[$k])) {
    $existing[$byKey[$k]] = $rec;
    $updated++;
  } else {
    $existing[] = $rec;
    $byKey[$k] = array_key_last($existing);
    $added++;
  }
}

usort($existing, function ($a, $b) {
  return ((int)$a['year'] <=> (int)$b['year']) ?: ((int)$a['sale'] <=> (int)$b['sale']);
});

if (!admin_write_json_atomic($dataPath, $existing)) {
  admin_back('Could not save the data file; check folder permissions.');
}

$teaLabel = $teaType === 'ctc' ? 'CTC' : 'Orthodox';
$datasetLabel = $dataset === 'broker' ? 'COMBROK Auction Report' : 'Mombasa Auction Report';
$label = "{$teaLabel}: {$datasetLabel}";
admin_back('', "{$label}: {$added} new sale(s) added, {$updated} updated for {$year}.");
