<?php
/**
 * lib/xlsx_reader.php — minimal dependency-free .xlsx reader.
 *
 * An .xlsx file is just a ZIP archive of XML parts, so we can read the
 * handful of parts we need with the bundled ZipArchive + SimpleXML/DOM
 * extensions — no Composer package (e.g. PhpSpreadsheet) required.
 *
 * Only supports what the admin-upload forms need: a single flat sheet,
 * first row = headers, subsequent rows = data. Good enough for the
 * market-report data-entry template.
 */

declare(strict_types=1);

class XlsxReadException extends RuntimeException {}

/**
 * Read the first worksheet of an .xlsx file into an array of associative
 * rows keyed by the (trimmed) header text found in row 1.
 *
 * @return array<int, array<string, string>>
 * @throws XlsxReadException
 */
function xlsx_read_first_sheet(string $path): array {
  if (!is_file($path)) {
    throw new XlsxReadException('Uploaded file not found.');
  }

  $zip = new ZipArchive();
  if ($zip->open($path) !== true) {
    throw new XlsxReadException('File is not a valid .xlsx (zip) archive.');
  }

  // Zip-bomb guard: refuse any part that would inflate past 50MB in memory
  // (a genuine market-data sheet is a few hundred KB uncompressed).
  for ($i = 0; $i < $zip->numFiles; $i++) {
    $st = $zip->statIndex($i);
    if ($st && ($st['size'] ?? 0) > 50 * 1024 * 1024) {
      $zip->close();
      throw new XlsxReadException('Workbook is unexpectedly large once unpacked.');
    }
  }

  // ----- Shared strings (optional) -----
  $shared = [];
  $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
  if ($sharedXml !== false) {
    $shared = xlsx_parse_shared_strings($sharedXml);
  }

  // ----- Locate first sheet part -----
  $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
  if ($sheetXml === false) {
    // Fall back: find any worksheet part in the archive
    for ($i = 0; $i < $zip->numFiles; $i++) {
      $name = $zip->getNameIndex($i);
      if ($name !== false && preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
        $sheetXml = $zip->getFromName($name);
        break;
      }
    }
  }
  $zip->close();

  if ($sheetXml === false || $sheetXml === '') {
    throw new XlsxReadException('Could not find worksheet data in the file.');
  }

  $grid = xlsx_parse_sheet($sheetXml, $shared);
  if (!count($grid)) return [];

  // ----- First row = headers -----
  $headerRow = array_shift($grid);
  $headers = [];
  foreach ($headerRow as $col => $val) {
    $h = trim((string)$val);
    if ($h !== '') $headers[$col] = $h;
  }
  if (!count($headers)) {
    throw new XlsxReadException('The first row must contain column headers.');
  }

  $rows = [];
  foreach ($grid as $rawRow) {
    $row = [];
    $hasValue = false;
    foreach ($headers as $col => $label) {
      $v = $rawRow[$col] ?? '';
      $v = is_string($v) ? trim($v) : $v;
      if ($v !== '' && $v !== null) $hasValue = true;
      $row[$label] = $v;
    }
    if ($hasValue) $rows[] = $row;
  }

  return $rows;
}

/** Parse xl/sharedStrings.xml into a numeric-indexed array of strings. */
function xlsx_parse_shared_strings(string $xml): array {
  $out = [];
  $prev = libxml_use_internal_errors(true);
  $doc = simplexml_load_string($xml);
  libxml_use_internal_errors($prev);
  if ($doc === false) return $out;

  foreach ($doc->si as $si) {
    if (isset($si->t)) {
      $out[] = (string)$si->t;
    } else {
      // Rich text: concatenate all <r><t>...</t></r> runs
      $text = '';
      foreach ($si->r as $run) {
        $text .= (string)$run->t;
      }
      $out[] = $text;
    }
  }
  return $out;
}

/**
 * Parse a worksheet XML part into a zero-indexed array of rows, each row
 * an assoc array keyed by column letter (A, B, C, ...).
 */
function xlsx_parse_sheet(string $xml, array $shared): array {
  $prev = libxml_use_internal_errors(true);
  $doc = simplexml_load_string($xml);
  libxml_use_internal_errors($prev);
  if ($doc === false) return [];

  $rows = [];
  $sheetData = $doc->sheetData;
  if (!$sheetData) return [];

  foreach ($sheetData->row as $row) {
    $cells = [];
    foreach ($row->c as $c) {
      $ref  = (string)($c['r'] ?? '');
      $col  = xlsx_col_letters($ref);
      if ($col === '') continue;

      $type = (string)($c['t'] ?? '');
      $value = '';

      if ($type === 's') {
        // shared string index
        $idx = (int)((string)$c->v);
        $value = $shared[$idx] ?? '';
      } elseif ($type === 'inlineStr') {
        $value = isset($c->is->t) ? (string)$c->is->t : '';
      } elseif ($type === 'str') {
        $value = (string)$c->v;
      } elseif ($type === 'b') {
        $value = ((string)$c->v === '1') ? 'TRUE' : 'FALSE';
      } else {
        // numeric (or empty)
        $value = isset($c->v) ? (string)$c->v : '';
      }

      $cells[$col] = $value;
    }
    if (count($cells)) $rows[] = $cells;
  }

  return $rows;
}

/** Extract the column letters from a cell reference like "C7" -> "C". */
function xlsx_col_letters(string $cellRef): string {
  if (preg_match('/^([A-Z]+)\d+$/', $cellRef, $m)) return $m[1];
  return '';
}
