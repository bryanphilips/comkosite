<?php
// index.php

// Error display is configured in config.php from APP_DEBUG.

require __DIR__.'/config.php';
require __DIR__.'/lib/helpers.php';

/**
 * Work out which page was requested. Production Nginx (and .htaccess /
 * router.php) rewrite "/services" to "?p=services". Servers that don't
 * rewrite — plain `php -S`, MAMP/XAMPP without mod_rewrite — just hand
 * every unknown path to index.php, so $_GET['p'] is missing and every
 * page used to render as the home page. Fall back to the URL path itself.
 */
$page = $_GET['p'] ?? null;
if ($page === null) {
  $path = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
  $path = preg_replace('#^index\.php/?#', '', $path);
  $page = ($path === '') ? 'home' : $path;
}
$page = strtolower((string)$page);
$GLOBALS['CURRENT_PAGE'] = $page;

/**
 * Retired pages: content moved elsewhere. A real 301 (not a meta-refresh)
 * so search engines consolidate ranking signal onto the new URL instead of
 * indexing a thin "this page has moved" stub. Must run before any output
 * (head.php) is sent, since header() can't fire after that.
 */
$retiredRedirects = [
  'about'          => '/',
  'auctions'       => '/?p=market-reports',
  'sustainability' => '/?p=services',
];
if (isset($retiredRedirects[$page])) {
  header('Location: '.$retiredRedirects[$page], true, 301);
  exit;
}

/**
 * Only allow these pages
 * - Removed: contact, enquiry (old)
 * - Kept: enquiry (now points to pages/contact_enquiry.php)
 */
$allowed = [
  'home','services',
  'products','market-reports','events',
  'enquiry','request','private-sale',
  'admin-login','admin-upload',
];

/**
 * Unknown ?p= value: serve the home page but tell crawlers/browsers this
 * specific URL is not a real page (avoids a "soft 404" — a 200 response
 * for a URL that isn't actually a valid page, which search engines flag
 * as a quality signal issue).
 */
$is404 = false;
if (!in_array($page, $allowed, true)) {
  http_response_code(404);
  $page = 'home';
  $is404 = true;
}
$GLOBALS['CURRENT_PAGE'] = $page;

/**
 * Guard admin-only pages BEFORE any HTML is emitted, so a redirect via
 * header() is still possible (head.php below already prints the doctype).
 */
if ($page === 'admin-upload') {
  require_admin();
}

/**
 * SEO/meta map
 * - Removed: contact
 * - enquiry now represents the combined Contact + Enquiry page
 */
$metaMap = [
  'home'           => ['Independent Tea Brokers in Mombasa | '.APP_NAME, 'Combrok Limited is an independent tea broker at the Mombasa Tea Auction since 1978, offering sampling, valuation, auction representation and market intelligence.', APP_URL.'/assets/img/og-share.jpg','/'],
  'services'       => ['Tea Broking Services | '.APP_NAME, 'End-to-end tea broking: pre-sale sampling and grading, auction representation, market intelligence, post-sale settlement and advisory for producers and buyers.', APP_URL.'/assets/img/og-share.jpg','/services'],
  'products'       => ['Tea Varieties & Grade Glossary | '.APP_NAME, 'CTC black, Orthodox, green and speciality teas brokered by Combrok, with a full CTC and Orthodox grade glossary: BP1, PF1, PD, Dust, OP, FBOP and more.', APP_URL.'/assets/img/og-share.jpg','/products'],
  'market-reports' => ['Mombasa Tea Auction Market Reports | '.APP_NAME, 'Weekly Mombasa tea auction data: quantities offered vs sold, absorption and average USD/kg prices for CTC and Orthodox, by sale and by year.', APP_URL.'/assets/img/og-share.jpg','/market-reports'],
  'events'         => ['Tea Trade Events & Auction Calendar | '.APP_NAME, 'Upcoming tea auctions, EATTA forums and industry sessions, with dates, locations and calendar downloads.', APP_URL.'/assets/img/og-share.jpg','/events'],

  // Combined contact + enquiry page
  'enquiry'        => ['Contact & Enquiries | '.APP_NAME, 'Contact Combrok Limited in Mombasa: send an enquiry to our tea desk or request historical prices, weekly catalogues and curated market data.', APP_URL.'/assets/img/og-share.jpg','/enquiry'],

  'private-sale'   => ['Private Tea Sales | '.APP_NAME, 'Buy or sell tea outside the auction: submit a private-sale request for specific garden marks and grades, or offer your lots to Combrok\'s buyer network.', APP_URL.'/assets/img/og-share.jpg','/private-sale'],
  'request'        => ['Request Market Data | '.APP_NAME, 'Request historical tea auction prices, weekly catalogues or curated market datasets from Combrok Limited\'s market intelligence team.', APP_URL.'/assets/img/og-share.jpg','/request'],

  // Admin (kept out of search results)
  'admin-login'    => ['Admin Sign In | '.APP_NAME, 'Restricted staff portal; authorised personnel only.', APP_URL.'/assets/img/og-share-admin.jpg','/admin-login', true],
  'admin-upload'   => ['Data Upload | '.APP_NAME, 'Restricted access.', APP_URL.'/assets/img/og-share.jpg','/admin-upload', true],
];

/**
 * Fallback meta (prevents undefined array offset if a metaMap key is missing)
 */
$defaultMeta = ['Home | '.APP_NAME, 'Tea brokerage services, auctions and market intelligence.', APP_URL.'/assets/img/og-share.jpg','/'];

$meta = $metaMap[$page] ?? $defaultMeta;

[$t, $d, $img, $slug, $noidx] = array_pad($meta, 5, false);
set_meta($t, $d, $img, $slug, (bool)$noidx || $is404);

/**
 * Canonicalize old-style "/?p=xxx" requests to the new clean URL
 * ("/xxx") that Nginx now rewrites internally. A 301 (not a meta-refresh)
 * so any ranking signal Google already assigned the ?p= URL (it was the
 * only form that worked before the Nginx rewrite went in) consolidates
 * onto the clean URL instead of splitting across two indexed copies.
 *
 * IMPORTANT: must check $_SERVER['REQUEST_URI'] here, NOT
 * $_SERVER['QUERY_STRING'] / $_GET. Nginx's internal "rewrite ... last"
 * for clean URLs leaves REQUEST_URI untouched (still "/services") but
 * DOES rewrite QUERY_STRING to "p=services" — so checking QUERY_STRING
 * caused this to fire on every clean-URL request too, redirecting
 * /services -> /services forever (ERR_TOO_MANY_REDIRECTS). REQUEST_URI's
 * own query portion is the only thing that reliably reflects what the
 * visitor actually typed/clicked.
 */
$rawQuery = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY) ?? '';
if (
  ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
  && $rawQuery === 'p='.$page
) {
  header('Location: '.$slug, true, 301);
  exit;
}

$headFile   = __DIR__.'/partials/head.php';
$headerFile = __DIR__.'/partials/header.php';
$footerFile = __DIR__.'/partials/footer.php';

/**
 * Route: enquiry -> pages/contact_enquiry.php
 * All other pages -> pages/{page}.php
 */
$pageFile = ($page === 'enquiry')
  ? __DIR__."/pages/enquiry.php"
  : __DIR__."/pages/{$page}.php";

if (is_file($headFile))   include $headFile;
if (is_file($headerFile)) include $headerFile;

echo '<main id="main" tabindex="-1">';
// Prevent fatal if the page file is missing
if (is_file($pageFile)) {
  include $pageFile;
} else {
  http_response_code(404);
  include __DIR__."/pages/home.php";
}
echo '</main>';

if (is_file($footerFile)) include $footerFile;