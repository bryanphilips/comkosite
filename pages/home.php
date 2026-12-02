<?php
/* /pages/home.php — 2026 glass redesign.
 *
 * The hero card rotates through live market slides built by
 * market_snapshot() (lib/weekly_report.php) from the files the admin
 * Data Upload panel writes: Combrok's CTC/Orthodox sales, the whole
 * auction, and the weekly market report (top prices, grade averages,
 * volumes). A slide only appears when its data exists — nothing is
 * hard-coded, so the card updates itself with every upload.
 */
require_once __DIR__ . '/../lib/weekly_report.php';
$ms   = market_snapshot();
$snap = $ms['combrok'] ?? null;   // Combrok's latest CTC sale (also feeds the bento chart)

/** "$4.05" from US cents or dollars */
function home_usd(float $v, bool $cents = false): string { return '$' . number_format($cents ? $v / 100 : $v, 2); }

/** Tiny SVG sparkline (path + area) for the snapshot card. */
function home_sparkline(array $v, int $w = 260, int $h = 64): array {
  if (count($v) < 2) return ['', ''];
  $min = min($v); $max = max($v); $rng = ($max - $min) ?: 1;
  $pts = [];
  foreach ($v as $i => $y) {
    $pts[] = round($i * $w / (count($v) - 1), 1) . ',' . round($h - 6 - (($y - $min) / $rng) * ($h - 12), 1);
  }
  $line = 'M' . implode(' L', $pts);
  return [$line, $line . " L$w,$h L0,$h Z"];
}

$services = [
  ['Pre-Sale & Quality', 'Sampling, tasting, valuation and catalogue preparation, with every lot presented at its best.', 'svc-0', '<path d="M9 3h6M10 3v5l-5 9a2 2 0 0 0 1.8 3h10.4a2 2 0 0 0 1.8-3l-5-9V3"/><path d="M7.5 14h9"/>'],
  ['Market Access & Sales', 'Representation at the EATTA auction in Mombasa, plus spot sales and forward contracts.', 'svc-1', '<path d="M3 21h18"/><path d="M5 21V10l7-5 7 5v11"/><path d="M9 21v-6h6v6"/>'],
  ['Market Intelligence', 'Trend reporting, forecasts and buyer-fit analysis that turn data into decisions.', 'svc-2', '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/>'],
  ['Post-Sale & Follow-Up', 'Account sales, prompt remittance, claims handling and performance feedback.', 'svc-3', '<path d="M20 6 9 17l-5-5"/>'],
  ['Value-Added Consultancy', 'Audits, traceability, technical factory visits and training programmes.', 'svc-4', '<path d="M12 2 2 7l10 5 10-5-10-5z"/><path d="m2 17 10 5 10-5M2 12l10 5 10-5"/>'],
];
$countries = ['Kenya','Uganda','Rwanda','Burundi','Tanzania','Madagascar','Mozambique','Malawi','DR Congo','Ethiopia'];
?>

<!-- ================= HERO ================= -->
<section class="ghero" aria-labelledby="heroTitle">
  <div class="ghero__media" aria-hidden="true">
    <div id="heroCarousel" class="carousel slide carousel-fade" data-bs-ride="carousel" data-bs-interval="6000" data-bs-pause="false">
      <div class="carousel-inner">
        <div class="carousel-item active"><?php pictureTag('m20', '', '100vw', '', true); ?></div>
        <div class="carousel-item"><?php pictureTag('homepg1', '', '100vw'); ?></div>
        <div class="carousel-item"><?php pictureTag('homepg2', '', '100vw'); ?></div>
      </div>
    </div>
  </div>
  <div class="ghero__veil" aria-hidden="true"></div>
  <div class="ghero__orb ghero__orb--a" aria-hidden="true"></div>
  <div class="ghero__orb ghero__orb--b" aria-hidden="true"></div>

  <div class="wrap ghero__grid">
    <div class="ghero__copy" data-reveal>
      <p class="chip chip--glass"><span class="chip__dot"></span>Mombasa Tea Auction · Since 1978</p>
      <h1 id="heroTitle" class="ghero__title">Combrok Tea Brokers, <span class="text-shine">trusted across East&nbsp;Africa.</span></h1>
      <p class="ghero__lead">Sampling, valuation, auction representation and market intelligence, connecting producers in ten countries with buyers around the world.</p>
      <div class="ghero__ctas">
        <a class="gbtn gbtn--primary gbtn--lg" href="<?= page_url('services') ?>">Explore our services
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
        <a class="gbtn gbtn--glass gbtn--lg" href="<?= page_url('market-reports') ?>">Latest market report</a>
      </div>
      <ul class="ghero__trust" aria-label="Highlights">
        <li><strong>50+</strong> years of brokerage</li>
        <li><strong>60M+</strong> kg handled a year</li>
        <li><strong>2024</strong> Best Broker award</li>
      </ul>
    </div>

    <!-- 3D glass card stack -->
    <div class="ghero__stage" data-tilt data-tilt-max="9" aria-label="Latest auction snapshot">
      <?php
        $slides = [];
        $bar = function (array $rows) {
          $max = max(array_column($rows, 'usd')) ?: 1;
          $h = '<ul class="gbars">';
          foreach ($rows as $r) {
            $h .= '<li><span class="gbars__k">' . htmlspecialchars($r['grade']) . '</span><span class="gbars__track"><span class="gbars__fill" style="--w:' . round($r['usd'] / $max * 100) . '%"></span></span><span class="gbars__v">$' . number_format($r['usd'], 2) . '</span></li>';
          }
          return $h . '</ul>';
        };
      ?>
      <article class="gcard gcard--hero depth-2" data-rotator data-interval="6500" aria-roledescription="carousel" aria-label="Live market snapshot">
        <div class="gslides">

          <?php if ($snap): [$spLine, $spArea] = home_sparkline($snap['series']); $slides[] = 'Combrok CTC'; ?>
          <section class="gslide is-active" aria-roledescription="slide">
            <header class="gcard__head">
              <span class="chip chip--live"><span class="chip__dot"></span>Combrok · latest CTC sale</span>
              <span class="gcard__muted">Sale <?= $snap['sale'] ?> · <?= $snap['year'] ?></span>
            </header>
            <div class="gcard__price">
              <span class="gcard__big"><?= home_usd($snap['price']) ?></span><span class="gcard__unit">/kg avg</span>
              <?php if ($snap['delta'] !== null): $up = $snap['delta'] >= 0; ?>
                <span class="delta <?= $up ? 'delta--up' : 'delta--down' ?>"><?= $up ? '▲' : '▼' ?> <?= number_format(abs($snap['delta']), 2) ?></span>
              <?php endif; ?>
            </div>
            <svg class="spark" viewBox="0 0 260 64" preserveAspectRatio="none" aria-hidden="true">
              <defs><linearGradient id="spg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#c8ecff" stop-opacity=".55"/><stop offset="1" stop-color="#c8ecff" stop-opacity="0"/></linearGradient></defs>
              <path d="<?= $spArea ?>" fill="url(#spg)"/><path d="<?= $spLine ?>" fill="none" stroke="#e6f7ff" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"/>
            </svg>
            <dl class="gcard__stats">
              <div><dt>Sold</dt><dd><?= number_format($snap['sold'] / 1e6, 2) ?>M kg</dd></div>
              <?php if ($snap['abs'] !== null): ?><div><dt>Absorption</dt><dd><?= $snap['abs'] ?>%</dd></div><?php endif; ?>
              <?php if ($snap['lots']): ?><div><dt>Lots sold</dt><dd><?= number_format($snap['lots']) ?></dd></div><?php endif; ?>
            </dl>
          </section>
          <?php endif; ?>

          <?php if (!empty($ms['vs_auction'])): $v = $ms['vs_auction']; $diff = round($v['combrok'] - $v['auction'], 2); $slides[] = 'Combrok vs auction'; ?>
          <section class="gslide" aria-roledescription="slide">
            <header class="gcard__head">
              <span class="chip chip--glass-sm">Combrok vs Mombasa Auction</span>
              <span class="gcard__muted">CTC · Sale <?= $v['sale'] ?> · <?= $v['year'] ?></span>
            </header>
            <div class="gvs">
              <div class="gvs__col"><span class="gvs__lbl">Combrok avg</span><span class="gcard__big"><?= home_usd($v['combrok']) ?></span></div>
              <div class="gvs__col"><span class="gvs__lbl">Auction avg</span><span class="gcard__big gcard__big--soft"><?= home_usd($v['auction']) ?></span></div>
            </div>
            <?php $mx = max($v['combrok'], $v['auction']) ?: 1; ?>
            <div class="gvsbar"><span style="--w:<?= round($v['combrok'] / $mx * 100) ?>%"></span></div>
            <div class="gvsbar gvsbar--soft"><span style="--w:<?= round($v['auction'] / $mx * 100) ?>%"></span></div>
            <p class="gslide__note"><?= $diff >= 0 ? 'Combrok sold <strong>' . home_usd($diff) . '/kg above</strong>' : 'Combrok sold <strong>' . home_usd(abs($diff)) . '/kg below</strong>' ?> the auction average this sale.</p>
          </section>
          <?php endif; ?>

          <?php if (!empty($ms['week_top'])): $t = $ms['week_top']; $slides[] = 'Top price this sale'; ?>
          <section class="gslide" aria-roledescription="slide">
            <header class="gcard__head">
              <span class="chip chip--gold">★ Top price this sale</span>
              <span class="gcard__muted">CTC · Sale <?= $t['sale'] ?> · <?= $t['year'] ?></span>
            </header>
            <div class="gcard__price">
              <span class="gcard__big"><?= home_usd($t['best']['price_usc'], true) ?></span><span class="gcard__unit">/kg</span>
            </div>
            <p class="gtop"><strong><?= htmlspecialchars($t['best']['mark']) ?></strong> <span class="gtag"><?= htmlspecialchars($t['best']['grade']) ?></span> <span class="gcard__muted"><?= htmlspecialchars($t['best']['country']) ?></span></p>
            <?php if ($t['others']): ?>
            <ul class="glist">
              <?php foreach ($t['others'] as $o): ?>
                <li><span><?= htmlspecialchars($o['mark']) ?> <span class="gtag"><?= htmlspecialchars($o['grade']) ?></span></span><span class="gcard__muted"><?= htmlspecialchars($o['country']) ?></span><strong><?= home_usd($o['price_usc'], true) ?></strong></li>
              <?php endforeach; ?>
            </ul>
            <?php endif; ?>
          </section>
          <?php endif; ?>

          <?php if (!empty($ms['year_top'])): $t = $ms['year_top']; $slides[] = 'Top price this year'; ?>
          <section class="gslide" aria-roledescription="slide">
            <header class="gcard__head">
              <span class="chip chip--gold">🏆 Highest price of <?= $t['year'] ?></span>
              <span class="gcard__muted">Sale <?= $t['best']['sale'] ?></span>
            </header>
            <div class="gcard__price">
              <span class="gcard__big"><?= home_usd($t['best']['price_usc'], true) ?></span><span class="gcard__unit">/kg</span>
            </div>
            <p class="gtop"><strong><?= htmlspecialchars($t['best']['mark']) ?></strong> <span class="gtag"><?= htmlspecialchars($t['best']['grade']) ?></span> <span class="gcard__muted"><?= htmlspecialchars($t['best']['country']) ?></span></p>
            <p class="gslide__note">Best single price across <?= $t['reports'] ?> weekly market report<?= $t['reports'] === 1 ? '' : 's' ?> published this year.</p>
          </section>
          <?php endif; ?>

          <?php if (!empty($ms['main_grades'])): $g = $ms['main_grades']; $slides[] = 'Main grades'; ?>
          <section class="gslide" aria-roledescription="slide">
            <header class="gcard__head">
              <span class="chip chip--glass-sm">Main grades · Kenya avg</span>
              <span class="gcard__muted">Sale <?= $g['sale'] ?> · <?= $g['year'] ?></span>
            </header>
            <div class="gcard__price"><span class="gcard__big"><?= home_usd($g['avg']) ?></span><span class="gcard__unit">/kg across main grades</span></div>
            <?= $bar($g['grades']) ?>
          </section>
          <?php endif; ?>

          <?php if (!empty($ms['secondary_grades'])): $g = $ms['secondary_grades']; $slides[] = 'Secondary grades'; ?>
          <section class="gslide" aria-roledescription="slide">
            <header class="gcard__head">
              <span class="chip chip--glass-sm">Secondary grades · Kenya avg</span>
              <span class="gcard__muted">Sale <?= $g['sale'] ?> · <?= $g['year'] ?></span>
            </header>
            <div class="gcard__price"><span class="gcard__big"><?= home_usd($g['avg']) ?></span><span class="gcard__unit">/kg across secondary grades</span></div>
            <?= $bar($g['grades']) ?>
          </section>
          <?php endif; ?>

          <?php if (!empty($ms['orthodox'])): $o = $ms['orthodox']; [$oL, $oA] = home_sparkline($o['series']); $slides[] = 'Orthodox'; ?>
          <section class="gslide" aria-roledescription="slide">
            <header class="gcard__head">
              <span class="chip chip--leaf">Orthodox · Combrok</span>
              <span class="gcard__muted">Sale <?= $o['sale'] ?> · <?= $o['year'] ?></span>
            </header>
            <div class="gcard__price"><span class="gcard__big"><?= home_usd($o['price']) ?></span><span class="gcard__unit">/kg avg</span></div>
            <svg class="spark" viewBox="0 0 260 64" preserveAspectRatio="none" aria-hidden="true"><path d="<?= $oA ?>" fill="rgba(200,236,160,.25)"/><path d="<?= $oL ?>" fill="none" stroke="#d6f5b8" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"/></svg>
            <dl class="gcard__stats"><div><dt>Sold</dt><dd><?= number_format($o['sold']) ?> kg</dd></div></dl>
          </section>
          <?php endif; ?>

          <?php if (!empty($ms['volume'])): $v = $ms['volume']; $slides[] = 'Volume'; $chg = $v['last_year'] ? round(($v['kilos'] - $v['last_year']) / $v['last_year'] * 100, 1) : null; ?>
          <section class="gslide" aria-roledescription="slide">
            <header class="gcard__head">
              <span class="chip chip--glass-sm">Auction volume sold</span>
              <span class="gcard__muted">CTC · Sale <?= $v['sale'] ?> · <?= $v['year'] ?></span>
            </header>
            <div class="gcard__price">
              <span class="gcard__big"><?= number_format($v['kilos'] / 1e6, 2) ?>M</span><span class="gcard__unit">kg sold</span>
              <?php if ($chg !== null): ?><span class="delta <?= $chg >= 0 ? 'delta--up' : 'delta--down' ?>"><?= $chg >= 0 ? '▲' : '▼' ?> <?= abs($chg) ?>%</span><?php endif; ?>
            </div>
            <?php if ($v['last_year']): $mx = max($v['kilos'], $v['last_year']) ?: 1; ?>
              <ul class="gbars gbars--wide">
                <li><span class="gbars__k"><?= $v['year'] ?></span><span class="gbars__track"><span class="gbars__fill" style="--w:<?= round($v['kilos'] / $mx * 100) ?>%"></span></span><span class="gbars__v"><?= number_format($v['kilos'] / 1e6, 2) ?>M</span></li>
                <li><span class="gbars__k"><?= $v['year'] - 1 ?></span><span class="gbars__track"><span class="gbars__fill gbars__fill--soft" style="--w:<?= round($v['last_year'] / $mx * 100) ?>%"></span></span><span class="gbars__v"><?= number_format($v['last_year'] / 1e6, 2) ?>M</span></li>
              </ul>
              <p class="gslide__note">Kilos sold at Sale <?= $v['sale'] ?> compared with the same sale a year earlier.</p>
            <?php endif; ?>
          </section>
          <?php endif; ?>

        </div>

        <?php if (count($slides) > 1): ?>
        <nav class="gdots" aria-label="Choose snapshot">
          <?php foreach ($slides as $i => $lbl): ?>
            <button type="button" class="gdots__b<?= $i === 0 ? ' is-active' : '' ?>" aria-label="<?= htmlspecialchars($lbl) ?>"><span></span></button>
          <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <!-- Ribbon (the old blue strip under the nav) now lives in the card -->
        <div class="gticker" aria-live="off">
          <span class="gticker__msg is-active">Empowering tea producers &amp; buyers.</span>
          <span class="gticker__msg">Trusted auction representation, sampling &amp; market intelligence.</span>
          <span class="gticker__msg">Delivering excellence through integrity and innovation.</span>
          <span class="gticker__msg">🏆 Winner: Best broker (highest priced) 2024.</span>
        </div>

        <a class="gcard__link" href="<?= page_url('market-reports') ?>">Full market report →</a>
      </article>

      <div class="gfloat gfloat--award depth-3">
        <span class="gfloat__icon" aria-hidden="true">🏆</span>
        <span><strong>Best Broker</strong><small>Highest priced · 2024</small></span>
      </div>
      <div class="gfloat gfloat--years depth-4">
        <strong>1978</strong><small>Pioneer broker at the Mombasa auction</small>
      </div>
      <div class="gfloat gfloat--leaf depth-1" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>
      </div>
    </div>
  </div>

  <a class="ghero__scroll" href="#numbers" aria-label="Scroll to content"><span></span></a>
</section>

<!-- ================= NUMBERS ================= -->
<section class="gsection gsection--tight" id="numbers">
  <div class="wrap">
    <div class="gstats" data-reveal>
      <?php foreach ([['50', '+', 'Years of brokerage'], ['70', '+', 'Garden marks'], ['25', 'K+', 'Lots per year'], ['60', 'M+', 'Kilos per year'], ['75', '+', 'Active buyers'], ['300', 'K+', 'Farmers impacted']] as [$n, $suf, $lbl]): ?>
        <div class="gstat glass" data-tilt data-tilt-max="6">
          <span class="gstat__num"><span data-count="<?= $n ?>"><?= $n ?></span><?= $suf ?></span>
          <span class="gstat__lbl"><?= $lbl ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ================= ABOUT ================= -->
<section class="gsection">
  <div class="wrap gsplit">
    <div class="gstack" data-tilt data-tilt-max="7" data-reveal>
      <div class="gstack__img gstack__img--back depth-1"><?php pictureTag('plantation-4', 'Tea fields on a Kenyan estate'); ?></div>
      <div class="gstack__img gstack__img--front depth-3"><?php pictureTag('plantation_landscape-2', 'Tea estate landscape'); ?></div>
      <div class="gfloat gstack__badge depth-4"><strong>3rd</strong><small>registered tea broker in Africa</small></div>
    </div>

    <div class="gsplit__text" data-reveal>
      <p class="eyebrow">About Combrok</p>
      <h2 class="gtitle">A heritage of integrity at the heart of the tea trade.</h2>
      <p>COMBROK Limited has been broking tea since 1978. As one of the pioneering brokers at the Mombasa Tea Auction and the third registered tea broker in Africa, we have continuously evolved with the industry while holding to the highest standards of integrity, reliability and service.</p>
      <p>We represent a diverse portfolio of producers and connect them to an extensive network of local and international buyers, handling over <strong>60 million kilograms</strong> of tea a year with market intelligence, technical expertise and enduring partnerships.</p>
      <ul class="chips" aria-label="Countries we serve">
        <?php foreach ($countries as $c): ?><li class="chip chip--soft"><?= $c ?></li><?php endforeach; ?>
      </ul>
      <blockquote class="gquote glass">
        <strong>Customer focus.</strong> Listen deeply, act decisively, and earn trust through every interaction.
      </blockquote>
    </div>
  </div>
</section>

<!-- ================= SERVICES BENTO ================= -->
<section class="gsection gsection--alt">
  <div class="wrap">
    <div class="ghead" data-reveal>
      <p class="eyebrow">What we do</p>
      <h2 class="gtitle">End-to-end broking, from sample room to settlement.</h2>
    </div>
    <div class="bento">
      <?php foreach ($services as $i => [$t, $d, $anchor, $ico]): ?>
        <a class="bento__tile glass <?= $i === 0 ? 'bento__tile--wide' : '' ?><?= $i === 2 ? ' bento__tile--tall' : '' ?>" href="<?= page_url('services') ?>#<?= $anchor ?>" data-tilt data-tilt-max="8" data-reveal>
          <span class="bento__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $ico ?></svg></span>
          <h3><?= $t ?></h3>
          <p><?= $d ?></p>
          <?php if ($i === 2 && !empty($snap['series'])): [$bl, $ba] = home_sparkline($snap['series'], 300, 120); ?>
            <svg class="bento__chart" viewBox="0 0 300 120" preserveAspectRatio="none" aria-hidden="true">
              <defs><linearGradient id="bcg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#218ccf" stop-opacity=".35"/><stop offset="1" stop-color="#218ccf" stop-opacity="0"/></linearGradient></defs>
              <path d="<?= $ba ?>" fill="url(#bcg)"/><path d="<?= $bl ?>" fill="none" stroke="#0f6da9" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span class="bento__caption">CTC average price, last <?= count($snap['series']) ?> sales</span>
          <?php endif; ?>
          <span class="bento__more">Learn more →</span>
        </a>
      <?php endforeach; ?>
      <a class="bento__tile bento__tile--cta" href="<?= page_url('products') ?>" data-tilt data-tilt-max="8" data-reveal>
        <h3>CTC, Orthodox, green &amp; speciality teas</h3>
        <p>Browse the varieties we broker and our full grade glossary.</p>
        <span class="bento__more">View tea varieties →</span>
      </a>
    </div>
  </div>
</section>

<!-- ================= PURPOSE ================= -->
<section class="gsection">
  <div class="wrap">
    <div class="ghead" data-reveal>
      <p class="eyebrow">Our purpose</p>
      <h2 class="gtitle">What guides every lot we sell.</h2>
    </div>
    <div class="gcards3">
      <article class="glass gpurpose" data-tilt data-tilt-max="6" data-reveal>
        <h3>Vision</h3>
        <p>To be the most reliable and trusted tea broking firm in Africa, recognised globally for our adaptability, excellence, and commitment to advancing the tea trade.</p>
      </article>
      <article class="glass gpurpose" data-tilt data-tilt-max="6" data-reveal>
        <h3>Mission</h3>
        <p>To deliver trusted and innovative tea broking services by connecting tea trade stakeholders through integrity, quality, and clarity; promoting sustainable value, reliable market intelligence, and long-term partnerships across global tea markets.</p>
      </article>
      <article class="glass gpurpose" data-tilt data-tilt-max="6" data-reveal>
        <h3>Our values</h3>
        <ul class="chips">
          <?php foreach (['Integrity','Reliability','Adaptability','Sustainability','Collaboration'] as $v): ?><li class="chip chip--soft"><?= $v ?></li><?php endforeach; ?>
        </ul>
        <p class="gpurpose__pledge"><strong>Our pledge:</strong> to support sustainable practices across the tea value chain through responsible stewardship and transparent, long-term partnerships.</p>
      </article>
    </div>
  </div>
</section>

<!-- ================= AWARD ================= -->
<section class="gsection gsection--dark">
  <div class="wrap gaward">
    <div class="gaward__media" data-award-card data-tilt data-tilt-max="10" data-reveal>
      <div class="gaward__img"><?php pictureTag('best_broker_2024', 'Best Priced Broker 2024 award trophy'); ?></div>
      <button type="button" class="award-zoom-btn" aria-label="Enlarge award image"></button>
    </div>
    <div class="gaward__text" data-reveal>
      <p class="eyebrow eyebrow--light">Industry recognition</p>
      <h2 class="gtitle gtitle--light">Best Priced Broker, 2024.</h2>
      <p>Recognised for consistently fair and transparent pricing outcomes, the result of disciplined valuation, deep buyer relationships and a relentless focus on our producers' returns.</p>
      <a class="gbtn gbtn--glass" href="<?= page_url('market-reports') ?>">See the numbers</a>
    </div>
  </div>
</section>

<!-- ================= AUCTION PROCESS ================= -->
<section class="gsection">
  <div class="wrap">
    <div class="ghead ghead--center" data-reveal>
      <p class="eyebrow">The auction process</p>
      <h2 class="gtitle">Transparent from sample reception to final sale.</h2>
    </div>
    <ol class="gsteps">
      <?php foreach ([['Cataloguing', 'Lots are documented (origin, grade, weight and packaging) into the official catalogue.'], ['Sampling', 'Representative samples are drawn and distributed to buyers on time.'], ['Tasting & valuation', 'Our panel evaluates leaf and liquor and sets values against live market signals.'], ['Auction & settlement', 'We sell at the Mombasa auction and remit proceeds promptly.']] as $i => [$t, $d]): ?>
        <li class="gstep glass" data-tilt data-tilt-max="6" data-reveal>
          <span class="gstep__n"><?= sprintf('%02d', $i + 1) ?></span>
          <h3><?= $t ?></h3>
          <p><?= $d ?></p>
        </li>
      <?php endforeach; ?>
    </ol>
    <div class="text-center mt-4" data-reveal>
      <a class="gbtn gbtn--primary" href="<?= page_url('market-reports') ?>">View the auction schedule</a>
    </div>
  </div>
</section>

<!-- ================= CTA ================= -->
<section class="gsection gsection--tight">
  <div class="wrap">
    <div class="gcta" data-reveal>
      <div>
        <h2>Need historical prices or weekly catalogues?</h2>
        <p>Request curated, reliable data for your reporting and decision-making, or talk to our desk about a private sale.</p>
      </div>
      <div class="gcta__btns">
        <a class="gbtn gbtn--primary gbtn--lg" href="<?= page_url('request') ?>">Request data</a>
        <a class="gbtn gbtn--glass gbtn--lg" href="<?= page_url('private-sale') ?>">Private sale</a>
      </div>
    </div>
  </div>
</section>

<script defer src="<?= asset_url('/assets/js/home.js') ?>"></script>
