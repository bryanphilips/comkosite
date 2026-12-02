<?php
/* pages/market-reports.php — Market Intelligence dashboard (2026 redesign).
 *
 * Data (all written by the admin Data Upload panel, read in the browser):
 *   assets/data/{ctc|orthodox}-{broker|auction}.json   sale-by-sale totals
 *   assets/data/sale-highlights.json                   weekly report: top prices,
 *                                                      grade averages by origin,
 *                                                      packages by grade, kilos YoY
 * Rendering lives in assets/js/market-reports.js (dependency-free SVG charts).
 * State (tea, source, year, range, metric) is kept in the URL so a view can be shared.
 */
require_once __DIR__ . '/../partials/page-hero.php';

$scheduleMetaPath = __DIR__ . '/../assets/data/auction-schedule-meta.json';
$scheduleMeta = is_file($scheduleMetaPath) ? (json_decode((string)@file_get_contents($scheduleMetaPath), true) ?: []) : [];
$scheduleFile = (string)($scheduleMeta['file'] ?? '');
$scheduleHref = ($scheduleFile !== '' && is_file(__DIR__ . '/../assets/data/' . $scheduleFile))
  ? '/assets/data/' . rawurlencode($scheduleFile)
  : '/assets/data/Auction%20Schedule%20-%20January%202026%20-%20June%202026.pdf';
$scheduleLabel = (string)($scheduleMeta['label'] ?? 'Auction');
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$ico = [
  'dl'   => '<path d="M12 4v11m0 0 4.5-4.5M12 15l-4.5-4.5"/><path d="M4 17.5V19a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1.5"/>',
  'send' => '<path d="M3 11.5 21 3.5l-7 18-2.5-7L3 11.5z"/><path d="M11.5 14.5 21 3.5"/>',
  'csv'  => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
  'link' => '<path d="M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1 1"/><path d="M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1-1"/>',
];
$svg = static fn(string $k, int $s = 18) => '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ico[$k] . '</svg>';
?>

<?php page_hero('Market Intelligence', '', 'Market reports', 'm20', false); ?>

<div class="mi" id="mi">

  <!-- Actions -->
  <div class="wrap mi-actions">
    <p class="mi-updated" id="mi-updated" aria-live="polite">Loading…</p>
    <div class="mi-actions__btns">
      <a class="gbtn gbtn--soft" href="<?= $e($scheduleHref) ?>" target="_blank" rel="noopener"><?= $svg('dl') ?><span><?= $e($scheduleLabel) ?> schedule</span></a>
      <a class="gbtn gbtn--soft" href="<?= page_url('enquiry') ?>"><?= $svg('send') ?><span>Request a report</span></a>
    </div>
  </div>

  <!-- Sticky control bar -->
  <div class="mi-bar-wrap">
    <div class="wrap">
      <form class="mi-bar glass" id="mi-controls" aria-label="Report filters">
        <div class="mi-seg" role="radiogroup" aria-label="Tea type">
          <label><input type="radio" name="tea" value="ctc" checked><span>CTC</span></label>
          <label><input type="radio" name="tea" value="orthodox"><span>Orthodox</span></label>
        </div>
        <div class="mi-seg" role="radiogroup" aria-label="Data source">
          <label><input type="radio" name="src" value="broker" checked><span>Combrok</span></label>
          <label><input type="radio" name="src" value="auction"><span>Mombasa Auction</span></label>
        </div>
        <label class="mi-field"><span>Year</span><select name="year" id="mi-year"></select></label>
        <div class="mi-range">
          <label class="mi-field"><span>From sale</span><select name="from" id="mi-from"></select></label>
          <label class="mi-field"><span>To sale</span><select name="to" id="mi-to"></select></label>
        </div>
        <div class="mi-bar__tools">
          <button type="button" class="mi-icon" id="mi-share" title="Copy a link to this view" aria-label="Copy a link to this view"><?= $svg('link') ?></button>
          <button type="button" class="mi-icon" id="mi-csv" title="Download this view as CSV" aria-label="Download this view as CSV"><?= $svg('csv') ?></button>
        </div>
      </form>
    </div>
  </div>

  <!-- Headline + KPIs -->
  <section class="wrap mi-section" aria-labelledby="mi-title">
    <header class="mi-head">
      <p class="eyebrow" id="mi-eyebrow">CTC · Combrok</p>
      <h2 class="mi-title" id="mi-title">Market overview</h2>
      <p class="mi-sub" id="mi-sub"></p>
    </header>
    <div class="mi-kpis" id="mi-kpis" aria-live="polite"></div>
    <div class="mi-empty glass" id="mi-empty" hidden></div>
  </section>

  <div id="mi-body">
    <!-- Main trend chart -->
    <section class="wrap mi-section">
      <article class="glass mi-card">
        <header class="mi-card__head">
          <div>
            <h3 id="mi-trend-title">Average price by sale</h3>
            <p class="mi-card__sub" id="mi-trend-sub">USD per kg</p>
          </div>
          <div class="mi-seg mi-seg--sm" role="radiogroup" aria-label="Metric">
            <label><input type="radio" name="metric" value="price" form="mi-controls" checked><span>Price</span></label>
            <label><input type="radio" name="metric" value="sold" form="mi-controls"><span>Volume</span></label>
            <label><input type="radio" name="metric" value="abs" form="mi-controls"><span>Absorption</span></label>
          </div>
        </header>
        <div class="mi-legend" id="mi-trend-legend"></div>
        <div class="mi-chart mi-chart--lg" id="mi-trend" role="img" aria-label="Trend chart"></div>
      </article>
    </section>

    <!-- Secondary charts -->
    <section class="wrap mi-section mi-grid3">
      <article class="glass mi-card mi-span2">
        <header class="mi-card__head"><div><h3>Offered vs sold</h3><p class="mi-card__sub" id="mi-bars-sub">Kilograms by sale</p></div></header>
        <div class="mi-legend">
          <span class="mi-key"><i style="--c:#c3d6e3"></i>Offered</span>
          <span class="mi-key"><i style="--c:#1f7fc2"></i>Sold</span>
        </div>
        <div class="mi-chart" id="mi-bars" role="img" aria-label="Offered versus sold by sale"></div>
      </article>
      <article class="glass mi-card">
        <header class="mi-card__head"><div><h3>Absorption</h3><p class="mi-card__sub" id="mi-gauge-sub">Selected range</p></div></header>
        <div class="mi-gauge" id="mi-gauge"></div>
      </article>
    </section>

    <section class="wrap mi-section mi-grid3">
      <article class="glass mi-card">
        <header class="mi-card__head"><div><h3>Standout sales</h3></div></header>
        <ul class="mi-standouts" id="mi-standouts"></ul>
      </article>
      <article class="glass mi-card mi-span2">
        <header class="mi-card__head"><div><h3 id="mi-yoy-title">Year on year</h3><p class="mi-card__sub" id="mi-yoy-sub">Same sales, previous year</p></div></header>
        <div class="mi-yoy" id="mi-yoy"></div>
      </article>
    </section>
  </div>

  <!-- Weekly market report -->
  <section class="wrap mi-section" id="mi-weekly" hidden>
    <header class="mi-head mi-head--row">
      <div>
        <p class="eyebrow">Weekly market report</p>
        <h2 class="mi-title" id="mi-weekly-title">Sale highlights</h2>
      </div>
      <label class="mi-field"><span>Report</span><select id="mi-weekly-sale"></select></label>
    </header>

    <div class="mi-grid3">
      <article class="glass mi-card">
        <header class="mi-card__head"><div><h3>Top prices by Garden Mark</h3><p class="mi-card__sub">USD per kg</p></div></header>
        <ol class="mi-podium" id="mi-top"></ol>
        <div class="mi-volume" id="mi-volume"></div>
      </article>
      <article class="glass mi-card mi-span2">
        <header class="mi-card__head"><div><h3>Average price by grade &amp; origin</h3><p class="mi-card__sub">USD per kg</p></div></header>
        <div class="mi-heat-wrap" id="mi-heat"></div>
      </article>
    </div>

    <article class="glass mi-card mi-mt">
      <header class="mi-card__head"><div><h3>Packages sold by grade</h3></div></header>
      <div class="mi-chart mi-chart--sm" id="mi-packages" role="img" aria-label="Packages sold by grade"></div>
    </article>
  </section>

  <!-- Data table -->
  <section class="wrap mi-section">
    <article class="glass mi-card">
      <header class="mi-card__head"><div><h3 id="mi-table-title">Combrok Auction Performance</h3><p class="mi-card__sub" id="mi-table-sub">Click a column heading to sort</p></div></header>
      <div class="mi-table-wrap">
        <table class="mi-table" id="mi-table">
          <thead><tr>
            <th scope="col"><button type="button" data-k="year">Year</button></th>
            <th scope="col"><button type="button" data-k="sale">Sale</button></th>
            <th scope="col" class="num"><button type="button" data-k="qtyOffered">Offered (kg)</button></th>
            <th scope="col" class="num"><button type="button" data-k="qtySold">Sold (kg)</button></th>
            <th scope="col" class="num"><button type="button" data-k="abs">Absorption</button></th>
            <th scope="col" class="num"><button type="button" data-k="price">Avg price (USD/kg)</button></th>
          </tr></thead>
          <tbody></tbody>
        </table>
      </div>
      <p class="mi-note">Reports analysed and prepared by Combrok Limited from Mombasa Tea Auction results.</p>
    </article>
  </section>

  <div class="mi-tip" id="mi-tip" hidden></div>
  <div class="mi-toast" id="mi-toast" role="status" aria-live="polite"></div>
</div>

<script defer src="<?= asset_url('/assets/js/market-reports.js') ?>"></script>
