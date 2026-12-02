<?php
/* pages/admin-upload.php — Admin data dashboard
 * Status cards + one tabbed upload card (Sale data, Weekly report,
 * Auction schedule, Delete). Self-contained stylesheet, so the same file
 * runs on the current live site and on the redesign. Endpoints and form
 * field names are unchanged.
 */
require_once __DIR__ . '/../lib/weekly_report.php';

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$v = static fn(string $p) => $p . '?v=' . (is_file(__DIR__ . '/..' . $p) ? filemtime(__DIR__ . '/..' . $p) : '1');
$csrf = csrf_token();
$dataDir = __DIR__ . '/../assets/data/';

function adm_dataset(string $file): array {
  $rows = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
  if (is_array($rows) && isset($rows['data']) && is_array($rows['data'])) $rows = $rows['data'];
  $rows = is_array($rows) ? array_values(array_filter($rows, fn($r) => is_array($r) && isset($r['year'], $r['sale']))) : [];
  $years = array_values(array_unique(array_map(fn($r) => (int)$r['year'], $rows)));
  sort($years);
  $latest = null;
  foreach ($rows as $r) {
    $k = (int)$r['year'] * 100 + (int)$r['sale'];
    if (!$latest || $k > $latest['k']) $latest = ['k' => $k, 'year' => (int)$r['year'], 'sale' => (int)$r['sale']];
  }
  $byYear = [];
  foreach ($rows as $r) $byYear[(int)$r['year']][] = (int)$r['sale'];
  foreach ($byYear as &$list) { $list = array_values(array_unique($list)); sort($list); }
  unset($list);
  krsort($byYear);
  $table = array_map(fn($r) => [
    (int)$r['year'], (int)$r['sale'],
    (int)($r['offered_lots'] ?? 0), (int)($r['sold_lots'] ?? 0),
    (int)($r['qty_offered'] ?? 0), (int)($r['qty_sold'] ?? 0),
    (float)($r['avg_prc'] ?? 0),
  ], $rows);
  return ['rows' => count($rows), 'years' => $years, 'latest' => $latest, 'byYear' => $byYear, 'table' => $table];
}

$teaLabels = ['ctc' => 'CTC', 'orthodox' => 'Orthodox'];
$srcLabels = ['broker' => 'Combrok', 'auction' => 'Mombasa Auction'];
$datasets = [];
foreach ($teaLabels as $t => $tl) foreach ($srcLabels as $s => $sl) {
  $datasets["$t-$s"] = ['tea' => $tl, 'src' => $sl] + adm_dataset($dataDir . "$t-$s.json");
}

$currentYear = (int)date('Y');
$years = [$currentYear];
foreach ($datasets as $d) $years = array_merge($years, $d['years']);
$years = array_values(array_unique($years));
sort($years);

$weekly = wr_load();
$weeklyLast = $weekly ? end($weekly) : null;

/* What can be deleted: { "ctc-broker": {2025:[1,2,..]}, ..., "weekly": {2026:[44,45]} } */
$delIndex = [];
foreach ($datasets as $k => $d) $delIndex[$k] = (object)$d['byYear'];
$wk = [];
foreach ($weekly as $w) $wk[(int)$w['year']][] = (int)$w['sale'];
foreach ($wk as &$list) { $list = array_values(array_unique($list)); sort($list); }
unset($list);
krsort($wk);
$delIndex['weekly'] = (object)$wk;

/* Data tab: every row of every sale dataset, [year, sale, lotsOff, lotsSold, kgOff, kgSold, price] */
$tableData = [];
foreach ($datasets as $k => $d) $tableData[$k] = $d['table'];

$schedMeta = is_file($dataDir . 'auction-schedule-meta.json') ? (json_decode((string)@file_get_contents($dataDir . 'auction-schedule-meta.json'), true) ?: []) : [];
$schedLabel = (string)($schedMeta['label'] ?? '');

$tplDir = __DIR__ . '/../assets/templates/';
$saleTemplate   = is_file($tplDir . 'sale-data-template.xlsx') ? '/assets/templates/sale-data-template.xlsx' : '';
$weeklyTemplate = is_file($tplDir . 'weekly-report-template.xlsx') ? '/assets/templates/weekly-report-template.xlsx' : '';

$flashOk  = (string)($_GET['ok'] ?? '');
$flashErr = (string)($_GET['err'] ?? '');
$icon = static function (string $k, int $s = 20): string {
  $p = [
    'upload'   => '<path d="M12 16V4m0 0 4.5 4.5M12 4 7.5 8.5"/><path d="M4 16.5V19a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2.5"/>',
    'table'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/>',
    'report'   => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 17v-3M12 17v-6M15 17v-4"/>',
    'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    'trash'    => '<path d="M4 7h16M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2m3 0-.9 12.1A2 2 0 0 1 15.1 21H8.9a2 2 0 0 1-2-1.9L6 7M10 11v6M14 11v6"/>',
    'check'    => '<path d="M20 6 9 17l-5-5"/>',
    'alert'    => '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
    'ext'      => '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
    'dl'       => '<path d="M12 4v12m0 0 4.5-4.5M12 16l-4.5-4.5"/><path d="M4 18.5V19a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-.5"/>',
    'list'     => '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
    'out'      => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H3"/>',
  ][$k] ?? '';
  return '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
};
/* One drop zone, identical in every upload tab */
$drop = static function (string $name, string $accept, string $hint) use ($icon): string {
  return '<label class="adm-drop"><input type="file" name="' . $name . '" accept="' . $accept . '" required>'
    . '<span class="adm-drop__ico">' . $icon('upload', 24) . '</span>'
    . '<span class="adm-drop__txt"><strong>Choose file</strong> or drag it here<small>' . $hint . '</small></span>'
    . '<span class="adm-drop__file" aria-live="polite"></span></label>';
};
?>
<link rel="stylesheet" href="<?= $e($v('/assets/css/admin-dashboard.css')) ?>">

<div class="adm" id="adm">
  <div class="adm-wrap">

    <div class="adm-top">
      <a class="adm-btn adm-btn--ghost" href="<?= page_url('market-reports') ?>" target="_blank" rel="noopener"><?= $icon('ext', 18) ?><span>View Market Reports</span></a>
      <form method="post" action="/api/api_admin_logout.php">
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <button type="submit" class="adm-btn adm-btn--ghost"><?= $icon('out', 18) ?><span>Sign out</span></button>
      </form>
    </div>

    <?php if ($flashOk !== ''): ?>
      <div class="adm-flash adm-flash--ok" role="status"><?= $icon('check') ?><p><?= $e($flashOk) ?></p><button type="button" class="adm-flash__x" aria-label="Dismiss">×</button></div>
    <?php endif; ?>
    <?php if ($flashErr !== ''): ?>
      <div class="adm-flash adm-flash--err" role="alert"><?= $icon('alert') ?><p><?= $e($flashErr) ?></p><button type="button" class="adm-flash__x" aria-label="Dismiss">×</button></div>
    <?php endif; ?>

    <!-- What's live now -->
    <section class="adm-tiles" aria-label="What is live now">
      <?php foreach ($datasets as $d): $has = $d['rows'] > 0; ?>
        <article class="adm-tile<?= $has ? '' : ' is-empty' ?>">
          <p class="adm-tile__lbl"><span class="adm-dot"></span><?= $e($d['tea']) ?> · <?= $e($d['src']) ?></p>
          <p class="adm-tile__val"><?php if ($has): ?>Sale <?= sprintf('%02d', $d['latest']['sale']) ?> <small>/ <?= $d['latest']['year'] ?></small><?php else: ?>No data<?php endif; ?></p>
        </article>
      <?php endforeach; ?>
      <article class="adm-tile adm-tile--accent<?= $weeklyLast ? '' : ' is-empty' ?>">
        <p class="adm-tile__lbl"><span class="adm-dot"></span>Weekly report</p>
        <p class="adm-tile__val"><?php if ($weeklyLast): ?>Sale <?= sprintf('%02d', (int)$weeklyLast['sale']) ?> <small>/ <?= (int)$weeklyLast['year'] ?></small><?php else: ?>No data<?php endif; ?></p>
      </article>
      <article class="adm-tile<?= $schedLabel !== '' ? '' : ' is-empty' ?>">
        <p class="adm-tile__lbl"><span class="adm-dot"></span>Auction schedule</p>
        <p class="adm-tile__val adm-tile__val--sm"><?= $schedLabel !== '' ? $e($schedLabel) : 'No data' ?></p>
      </article>
    </section>

    <!-- Tabbed card -->
    <section class="adm-card">
      <nav class="adm-tabs" role="tablist" aria-label="Upload type">
        <button type="button" class="adm-tab is-on" role="tab" aria-selected="true" aria-controls="tab-sales" id="t-sales" data-tab="sales"><?= $icon('table', 18) ?><span>Sale data</span></button>
        <button type="button" class="adm-tab" role="tab" aria-selected="false" aria-controls="tab-weekly" id="t-weekly" data-tab="weekly"><?= $icon('report', 18) ?><span>Weekly report</span></button>
        <button type="button" class="adm-tab" role="tab" aria-selected="false" aria-controls="tab-schedule" id="t-schedule" data-tab="schedule"><?= $icon('calendar', 18) ?><span>Auction schedule</span></button>
        <button type="button" class="adm-tab" role="tab" aria-selected="false" aria-controls="tab-data" id="t-data" data-tab="data"><?= $icon('list', 18) ?><span>Data</span></button>
        <button type="button" class="adm-tab adm-tab--danger" role="tab" aria-selected="false" aria-controls="tab-danger" id="t-danger" data-tab="danger"><?= $icon('trash', 18) ?><span>Delete</span></button>
      </nav>

      <!-- Sale data -->
      <div class="adm-panel" role="tabpanel" id="tab-sales" aria-labelledby="t-sales">
        <form class="adm-form" method="post" action="/api/api_admin_upload_market_data.php" enctype="multipart/form-data" data-tab-form="sales">
          <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
          <div class="adm-opts">
            <fieldset class="adm-seg"><legend>Tea type</legend>
              <label><input type="radio" name="tea_type" value="ctc" checked><span>CTC</span></label>
              <label><input type="radio" name="tea_type" value="orthodox"><span>Orthodox</span></label>
            </fieldset>
            <fieldset class="adm-seg"><legend>Source</legend>
              <label><input type="radio" name="dataset" value="broker" checked><span>Combrok</span></label>
              <label><input type="radio" name="dataset" value="auction"><span>Mombasa Auction</span></label>
            </fieldset>
            <label class="adm-field"><span>Year</span>
              <select name="year_existing" id="adm-year">
                <?php foreach ($years as $y): ?><option value="<?= (int)$y ?>"<?= (int)$y === $currentYear ? ' selected' : '' ?>><?= (int)$y ?></option><?php endforeach; ?>
                <option value="__new__">Other year…</option>
              </select>
            </label>
            <label class="adm-field" id="adm-year-new" hidden><span>Which year?</span>
              <input type="number" name="year_new" min="2000" max="2100" placeholder="<?= $currentYear + 1 ?>">
            </label>
          </div>
          <?= $drop('datafile', '.xlsx', '.xlsx') ?>
          <div class="adm-actions">
            <?php if ($saleTemplate): ?><a class="adm-btn adm-btn--ghost" href="<?= $e($saleTemplate) ?>" download><?= $icon('dl', 18) ?><span>Download template</span></a><?php endif; ?>
            <button class="adm-btn adm-btn--primary" type="submit"><?= $icon('upload', 18) ?><span>Upload</span></button>
          </div>
        </form>
      </div>

      <!-- Weekly report -->
      <div class="adm-panel" role="tabpanel" id="tab-weekly" aria-labelledby="t-weekly" hidden>
        <form class="adm-form" method="post" action="/api/api_admin_upload_weekly_report.php" enctype="multipart/form-data" data-tab-form="weekly">
          <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
          <?= $drop('reportfile', '.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', '.xlsx') ?>
          <div class="adm-actions">
            <?php if ($weeklyTemplate): ?><a class="adm-btn adm-btn--ghost" href="<?= $e($weeklyTemplate) ?>" download><?= $icon('dl', 18) ?><span>Download template</span></a><?php endif; ?>
            <button class="adm-btn adm-btn--primary" type="submit"><?= $icon('upload', 18) ?><span>Upload</span></button>
          </div>
        </form>
      </div>

      <!-- Auction schedule -->
      <div class="adm-panel" role="tabpanel" id="tab-schedule" aria-labelledby="t-schedule" hidden>
        <form class="adm-form" method="post" action="/api/api_admin_upload_schedule.php" enctype="multipart/form-data" data-tab-form="schedule">
          <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
          <div class="adm-opts">
            <label class="adm-field adm-field--wide"><span>Period</span>
              <input type="text" name="label" placeholder="January 2027 to June 2027" required>
            </label>
          </div>
          <?= $drop('schedulefile', 'application/pdf', '.pdf') ?>
          <div class="adm-actions">
            <button class="adm-btn adm-btn--primary" type="submit"><?= $icon('upload', 18) ?><span>Upload</span></button>
          </div>
        </form>
      </div>

      <!-- Data -->
      <div class="adm-panel" role="tabpanel" id="tab-data" aria-labelledby="t-data" hidden>
        <div class="adm-opts" id="dt-controls">
          <fieldset class="adm-seg"><legend>Tea type</legend>
            <label><input type="radio" name="dt_tea" value="ctc" checked><span>CTC</span></label>
            <label><input type="radio" name="dt_tea" value="orthodox"><span>Orthodox</span></label>
          </fieldset>
          <fieldset class="adm-seg"><legend>Source</legend>
            <label><input type="radio" name="dt_src" value="broker" checked><span>Combrok</span></label>
            <label><input type="radio" name="dt_src" value="auction"><span>Mombasa Auction</span></label>
          </fieldset>
          <label class="adm-field"><span>Year</span><select id="dt-year"></select></label>
        </div>
        <div class="adm-tablewrap">
          <table class="adm-table">
            <thead><tr>
              <th>Sale</th><th class="num">Lots offered</th><th class="num">Lots sold</th>
              <th class="num">Kg offered</th><th class="num">Kg sold</th><th class="num">% sold (kg)</th><th class="num">Avg price<small>USD/kg</small></th>
            </tr></thead>
            <tbody id="dt-body"></tbody>
            <tfoot id="dt-foot"></tfoot>
          </table>
        </div>
        <p class="adm-empty" id="dt-empty" hidden>No data for this selection.</p>
        <p class="adm-legend" id="dt-legend" hidden><i></i>Check this row: sold above offered, no kilos, or under 60% sold.</p>
        <script type="application/json" id="dt-data"><?= json_encode($tableData, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
      </div>

      <!-- Delete -->
      <div class="adm-panel adm-panel--danger" role="tabpanel" id="tab-danger" aria-labelledby="t-danger" hidden>
        <form class="adm-form" method="post" action="/api/api_admin_delete_market_data.php" data-tab-form="danger" id="adm-delete">
          <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
          <div class="adm-opts">
            <fieldset class="adm-seg"><legend>Delete</legend>
              <label><input type="radio" name="what" value="sales" checked><span>Sale data</span></label>
              <label><input type="radio" name="what" value="weekly"><span>Weekly report</span></label>
            </fieldset>
          </div>
          <div class="adm-opts">
            <label class="adm-field" data-only="sales"><span>Tea type</span>
              <select name="tea_type" id="del-tea"><option value="ctc">CTC</option><option value="orthodox">Orthodox</option></select>
            </label>
            <label class="adm-field" data-only="sales"><span>Source</span>
              <select name="dataset" id="del-src"><option value="broker">Combrok</option><option value="auction">Mombasa Auction</option></select>
            </label>
            <label class="adm-field"><span>Year</span>
              <select name="year" id="del-year" required></select>
            </label>
            <label class="adm-field"><span>Sale</span>
              <select name="sale" id="del-sale" required></select>
            </label>
            <label class="adm-field"><span>Password</span>
              <input type="password" name="confirm_password" autocomplete="current-password" required>
            </label>
          </div>
          <p class="adm-empty" id="del-empty" hidden>Nothing on file to delete.</p>
          <div class="adm-actions">
            <button class="adm-btn adm-btn--danger" type="submit" id="del-go"><?= $icon('trash', 18) ?><span>Delete</span></button>
          </div>
        </form>
        <script type="application/json" id="del-index"><?= json_encode($delIndex, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
      </div>
    </section>

  </div>
</div>

<script>
(function () {
  var root = document.getElementById('adm');
  if (!root) return;
  var store = { get: function (k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } },
                set: function (k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} } };

  var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-tab]'));
  function show(name) {
    tabs.forEach(function (b) {
      var on = b.getAttribute('data-tab') === name;
      b.classList.toggle('is-on', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
      document.getElementById('tab-' + b.getAttribute('data-tab')).hidden = !on;
    });
  }
  tabs.forEach(function (b) { b.addEventListener('click', function () { show(b.getAttribute('data-tab')); store.set('adm-tab', b.getAttribute('data-tab')); }); });
  var last = store.get('adm-tab');
  if (last && last !== 'danger' && document.getElementById('tab-' + last)) show(last);

  Array.prototype.forEach.call(root.querySelectorAll('[data-tab-form]'), function (f) {
    f.addEventListener('submit', function (ev) {
      if (f.id === 'adm-delete' && !window.confirm(window.delSummary() + '\n\nThis cannot be undone. Continue?')) { ev.preventDefault(); return; }
      store.set('adm-tab', f.getAttribute('data-tab-form') === 'danger' ? 'sales' : f.getAttribute('data-tab-form'));
      var b = f.querySelector('button[type=submit]');
      if (b) { b.disabled = true; b.classList.add('is-busy'); var s = b.querySelector('span'); if (s) s.textContent = 'Working…'; }
    });
  });

  /* Delete: what → (tea, source) → year → sale, built from what is on file */
  var delIdx = {};
  try { delIdx = JSON.parse(document.getElementById('del-index').textContent); } catch (e) {}
  var dForm = document.getElementById('adm-delete'),
      dTea = document.getElementById('del-tea'), dSrc = document.getElementById('del-src'),
      dYear = document.getElementById('del-year'), dSale = document.getElementById('del-sale'),
      dEmpty = document.getElementById('del-empty'), dGo = document.getElementById('del-go');
  function dWhat() { var r = dForm.querySelector('input[name=what]:checked'); return r ? r.value : 'sales'; }
  function dKey() { return dWhat() === 'weekly' ? 'weekly' : dTea.value + '-' + dSrc.value; }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function opt(sel, v, t) { var o = document.createElement('option'); o.value = v; o.textContent = t; sel.appendChild(o); }
  function fillSales() {
    var list = ((delIdx[dKey()] || {})[dYear.value] || []).slice().reverse();
    dSale.innerHTML = '';
    if (dWhat() === 'sales' && list.length) opt(dSale, 'all', 'All sales (' + list.length + ')');
    list.forEach(function (n) { opt(dSale, n, 'Sale ' + pad(n)); });
  }
  function fillYears() {
    var w = dWhat(), years = Object.keys(delIdx[dKey()] || {}).sort().reverse();
    Array.prototype.forEach.call(dForm.querySelectorAll('[data-only=sales]'), function (el) { el.hidden = w !== 'sales'; });
    dYear.innerHTML = '';
    years.forEach(function (y) { opt(dYear, y, y); });
    dEmpty.hidden = years.length > 0; dGo.disabled = years.length === 0;
    dYear.disabled = dSale.disabled = years.length === 0;
    fillSales();
  }
  window.delSummary = function () {
    var s = dSale.value, y = dYear.value;
    if (dWhat() === 'weekly') return 'Delete the weekly report for sale ' + pad(+s) + '/' + y + '?';
    var label = dTea.options[dTea.selectedIndex].text + ' · ' + dSrc.options[dSrc.selectedIndex].text;
    return s === 'all' ? 'Delete ALL ' + label + ' sales for ' + y + '?' : 'Delete ' + label + ' sale ' + pad(+s) + '/' + y + '?';
  };
  if (dForm) {
    Array.prototype.forEach.call(dForm.querySelectorAll('input[name=what]'), function (r) { r.addEventListener('change', fillYears); });
    dTea.addEventListener('change', fillYears); dSrc.addEventListener('change', fillYears);
    dYear.addEventListener('change', fillSales);
    fillYears();
  }

  /* Data tab: sale-by-sale table */
  var dt = {};
  try { dt = JSON.parse(document.getElementById('dt-data').textContent); } catch (e) {}
  var dtYear = document.getElementById('dt-year'), dtBody = document.getElementById('dt-body'), dtFoot = document.getElementById('dt-foot'),
      dtEmpty = document.getElementById('dt-empty'), dtLegend = document.getElementById('dt-legend'), dtCtl = document.getElementById('dt-controls');
  var n0 = function (v) { return Math.round(v).toLocaleString('en-US'); };
  function dtKey() { return dtCtl.querySelector('[name=dt_tea]:checked').value + '-' + dtCtl.querySelector('[name=dt_src]:checked').value; }
  function dtRows() { return dt[dtKey()] || []; }
  function dtYears() {
    var keep = dtYear.value, ys = [];
    dtRows().forEach(function (r) { if (ys.indexOf(r[0]) < 0) ys.push(r[0]); });
    ys.sort(function (a, b) { return b - a; });
    dtYear.innerHTML = ys.map(function (y) { return '<option' + (String(y) === keep ? ' selected' : '') + '>' + y + '</option>'; }).join('');
    dtYear.disabled = !ys.length;
    dtRender();
  }
  function pct(s, o) { return o > 0 ? s / o * 100 : 0; }
  function dtRender() {
    var y = +dtYear.value, rows = dtRows().filter(function (r) { return r[0] === y; }).sort(function (a, b) { return a[1] - b[1]; });
    var flagged = 0, t = [0, 0, 0, 0, 0];
    dtBody.innerHTML = rows.map(function (r) {
      var p = pct(r[5], r[4]), bad = r[5] > r[4] || r[3] > r[2] || r[4] === 0 || r[5] === 0 || p < 60;
      if (bad) flagged++;
      t[0] += r[2]; t[1] += r[3]; t[2] += r[4]; t[3] += r[5]; t[4] += r[6] * r[5];
      return '<tr' + (bad ? ' class="is-flag"' : '') + '><td>Sale ' + pad(r[1]) + '</td><td class="num">' + n0(r[2]) + '</td><td class="num">' + n0(r[3]) +
        '</td><td class="num">' + n0(r[4]) + '</td><td class="num">' + n0(r[5]) + '</td><td class="num">' + p.toFixed(1) + '%</td><td class="num">' + r[6].toFixed(2) + '</td></tr>';
    }).join('');
    dtFoot.innerHTML = rows.length ? '<tr><td>Total · ' + rows.length + ' sales</td><td class="num">' + n0(t[0]) + '</td><td class="num">' + n0(t[1]) + '</td><td class="num">' + n0(t[2]) +
      '</td><td class="num">' + n0(t[3]) + '</td><td class="num">' + pct(t[3], t[2]).toFixed(1) + '%</td><td class="num">' + (t[3] ? (t[4] / t[3]).toFixed(2) : '') + '</td></tr>' : '';
    dtEmpty.hidden = rows.length > 0; dtLegend.hidden = flagged === 0;
  }
  if (dtCtl) {
    Array.prototype.forEach.call(dtCtl.querySelectorAll('input'), function (i) { i.addEventListener('change', dtYears); });
    dtYear.addEventListener('change', dtRender);
    dtYears();
  }

  var y = document.getElementById('adm-year'), yn = document.getElementById('adm-year-new');
  if (y && yn) y.addEventListener('change', function () { yn.hidden = y.value !== '__new__'; if (!yn.hidden) yn.querySelector('input').focus(); });

  Array.prototype.forEach.call(root.querySelectorAll('.adm-drop'), function (z) {
    var input = z.querySelector('input[type=file]'), out = z.querySelector('.adm-drop__file');
    function upd() {
      var f = input.files && input.files[0];
      z.classList.toggle('has-file', !!f);
      out.textContent = f ? f.name + ' · ' + (f.size > 1048576 ? (f.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB') : '';
    }
    input.addEventListener('change', upd);
    ['dragenter', 'dragover'].forEach(function (t) { z.addEventListener(t, function () { z.classList.add('is-drag'); }); });
    ['dragleave', 'drop'].forEach(function (t) { z.addEventListener(t, function () { z.classList.remove('is-drag'); setTimeout(upd, 0); }); });
  });

  Array.prototype.forEach.call(root.querySelectorAll('.adm-flash__x'), function (x) { x.addEventListener('click', function () { x.parentNode.remove(); }); });
})();
</script>
