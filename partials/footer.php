<?php
/* partials/footer.php — site footer (brand, navigation, contact, hours).
   Icons are inline SVG (the Bootstrap Icons webfont was ~215 KB for four glyphs). */
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$teaEmail     = defined('NOTIFY_TEA_EMAIL') ? NOTIFY_TEA_EMAIL : '';
$salesEmail   = defined('NOTIFY_SALES_EMAIL') ? NOTIFY_SALES_EMAIL : '';
$generalEmail = defined('NOTIFY_GENERAL_EMAIL') ? NOTIFY_GENERAL_EMAIL : '';
$emails = array_values(array_unique(array_filter([$teaEmail, $generalEmail, $salesEmail])));
$ico = [
  'mail'  => '<path d="M4 6h16v12H4z"/><path d="m4 7 8 6 8-6"/>',
  'phone' => '<path d="M6.6 3.5 9 3l1.6 4-2 1.3a11 11 0 0 0 5.1 5.1L15 11.4l4 1.6-.5 2.4A2 2 0 0 1 16.6 17 13.6 13.6 0 0 1 4 4.4a2 2 0 0 1 2.6-.9z"/>',
  'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
  'pin'   => '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
];
$icon = static fn(string $k): string => '<svg class="sf-ico" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ico[$k] . '</svg>';
?>
<footer class="site-footer">
  <div class="wrap">
    <div class="sf-grid">

      <div class="sf-brand">
        <a href="<?= page_url('home') ?>" class="sf-logo" aria-label="<?= $e(APP_NAME) ?> home">
          <img src="/assets/img/logo.png" alt="" width="64" height="64" loading="lazy" decoding="async">
          <span><?= $e(APP_NAME) ?></span>
        </a>
        <p>Independent tea brokers at the Mombasa Tea Auction since 1978, connecting producers and buyers across East Africa with integrity and market insight.</p>
        <p class="sf-award">Best Broker (Highest Priced) 2024</p>
      </div>

      <nav class="sf-col" aria-label="Footer">
        <h2 class="sf-head">Explore</h2>
        <ul>
          <li><a href="<?= page_url('services') ?>">Services</a></li>
          <li><a href="<?= page_url('products') ?>">Tea varieties</a></li>
          <li><a href="<?= page_url('market-reports') ?>">Market reports</a></li>
          <li><a href="<?= page_url('events') ?>">Events</a></li>
          <li><a href="<?= page_url('private-sale') ?>">Private sale</a></li>
          <li><a href="<?= page_url('enquiry') ?>">Contact &amp; enquiries</a></li>
        </ul>
      </nav>

      <div class="sf-col">
        <h2 class="sf-head">Contact</h2>
        <ul class="sf-contact">
          <?php foreach ($emails as $em): ?>
            <li><?= $icon('mail') ?><a href="mailto:<?= $e($em) ?>"><?= $e($em) ?></a></li>
          <?php endforeach; ?>
          <li><?= $icon('phone') ?><span><a href="tel:+254710513324">+254 710 513 324</a><br><a href="tel:+254741399995">+254 741 399 995</a></span></li>
          <li><?= $icon('pin') ?><span>Mombasa, Kenya</span></li>
          <li><?= $icon('clock') ?><span>Mon–Fri, 9:00–17:00 EAT</span></li>
        </ul>
      </div>

    </div>

    <div class="sf-bottom">
      <p>© <?= date('Y') ?> <?= $e(APP_NAME) ?>. All rights reserved.</p>
      <a href="<?= page_url('enquiry') ?>">Get in touch →</a>
    </div>
  </div>
</footer>

</body>
</html>
