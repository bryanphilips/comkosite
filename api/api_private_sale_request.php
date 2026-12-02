<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');

function ok(array $data = []): void {
  echo json_encode(['success' => true] + $data, JSON_UNESCAPED_SLASHES);
  exit;
}
function fail(string $msg, int $code = 400, array $extra = []): void {
  http_response_code($code);
  $p = ['success' => false, 'error' => $msg];
  if (APP_ENV !== 'production' && $extra) $p['detail'] = $extra;
  echo json_encode($p, JSON_UNESCAPED_SLASHES);
  exit;
}

try {
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Invalid request method.', 405);

  $raw = file_get_contents('php://input');
  if ($raw === false || $raw === '') fail('No payload.');
  $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

  // CSRF
  $csrf = (string)($data['csrf'] ?? '');
  if (function_exists('csrf_require')) {
    try { csrf_require($csrf); } catch (\Throwable $t) { fail('Security token mismatch.', 403); }
  } else {
    if (empty($_SESSION['csrf']) || $csrf === '' || !hash_equals($_SESSION['csrf'], $csrf)) {
      fail('Security token mismatch.', 403);
    }
  }

  // Honeypot
  if (!empty($data['hp'] ?? '')) fail('Bot detected.', 400);

  // Fields
  $name     = trim((string)($data['name'] ?? ''));
  $phone    = trim((string)($data['phone'] ?? ''));
  $email    = trim((string)($data['email'] ?? ''));
  $teaTypes = (array)($data['teaTypes'] ?? []);
  $rows     = (array)($data['rows'] ?? []);

  if ($name === '' || $phone === '' || $email === '' || empty($teaTypes)) {
    fail('Missing required fields.');
  }
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Invalid email.');
  if (empty($rows)) fail('Please provide at least one line.');

  // Normalize + validate each line. Grade and Net Weight are required per
  // line (matches the form's markup); Garden Mark and Packages are optional.
  $lines = [];
  foreach ($rows as $i => $r) {
    $gardenMark = trim((string)($r['gardenMark'] ?? ''));
    $grade      = trim((string)($r['grade'] ?? ''));
    $packages   = trim((string)($r['packages'] ?? ''));
    $netWeight  = trim((string)($r['netWeight'] ?? ''));

    if ($grade === '' || $netWeight === '') {
      fail('Grade and Net Weight are required for every line (row '.($i + 1).').');
    }
    if (!is_numeric($netWeight) || (float)$netWeight <= 0) {
      fail('Invalid net weight (row '.($i + 1).').');
    }

    $lines[] = [
      'gardenMark' => $gardenMark,
      'grade'      => $grade,
      'packages'   => $packages,
      'netWeight'  => $netWeight,
    ];
  }

  // Throttle 60s
  $now = time(); $key = 'ps_req_last'; $last = (int)($_SESSION[$key] ?? 0);
  if ($now - $last < 60) fail('Please wait a moment before sending again.', 429);

  // reCAPTCHA
  $capResp = (string)($data['g-recaptcha-response'] ?? '');
  if (RECAPTCHA_SECRET) {
    $cap = recaptcha_verify($capResp, $_SERVER['REMOTE_ADDR'] ?? '');
    if (empty($cap['ok'])) fail($cap['err'] ?? 'CAPTCHA not valid.');
  } elseif (APP_ENV === 'production') {
    fail('CAPTCHA not configured.', 500);
  }

  // Compose
  $ref     = 'PSR-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
  $dateStr = date('Y-m-d H:i:s');
  $types   = implode(', ', array_map('strval', $teaTypes));

  // Admin email (plain) — one line per requested lot
  $linesTxt = [];
  foreach ($lines as $l) {
    $linesTxt[] = sprintf(
      "Garden:%s | Grade:%s | Pkgs:%s | Net kg:%s",
      ($l['gardenMark'] !== '' ? $l['gardenMark'] : 'Not specified'),
      $l['grade'],
      ($l['packages'] !== '' ? $l['packages'] : 'Not specified'),
      $l['netWeight']
    );
  }
  $adminBody = implode("\r\n", [
    'Private Sale Request',
    'Ref:    ' . $ref,
    'Date:   ' . $dateStr,
    '',
    'Name:   ' . $name,
    'Phone:  ' . $phone,
    'Email:  ' . $email,
    'Tea:    ' . $types,
    '',
    'Lines:',
    implode("\r\n", $linesTxt),
  ]);

  $firstGrade = $lines[0]['grade'] ?? '';
  $okAdmin = send_mail(NOTIFY_SALES_EMAIL, NOTIFY_SALES_NAME, "Private Sale Request from {$name} ({$firstGrade})", $adminBody);
  if (!$okAdmin) fail('Message could not be sent. Please try later.', 500);

  // Build HTML table for ack (same layout pattern as the Offer form's ack)
  $tableHtml = '<table style="width:100%;border-collapse:collapse;font:14px/1.4 system-ui">'
             . '<thead><tr>'
             . '<th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left">Garden Mark</th>'
             . '<th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left">Grade</th>'
             . '<th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left">Packages</th>'
             . '<th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left">Net Weight (kg)</th>'
             . '</tr></thead><tbody>';
  foreach ($lines as $l) {
    $tableHtml .= '<tr>'
      . '<td style="border:1px solid #e5e7eb;padding:6px 8px">'.htmlspecialchars($l['gardenMark'] !== '' ? $l['gardenMark'] : 'Not specified').'</td>'
      . '<td style="border:1px solid #e5e7eb;padding:6px 8px">'.htmlspecialchars($l['grade']).'</td>'
      . '<td style="border:1px solid #e5e7eb;padding:6px 8px">'.htmlspecialchars($l['packages'] !== '' ? $l['packages'] : 'Not specified').'</td>'
      . '<td style="border:1px solid #e5e7eb;padding:6px 8px">'.htmlspecialchars($l['netWeight']).'</td>'
      . '</tr>';
  }
  $tableHtml .= '</tbody></table>';

  // Ack to user (HTML)
  $tplPath = __DIR__ . '/../templates/email/ack_private_sale_request.html';
  $vars = [
    'name'          => $name,
    'ref'           => $ref,
    'date'          => $dateStr,
    'tea_types'     => $types,
    'lines_html'    => $tableHtml, // RAW
    'app_name'      => APP_NAME,
    'portal_url'    => APP_URL,
    'support_email' => NOTIFY_SALES_EMAIL,
  ];
  $html = is_file($tplPath) ? email_template_render($tplPath, $vars, ['lines_html']) : '';

  $ackSubj = "We received your Private Sale request (Ref: {$ref})";
  $ackTxtLines = ["Hi {$name},", "", "Thanks for your Private Sale request. We’ll respond shortly.", "Reference: {$ref}", "Date: {$dateStr}", "Tea Types: {$types}", "", "Lines:"];
  foreach ($linesTxt as $lt) { $ackTxtLines[] = $lt; }
  $ackTxtLines[] = "";
  $ackTxtLines[] = APP_NAME . " (" . APP_URL . ")";
  $ackTxt = implode("\r\n", $ackTxtLines);

  if ($html) {
    // Use PHPMailer directly for HTML
    $ack = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
      configure_mailer($ack);
      $ack->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
      $ack->addAddress($email, $name);
      $ack->Subject = $ackSubj;
      $ack->isHTML(true);
      $ack->Body = $html;
      $ack->AltBody = $ackTxt;
      $ack->send();
    } catch (\Throwable $t) { /* ignore ack errors */ }
  } else {
    @send_mail($email, $name, $ackSubj, $ackTxt);
  }

  $_SESSION[$key] = $now;
  ok();
} catch (\Throwable $e) {
  if (APP_ENV !== 'production') error_log('PS REQUEST ERROR: '.$e->getMessage());
  fail('Server error. Please try again.', 500);
}