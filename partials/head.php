<!-- partials/head.php -->
<?php
// Use your helpers if they exist (from set_meta), otherwise fall back nicely.
$title = function_exists('meta_title') ? meta_title() : (APP_NAME ?? 'Combrok Limited');
$desc  = function_exists('meta_desc')  ? meta_desc()  : 'Transparent auctions, sampling, and market intelligence.';
$img   = function_exists('meta_image') ? meta_image() : (defined('APP_URL') ? APP_URL.'/assets/img/og-share.jpg' : '/assets/img/og-share.jpg');
$url   = function_exists('meta_url')   ? meta_url()   : (defined('APP_URL') ? APP_URL : '/');
$noindex = !empty($GLOBALS['_PAGE_META']['noindex']);
// Preview/staging copies (APP_ENV other than "production") are never indexed,
// so a preview link can't compete with the live site in search results.
if (defined('APP_ENV') && APP_ENV !== 'production') $noindex = true;
?>
<!doctype html>
<html lang="en-GB" class="no-js">
<head>
  <meta charset="utf-8">
  <script>(function(d){d.className=d.className.replace("no-js","js");setTimeout(function(){if(!/theme-ready/.test(d.className))d.className+=" reveal-all";},2500);})(document.documentElement);</script>
  <meta
    name="viewport"
    content="width=device-width, initial-scale=1, viewport-fit=cover"
  >
  <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
  <meta name="description" content="<?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="robots" content="<?= $noindex ? 'noindex,nofollow' : 'index,follow' ?>">
  <meta name="author" content="<?= htmlspecialchars(APP_NAME ?? 'Combrok Limited', ENT_QUOTES, 'UTF-8') ?>">

  <!-- Canonical -->
  <link rel="canonical" href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>">

  <!-- Open Graph -->
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="<?= htmlspecialchars(APP_NAME ?? 'Combrok Limited', ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:locale" content="en_GB">
  <meta property="og:title" content="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:description" content="<?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:image" content="<?= htmlspecialchars($img, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:image:secure_url" content="<?= htmlspecialchars($img, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:image:type" content="image/jpeg">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="<?= htmlspecialchars((APP_NAME ?? 'Combrok Limited').': Tea Broker, Auctions & Market Intelligence', ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:url" content="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>">

  <!-- Twitter Cards -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="twitter:description" content="<?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="twitter:image" content="<?= htmlspecialchars($img, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="twitter:image:alt" content="<?= htmlspecialchars((APP_NAME ?? 'Combrok Limited').': Tea Broker, Auctions & Market Intelligence', ENT_QUOTES, 'UTF-8') ?>">

  <!-- Theme color (matches mini ribbon / footer) -->
  <meta name="theme-color" content="#061b29">
  <meta name="color-scheme" content="light">

  <!-- Favicons -->
  <link rel="icon" href="/favicon.ico?v=2" sizes="any">
  <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png?v=2">

  <?php
    // Structured data (JSON-LD), built as a PHP array and json_encode()d so
    // values are always correctly escaped. Organization + WebSite help
    // Google show a knowledge panel (logo, contacts, social profiles).
    $siteUrl = defined('APP_URL') ? APP_URL : '';
    $sameAs  = array_values(array_filter(array_map(
      fn($k) => envv($k, ''),
      ['SOCIAL_LINKEDIN', 'SOCIAL_X', 'SOCIAL_FACEBOOK', 'SOCIAL_INSTAGRAM']
    ), fn($u) => is_string($u) && preg_match('#^https://#', $u)));
    $contacts = [[
      '@type' => 'ContactPoint', 'contactType' => 'sales',
      'email' => defined('NOTIFY_TEA_EMAIL') ? NOTIFY_TEA_EMAIL : '',
      'telephone' => '+254-710-513-324', 'areaServed' => ['KE','UG','RW','BI','TZ','MG','MZ','MW','CD','ET'],
      'availableLanguage' => ['en'],
    ]];
    if (defined('NOTIFY_SALES_EMAIL') && NOTIFY_SALES_EMAIL && NOTIFY_SALES_EMAIL !== (defined('NOTIFY_TEA_EMAIL') ? NOTIFY_TEA_EMAIL : '')) {
      $contacts[] = ['@type' => 'ContactPoint', 'contactType' => 'private sales', 'email' => NOTIFY_SALES_EMAIL, 'telephone' => '+254-741-399-995'];
    }
    if (defined('NOTIFY_GENERAL_EMAIL') && NOTIFY_GENERAL_EMAIL) {
      $contacts[] = ['@type' => 'ContactPoint', 'contactType' => 'customer service', 'email' => NOTIFY_GENERAL_EMAIL, 'areaServed' => 'KE'];
    }
    $org = [
      '@type' => 'Organization',
      '@id' => $siteUrl . '/#organization',
      'name' => APP_NAME ?? 'Combrok Limited',
      'url' => $siteUrl . '/',
      'logo' => $siteUrl . '/assets/img/logo.png',
      'image' => $siteUrl . '/assets/img/og-share.jpg',
      'foundingDate' => '1978',
      'description' => 'Independent tea broker representing producers at the Mombasa Tea Auction, offering sampling, valuation, auction representation and market intelligence.',
      'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Mombasa', 'addressCountry' => 'KE'],
      'telephone' => '+254-710-513-324',
      'contactPoint' => $contacts,
      'award' => 'Best Broker (Highest Priced) 2024',
    ];
    if ($sameAs) $org['sameAs'] = $sameAs;
    $ld = ['@context' => 'https://schema.org', '@graph' => [
      $org,
      ['@type' => 'WebSite', '@id' => $siteUrl . '/#website', 'url' => $siteUrl . '/', 'name' => APP_NAME ?? 'Combrok Limited',
       'publisher' => ['@id' => $siteUrl . '/#organization'], 'inLanguage' => 'en-GB'],
    ]];
  ?>
  <script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>

  <?php
    // Breadcrumb rich-result eligibility (Google shows "combrok.co.ke > Services"
    // instead of a raw URL in results). Home gets no breadcrumb — it IS the root.
    $breadcrumbSlug = $GLOBALS['_PAGE_META']['slug'] ?? '/';
  ?>
  <?php if ($breadcrumbSlug !== '/' && !$noindex): ?>
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    "itemListElement": [
      {
        "@type": "ListItem",
        "position": 1,
        "name": "Home",
        "item": "<?= htmlspecialchars(defined('APP_URL') ? APP_URL : '/', ENT_QUOTES, 'UTF-8') ?>"
      },
      {
        "@type": "ListItem",
        "position": 2,
        "name": "<?= htmlspecialchars(trim(strtok($title, '|')), ENT_QUOTES, 'UTF-8') ?>",
        "item": "<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>"
      }
    ]
  }
  </script>
  <?php endif; ?>

  <!-- Self-hosted fonts + frameworks (no third-party CDN on the critical
       path: faster first paint, no visitor data sent to Google/jsDelivr,
       and a tighter Content-Security-Policy). Versions live in
       assets/vendor/; cache-busting comes from asset_url() (file mtime). -->
  <link rel="preload" href="/assets/vendor/inter/inter-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" as="image" href="/assets/img/logo.png">
  <link rel="stylesheet" href="<?= asset_url('/assets/vendor/inter/inter.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('/assets/vendor/bootstrap/bootstrap.min.css') ?>">
  <link rel="preload" href="/assets/vendor/jakarta/plus-jakarta-sans-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= asset_url('/assets/vendor/jakarta/jakarta.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('/assets/css/style.css') ?>">
  <?php
    // Page-specific stylesheet, loaded here in <head> (not mid-page) so the
    // glass theme below can layer on top of it without a flash of old styles.
    $pageCss = [
      'services' => 'services', 'products' => 'products', 'market-reports' => 'market-reports',
      'events' => 'events', 'enquiry' => 'contact-enquiry', 'request' => 'contact-enquiry',
      'private-sale' => 'private-sale', 'admin-login' => 'admin', 'admin-upload' => 'admin',
    ][$GLOBALS['CURRENT_PAGE'] ?? 'home'] ?? null;
    if ($pageCss):
  ?>
  <link rel="stylesheet" href="<?= asset_url('/assets/css/' . $pageCss . '.css') ?>">
  <?php endif; ?>
  <!-- Glass theme (2026 redesign) — always last so it wins. -->
  <link rel="stylesheet" href="<?= asset_url('/assets/css/theme.css') ?>">

  <script src="<?= asset_url('/assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>" defer></script>
  <script src="<?= asset_url('/assets/js/main.js') ?>" defer></script>
  <script src="<?= asset_url('/assets/js/theme.js') ?>" defer></script>
</head>
<body class="page-<?= htmlspecialchars($GLOBALS['CURRENT_PAGE'] ?? 'home', ENT_QUOTES, 'UTF-8') ?>">
<a class="skip-link" href="#main">Skip to content</a>