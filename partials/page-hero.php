<?php
/**
 * partials/page-hero.php — shared header band for every inner page.
 * Usage:
 *   page_hero('Our Services', 'End-to-end tea broking…', 'What we do');
 * Defined once; pages call page_hero() instead of hand-rolling headers,
 * so all pages share one look (eyebrow, H1, lead, breadcrumb).
 */
if (!function_exists('page_hero')) {
  function page_hero(string $title, string $lead = '', string $eyebrow = '', string $image = 'plantation_landscape-2', bool $crumbs = false): void {
    $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $bg = '/assets/img/' . $image . '-1600.webp';
    if (!is_file(dirname(__DIR__) . $bg)) $bg = '/assets/img/' . $image . '.webp';
    ?>
    <section class="page-hero" style="--page-hero-img:url('<?= $e($bg) ?>')">
      <div class="wrap page-hero__inner">
        <?php if ($crumbs): ?>
        <nav class="page-hero__crumbs" aria-label="Breadcrumb">
          <a href="/">Home</a><span aria-hidden="true">/</span><span aria-current="page"><?= $e($title) ?></span>
        </nav>
        <?php endif; ?>
        <?php if ($eyebrow !== ''): ?><p class="page-hero__eyebrow"><?= $e($eyebrow) ?></p><?php endif; ?>
        <h1 class="page-hero__title"><?= $e($title) ?></h1>
        <?php if ($lead !== ''): ?><p class="page-hero__lead"><?= $e($lead) ?></p><?php endif; ?>
      </div>
    </section>
    <?php
  }
}
