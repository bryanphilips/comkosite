<?php
/* partials/header.php — floating glass navigation (2026 redesign).
   Desktop: a frosted pill that floats over the page. Mobile: the same
   links in a Bootstrap offcanvas drawer (#mainNav, used by main.js). */
$current = $GLOBALS['CURRENT_PAGE'] ?? 'home';

$tabs = [
  'home'           => 'Home',
  'services'       => 'Services',
  'products'       => 'Products',
  'market-reports' => 'Market Reports',
  'events'         => 'Events',
  'enquiry'        => 'Contact',
];
?>
<header class="gnav" id="siteNav">
  <div class="gnav__bar">

    <a class="gnav__brand" href="<?= page_url('home') ?>" aria-label="Combrok Limited home">
      <span class="gnav__logo"><img src="/assets/img/logo.png" alt="" width="40" height="40"></span>
      <span class="gnav__name">Combrok<small>Tea Brokers · Since 1978</small></span>
    </a>

    <nav class="gnav__links" aria-label="Main">
      <?php foreach ($tabs as $slug => $label): $on = $current === $slug; ?>
        <a class="gnav__link<?= $on ? ' is-active' : '' ?>" href="<?= page_url($slug) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= $label ?></a>
      <?php endforeach; ?>
    </nav>

    <a class="gbtn gbtn--primary gnav__cta<?= $current === 'private-sale' ? ' is-active' : '' ?>" href="<?= page_url('private-sale') ?>">
      Private Sale
      <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
    </a>

    <button class="gnav__toggle" type="button" data-bs-toggle="offcanvas" data-bs-target="#mainNav" aria-controls="mainNav" aria-label="Open menu">
      <span></span><span></span><span></span>
    </button>
  </div>
</header>

<!-- Mobile drawer -->
<div class="offcanvas offcanvas-end gdrawer" tabindex="-1" id="mainNav" aria-labelledby="mainNavLabel">
  <div class="offcanvas-header">
    <span class="gdrawer__title" id="mainNavLabel">Menu</span>
    <button type="button" class="btn-close btn-close-white shadow-none" data-bs-dismiss="offcanvas" aria-label="Close"></button>
  </div>
  <div class="offcanvas-body">
    <nav class="gdrawer__links" aria-label="Mobile">
      <?php foreach ($tabs as $slug => $label): $on = $current === $slug; ?>
        <a class="nav-link<?= $on ? ' is-active' : '' ?>" href="<?= page_url($slug) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= $label ?></a>
      <?php endforeach; ?>
    </nav>
    <a class="btn gbtn gbtn--primary w-100 mt-4" href="<?= page_url('private-sale') ?>">Private Sale</a>
    <p class="gdrawer__foot">Mombasa Tea Auction · Since 1978</p>
  </div>
</div>
