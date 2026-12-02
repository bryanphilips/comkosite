<?php
/**
 * lib/weekly_report.php — weekly CTC market report (Excel) → structured
 * "sale highlights", plus the live snapshot used by the home-page card.
 *
 * Source: the weekly "MARKET REPORT SALE nn EXCEL.xlsx" the desk already
 * prepares (sections: highest prices by mark, packages by grade, kilos vs
 * last year, comparative average prices by origin). The parser looks for
 * the section headings/labels rather than fixed cell addresses, so small
 * layout shifts between weeks don't break it.
 *
 * Store: assets/data/sale-highlights.json — one entry per (year, sale),
 * newest last. Uploading the same sale again replaces that entry.
 */

declare(strict_types=1);

require_once __DIR__ . '/xlsx_reader.php';

const WR_MAIN_GRADES      = ['BP1', 'PF1', 'PD', 'DUST1'];
const WR_SECONDARY_GRADES = ['BP', 'PF', 'DUST', 'FNGS', 'BMF'];

function wr_store_path(): string {
  return dirname(__DIR__) . '/assets/data/sale-highlights.json';
}

/** Raw grid (rows of column-letter => value) of the first worksheet. */
function wr_read_grid(string $path): array {
  $zip = new ZipArchive();
  if ($zip->open($path) !== true) throw new XlsxReadException('File is not a valid .xlsx workbook.');
  for ($i = 0; $i < $zip->numFiles; $i++) {
    $st = $zip->statIndex($i);
    if ($st && ($st['size'] ?? 0) > 50 * 1024 * 1024) { $zip->close(); throw new XlsxReadException('Workbook is unexpectedly large once unpacked.'); }
  }
  $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
  $shared = $sharedXml !== false ? xlsx_parse_shared_strings($sharedXml) : [];
  $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
  if ($sheet === false) {
    for ($i = 0; $i < $zip->numFiles; $i++) {
      $n = (string)$zip->getNameIndex($i);
      if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $n)) { $sheet = $zip->getFromName($n); break; }
    }
  }
  $zip->close();
  if (!$sheet) throw new XlsxReadException('Could not find worksheet data in the file.');
  return xlsx_parse_sheet($sheet, $shared);
}

function wr_num($v): ?float {
  $v = is_string($v) ? trim(str_replace([',', ' '], '', $v)) : $v;
  return is_numeric($v) ? (float)$v : null;
}
function wr_norm(string $s): string { return strtoupper(preg_replace('/[^a-z0-9]/i', '', $s) ?? ''); }

/**
 * Parse a weekly market report workbook.
 * @return array{year:int,sale:int,top_prices:array,grade_avgs:array,packages_sold:array,kilos_sold:?float,kilos_last_year:?float}
 */
function wr_parse(string $path, ?int $saleHint = null, ?int $yearHint = null): array {
  $grid = wr_read_grid($path);
  $out = ['year' => $yearHint ?? 0, 'sale' => $saleHint ?? 0, 'top_prices' => [], 'grade_avgs' => [], 'packages_sold' => [], 'kilos_sold' => null, 'kilos_last_year' => null];

  $n = count($grid);
  for ($i = 0; $i < $n; $i++) {
    $row = $grid[$i];
    $text = implode(' | ', array_map('strval', $row));

    // Sale number: "Comparative average Prices - sale 41/25"
    if (!$out['sale'] && preg_match('#sale\s*(\d{1,2})\s*/\s*(\d{2,4})#i', $text, $m)) {
      $out['sale'] = (int)$m[1];
      $y = (int)$m[2];
      $out['year'] = $out['year'] ?: ($y < 100 ? 2000 + $y : $y);
    }

    // Highest prices by mark: header row has PRICE + GRADE + MARK
    $norm = array_map(fn($v) => wr_norm((string)$v), $row);
    $priceCol = $gradeCol = $markCol = $countryCol = null;
    foreach ($norm as $col => $v) {
      if (str_starts_with($v, 'PRICE')) $priceCol = $col;
      elseif ($v === 'GRADE') $gradeCol = $col;
      elseif ($v === 'MARK') $markCol = $col;
      elseif ($v === 'COUNTRY') $countryCol = $col;
    }
    if ($priceCol && $gradeCol && $markCol) {
      for ($j = $i + 1; $j < $n; $j++) {
        $p = wr_num($grid[$j][$priceCol] ?? '');
        if ($p === null) break;
        $out['top_prices'][] = [
          'price_usc' => $p,
          'grade'     => trim((string)($grid[$j][$gradeCol] ?? '')),
          'mark'      => trim((string)($grid[$j][$markCol] ?? '')),
          'country'   => trim((string)($countryCol ? ($grid[$j][$countryCol] ?? '') : '')),
        ];
      }
      continue;
    }

    // Packages sold by grade: a "Total Sold" row under a header of grades
    $first = '';
    foreach ($row as $v) { if (trim((string)$v) !== '') { $first = wr_norm((string)$v); break; } }
    if ($first === 'TOTALSOLD' && $i > 0) {
      $hdr = $grid[$i - 1];
      foreach ($hdr as $col => $g) {
        $g = strtoupper(trim((string)$g));
        $v = wr_num($row[$col] ?? '');
        if ($g !== '' && $v !== null) $out['packages_sold'][$g] = $v;
      }
      continue;
    }
    if (str_starts_with($first, 'GRANDTOTALSSOLDINKILOS')) {
      foreach ($row as $v) { if (($x = wr_num($v)) !== null) { $out['kilos_sold'] = $x; break; } }
      continue;
    }
    if (str_starts_with($first, 'KILOSSAMESALE')) {
      foreach ($row as $v) { if (($x = wr_num($v)) !== null) { $out['kilos_last_year'] = $x; break; } }
      continue;
    }

    // Comparative average prices by origin: header "GRADE | EOR | ... | KENYA ..."
    if ($first === 'GRADE' && in_array('KENYA', $norm, true)) {
      $origins = [];
      $gradeColA = array_search('GRADE', $norm, true);
      foreach ($norm as $col => $v) if ($col !== $gradeColA && $v !== '') $origins[$col] = $v;
      for ($j = $i + 1; $j < $n; $j++) {
        $g = strtoupper(trim((string)($grid[$j][$gradeColA] ?? '')));
        if ($g === '' || str_starts_with(wr_norm($g), 'GRAND')) break;
        foreach ($origins as $col => $o) {
          $v = wr_num($grid[$j][$col] ?? '');
          if ($v !== null && $v > 0) $out['grade_avgs'][$o][$g] = round($v, 1);
        }
      }
    }
  }

  if (!$out['sale'] || !$out['year']) throw new XlsxReadException('Could not find the sale number (e.g. "sale 41/25") in the report.');
  if (!$out['top_prices'] && !$out['grade_avgs']) throw new XlsxReadException('No price tables found. Is this the weekly market report workbook?');
  return $out;
}

function wr_load(): array {
  $f = wr_store_path();
  $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
  return is_array($d) ? $d : [];
}

/** Insert or replace one sale's highlights; keeps the list sorted oldest → newest. */
function wr_save(array $entry): bool {
  $all = array_values(array_filter(wr_load(), fn($e) => !((int)$e['year'] === (int)$entry['year'] && (int)$e['sale'] === (int)$entry['sale'])));
  $entry['uploaded_at'] = date('c');
  $all[] = $entry;
  usort($all, fn($a, $b) => [(int)$a['year'], (int)$a['sale']] <=> [(int)$b['year'], (int)$b['sale']]);
  $f = wr_store_path();
  $tmp = $f . '.tmp' . bin2hex(random_bytes(4));
  $json = json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) return false;
  if (!@rename($tmp, $f)) { @unlink($tmp); return false; }
  return true;
}

/* ===================================================================
   Snapshot for the home-page card — every slide is optional and only
   appears when the underlying data really exists.
   =================================================================== */

function wr_read_json(string $name): array {
  $f = dirname(__DIR__) . '/assets/data/' . $name;
  $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
  if (!is_array($d)) return [];
  usort($d, fn($a, $b) => [(int)($a['year'] ?? 0), (int)($a['sale'] ?? 0)] <=> [(int)($b['year'] ?? 0), (int)($b['sale'] ?? 0)]);
  return $d;
}

/** Average of a grade list for one origin, in USD/kg. */
function wr_grade_avg(array $avgs, array $grades): ?float {
  $v = array_values(array_filter(array_map(fn($g) => $avgs[$g] ?? null, $grades), fn($x) => $x !== null));
  return $v ? round(array_sum($v) / count($v) / 100, 2) : null;
}

function market_snapshot(): array {
  $s = [];

  // 1) Combrok's latest CTC sale (broker dataset)
  $broker = wr_read_json('ctc-broker.json');
  if ($broker) {
    $last = end($broker);
    $prev = count($broker) > 1 ? $broker[count($broker) - 2] : null;
    $off = (float)($last['qty_offered'] ?? 0);
    $s['combrok'] = [
      'year'   => (int)$last['year'], 'sale' => (int)$last['sale'],
      'price'  => (float)($last['avg_prc'] ?? 0),
      'delta'  => $prev ? round((float)$last['avg_prc'] - (float)$prev['avg_prc'], 2) : null,
      'sold'   => (float)($last['qty_sold'] ?? 0),
      'abs'    => $off > 0 ? round((float)$last['qty_sold'] / $off * 100, 1) : null,
      'lots'   => (int)($last['sold_lots'] ?? 0),
      'series' => array_map(fn($r) => (float)($r['avg_prc'] ?? 0), array_slice($broker, -14)),
    ];

    // 2) Combrok vs whole auction for the same sale
    foreach (array_reverse(wr_read_json('ctc-auction.json')) as $a) {
      if ((int)$a['year'] === (int)$last['year'] && (int)$a['sale'] === (int)$last['sale']) {
        $s['vs_auction'] = ['year' => (int)$a['year'], 'sale' => (int)$a['sale'], 'combrok' => (float)$last['avg_prc'], 'auction' => (float)$a['avg_prc']];
        break;
      }
    }
  }

  // 3) Orthodox — Combrok's latest orthodox sale
  $ortho = wr_read_json('orthodox-broker.json');
  if ($ortho) {
    $o = end($ortho);
    $s['orthodox'] = ['year' => (int)$o['year'], 'sale' => (int)$o['sale'], 'price' => (float)($o['avg_prc'] ?? 0),
      'sold' => (float)($o['qty_sold'] ?? 0), 'series' => array_map(fn($r) => (float)($r['avg_prc'] ?? 0), array_slice($ortho, -14))];
  }

  // 4–7) From the weekly market report highlights
  $hl = wr_load();
  if ($hl) {
    $w = end($hl);
    $top = $w['top_prices'] ?? [];
    usort($top, fn($a, $b) => $b['price_usc'] <=> $a['price_usc']);
    if ($top) $s['week_top'] = ['year' => (int)$w['year'], 'sale' => (int)$w['sale'], 'best' => $top[0], 'others' => array_slice($top, 1, 3)];

    // highest single price across every uploaded report this year
    $yearBest = null; $reports = 0;
    foreach ($hl as $e) {
      if ((int)$e['year'] !== (int)$w['year']) continue;
      $reports++;
      foreach ($e['top_prices'] ?? [] as $t) {
        if (!$yearBest || $t['price_usc'] > $yearBest['price_usc']) $yearBest = $t + ['sale' => (int)$e['sale']];
      }
    }
    if ($yearBest) $s['year_top'] = ['year' => (int)$w['year'], 'best' => $yearBest, 'reports' => $reports];

    $ken = $w['grade_avgs']['KENYA'] ?? null;
    if ($ken) {
      $pick = fn(array $grades) => array_values(array_filter(array_map(fn($g) => isset($ken[$g]) ? ['grade' => $g, 'usd' => round($ken[$g] / 100, 2)] : null, $grades)));
      $main = $pick(WR_MAIN_GRADES); $sec = $pick(WR_SECONDARY_GRADES);
      if ($main) $s['main_grades'] = ['year' => (int)$w['year'], 'sale' => (int)$w['sale'], 'avg' => wr_grade_avg($ken, WR_MAIN_GRADES), 'grades' => $main];
      if ($sec)  $s['secondary_grades'] = ['year' => (int)$w['year'], 'sale' => (int)$w['sale'], 'avg' => wr_grade_avg($ken, WR_SECONDARY_GRADES), 'grades' => $sec];
    }
    if (!empty($w['kilos_sold'])) {
      $s['volume'] = ['year' => (int)$w['year'], 'sale' => (int)$w['sale'], 'kilos' => (float)$w['kilos_sold'], 'last_year' => $w['kilos_last_year'] ? (float)$w['kilos_last_year'] : null];
    }
  }

  return $s;
}
