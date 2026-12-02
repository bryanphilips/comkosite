# SEO Implementation Playbook

A reusable checklist and code reference for taking a website from "just deployed" to "properly crawlable and indexable." Based on the SEO work done for combrok.co.ke — a PHP site with query-string routing (`?p=page`), Nginx + PHP-FPM, no framework. Adapt the code snippets to whatever stack the next site runs, but the *order of operations* and the reasoning behind each step carries over directly.

## 0. Audit first, build second

Before writing any code, check what's already live:

- Does `site:yourdomain.com` in Google return any pages? (Confirms whether the site is indexed at all.)
- Does every internal link actually resolve to a working page, or do some 404 / silently redirect to the homepage?
- Do canonical tags, Open Graph tags, and the sitemap all agree on the *same* URL for each page? (This was the single biggest bug found on Combrok — canonical tags claimed clean URLs like `/services` that didn't actually exist on the server yet, so Google would have indexed a URL that just showed the homepage.)
- Is there a redirect loop, duplicate-content path (www vs non-www), or broken asset anywhere? Check the web server's error log, not just the browser.

Fix structural/correctness bugs before adding new SEO features — a broken canonical or a redirect loop actively hurts indexing more than any missing meta tag.

## 1. Clean URL structure

Query-string URLs (`/?p=services`) work but are considered lower-quality by convention and look worse in search results than `/services`. If the site already has a working ?param= router, add clean URLs as a thin layer on top rather than rewriting the whole routing system.

**Nginx rewrite** (maps clean path to the existing query-string route internally — browser URL bar still shows the clean path):

```nginx
location / {
    rewrite ^/([a-z0-9-]+)/?$ /index.php?p=$1 last;
    try_files $uri $uri/ /index.php?$query_string;
    autoindex off;
}
```

This only matches single-segment, lowercase-alphanumeric-and-hyphen paths, so real static assets (`robots.txt`, `/assets/css/style.css`) never collide with it — they contain dots or extra slashes and fall through to `try_files` untouched.

**Canonicalize old-style URLs with a real 301**, not a meta-refresh, so any ranking signal already assigned to the old URL consolidates onto the new one instead of splitting across two indexed copies:

```php
// Only fires for a genuine "?p=xxx" request — NOT for a clean-URL request
// that Nginx internally rewrote. Nginx's internal rewrite changes $uri but
// NOT $_SERVER['REQUEST_URI'], so check the query portion of REQUEST_URI,
// never $_SERVER['QUERY_STRING'] directly (that DOES get mutated by the
// rewrite and will cause an infinite redirect loop if you check it instead).
$rawQuery = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY) ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $rawQuery === 'p='.$page) {
    header('Location: '.APP_URL.$cleanSlug, true, 301);
    exit;
}
```

**Update every internal link** (nav, footer, buttons, CTAs) to point at the new clean URLs instead of the old query-string form. Centralize this in one helper function so it can't drift out of sync with the router's own slug list:

```php
function page_url(string $page): string {
    return $page === 'home' ? '/' : '/'.$page;
}
```

Then use `<?= page_url('services') ?>` everywhere instead of hand-writing `/?p=services`.

**Watch for this exact bug**: if you check `$_SERVER['QUERY_STRING']` (rather than parsing `REQUEST_URI`) to decide whether to fire the canonicalizing redirect, you'll get an infinite redirect loop — Nginx's internal rewrite mutates `QUERY_STRING` even for clean-URL requests, so the redirect fires on every request, including ones that already landed on the clean URL.

## 2. Duplicate content: www vs non-www

Decide on one canonical host (usually the bare domain) and redirect the other, on *both* HTTP and HTTPS:

```nginx
# HTTP -> HTTPS, also collapses www -> bare domain
server {
    listen 80;
    server_name yourdomain.com www.yourdomain.com;
    return 301 https://yourdomain.com$request_uri;
}

# www HTTPS -> bare domain HTTPS (easy to forget this one — HTTP redirect
# alone doesn't cover it, since a visitor can go straight to https://www...)
server {
    listen 443 ssl;
    server_name www.yourdomain.com;
    ssl_certificate     /path/to/fullchain.pem;
    ssl_certificate_key /path/to/privkey.pem;
    return 301 https://yourdomain.com$request_uri;
}

server {
    listen 443 ssl;
    server_name yourdomain.com;
    # ... real site config
}
```

Without the second block, `rel=canonical` tags alone are doing the work of telling search engines which host is authoritative — a real redirect is faster and more reliable than relying on canonical tags to be respected.

## 3. Per-page meta tags

Every page needs a unique title, description, canonical URL, and robots directive — never reuse the same generic tags site-wide. Build this from a small helper/router-level map so it's maintained in one place:

```php
$metaMap = [
  'services' => ['Services | Company Name', 'One-line description of this page.', $ogImageUrl, '/services'],
  // ...
];
[$title, $desc, $image, $slug, $noindex] = $metaMap[$page] ?? $default;
```

Then render in `<head>`:

```html
<title><?= htmlspecialchars($title) ?></title>
<meta name="description" content="<?= htmlspecialchars($desc) ?>">
<meta name="robots" content="<?= $noindex ? 'noindex,nofollow' : 'index,follow' ?>">
<link rel="canonical" href="<?= htmlspecialchars($canonicalUrl) ?>">
```

Mark internal/admin/staff-only pages `noindex,nofollow` explicitly and add them to `robots.txt` — don't rely on obscurity.

## 4. Open Graph + Twitter Cards

Needed for link previews on social/messaging apps — not a ranking factor directly, but affects click-through when links are shared:

```html
<meta property="og:type" content="website">
<meta property="og:site_name" content="Company Name">
<meta property="og:title" content="...">
<meta property="og:description" content="...">
<meta property="og:image" content="https://yourdomain.com/assets/img/og-share.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:url" content="...">

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="...">
<meta name="twitter:description" content="...">
<meta name="twitter:image" content="...">
```

Use a single 1200×630 share image as a fallback (`og-share.jpg`) referenced by every page unless a page has something more specific.

## 5. Structured data (JSON-LD)

**Organization schema** — helps search engines show a knowledge-panel-style entity (logo, contact info) instead of a plain blue link. Put this once, site-wide, in `<head>`:

```html
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "Organization",
  "name": "Company Name",
  "url": "https://yourdomain.com",
  "logo": "https://yourdomain.com/assets/img/logo.png",
  "description": "One or two sentence description.",
  "address": { "@type": "PostalAddress", "addressLocality": "City", "addressCountry": "XX" },
  "contactPoint": [{
    "@type": "ContactPoint",
    "contactType": "customer service",
    "email": "info@yourdomain.com",
    "telephone": "+xxx-xxx-xxx-xxx",
    "areaServed": "XX"
  }]
}
</script>
```

**BreadcrumbList schema** — makes Google show `yourdomain.com > Services` in results instead of a raw URL. Add per-page (skip on the homepage, since it IS the root):

```html
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "BreadcrumbList",
  "itemListElement": [
    { "@type": "ListItem", "position": 1, "name": "Home", "item": "https://yourdomain.com" },
    { "@type": "ListItem", "position": 2, "name": "Services", "item": "https://yourdomain.com/services" }
  ]
}
</script>
```

Validate any structured data with Google's Rich Results Test before shipping.

## 6. XML sitemap + robots.txt

`sitemap.xml` at the domain root, listing every real, indexable, clean URL — not the old query-string form:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>https://yourdomain.com/</loc>
    <lastmod>2026-01-01</lastmod>
    <changefreq>weekly</changefreq>
    <priority>1.0</priority>
  </url>
  <!-- one <url> block per page -->
</urlset>
```

`robots.txt` at the domain root — allow everything by default, explicitly disallow admin/internal paths (both old and new URL forms if you're mid-migration), and point at the sitemap:

```
User-agent: *
Allow: /
Disallow: /admin-login
Disallow: /admin-upload
Sitemap: https://yourdomain.com/sitemap.xml
```

## 7. Image handling

- Every `<img>` needs a real, descriptive `alt` attribute — not filler text, actually describe what's in the image.
- Add `loading="lazy"` on images below the fold.
- Serve modern formats (WebP/AVIF) with a JPEG/PNG fallback via `<picture>` where practical — cheap page-speed win, and page speed is a ranking factor.
- Reuse one small helper function for this across the codebase instead of hand-writing `<img>` tags everywhere, so lazy-loading and alt text can't be forgotten on a new page.

## 8. Google Search Console setup (the part that actually gets you indexed)

Building the on-page SEO gets a site *ready* to be indexed — it doesn't make Google index it. That requires actively telling Google the site exists:

1. **Verify domain ownership** — search.google.com/search-console → Add Property → Domain → add the given `google-site-verification=...` value as a DNS **TXT** record (host `@`) with whoever manages the domain's DNS → click Verify. DNS propagation is usually fast (minutes) but can take longer.
2. **Submit the sitemap** — Sitemaps (left sidebar) → enter `sitemap.xml` → Submit.
3. **Request indexing on key pages** — URL Inspection (left sidebar or the search bar at top) → paste each full page URL → Request Indexing. This puts the URL in a priority crawl queue instead of waiting for organic discovery, which can otherwise take weeks. There's a daily quota per property (roughly 10-12 requests/day), so spread out a large page count across a few days.
4. Repeat the same flow in **Bing Webmaster Tools** — feeds Bing/Yahoo and some AI answer engines, and the setup is nearly identical.
5. Confirm indexing progress with `site:yourdomain.com` in a regular Google search, or the Pages report in Search Console (Indexing → Pages).

Newly-launched or newly-migrated sites will often show 0 indexed pages and "AI answers" tools may describe the site as broken/inactive purely because they have no crawled data yet — that's expected, not a sign of a real problem, as long as `site:` searches confirm the sitemap submitted cleanly and pages are queued.

## Common pitfalls hit during this work (worth checking for on any site)

- **Canonical tag pointing at a URL that doesn't actually resolve to that page's content.** Always verify the canonical URL loads the *same* content, not a 404 or the homepage.
- **Redirect loop from checking the wrong server variable.** If you add a canonicalizing redirect on top of an internal URL rewrite, know exactly which request variables the rewrite does and doesn't mutate before writing the redirect condition.
- **www/non-www served as two separate 200 OK pages** with no redirect between them — duplicate content Google has to guess about.
- **Internal links still pointing at the old URL scheme** after adding clean URLs — every internal link is itself a small ranking/crawl signal; keep them consistent with what the canonical tags claim.
- **No cache-busting on JS/CSS files.** If a script fixes a bug but the `<script src="...">` tag has no `?v=` query string, browsers can keep serving the stale cached copy indefinitely after deploy. Bump the version string on every meaningful change.

---

# Security Hardening Playbook

Companion checklist covering the security work done during the same engagement. Same idea — audit first, fix real findings, don't add security theater.

## 1. Production configuration hygiene

- **Debug mode off in production.** `APP_DEBUG=true` (or framework equivalent) left on in production leaks stack traces, file paths, and sometimes credentials to anyone who triggers an error. Check this first — it's the single most common "we forgot to flip this back" mistake.
- **`.env` (or equivalent secrets file) never deployed by the normal deploy process.** Exclude it explicitly from whatever sync/deploy tool is used (`rsync --exclude='.env'`, `.gitignore`, etc.) so redeploying the app never overwrites production secrets with local/placeholder ones, and local secrets never accidentally ship. This means every `.env` change has to be applied manually on the server — an extra step, but the safer failure mode.
- **Error logs, not error pages, in production.** Errors should be logged server-side (`error_log`, application logs) and shown to the *user* as a generic message — never raw exception output.

## 2. Transport security (HTTPS enforcement + headers)

If the server is Nginx (not Apache), **`.htaccess` is completely inert** — it's an Apache-only mechanism. Don't assume `.htaccess` rules are doing anything; check what the actual web server is before relying on them. The real equivalent lives in the Nginx server block:

```nginx
# Force HTTPS
server {
    listen 80;
    server_name yourdomain.com www.yourdomain.com;
    return 301 https://yourdomain.com$request_uri;
}

server {
    listen 443 ssl;
    server_name yourdomain.com;
    ssl_certificate     /etc/letsencrypt/live/yourdomain.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/yourdomain.com/privkey.pem;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # Never serve dotfiles (.env, .git, .htaccess, etc.)
    location ~ /\.(?!well-known) { deny all; }

    # Don't expose project metadata over HTTP
    location ~* /(composer\.(json|lock)|package\.json|\.cpanel\.yml)$ { deny all; }
}
```

Verify with `curl -I https://yourdomain.com` that the headers actually come back — don't just trust the config, check the live response.

**Certbot gotcha on shared/multi-site boxes**: certbot's `--nginx` flag can attach a new certificate to the *wrong* server block if there are multiple `server_name` directives across different config files on the same server. Safer pattern: run `certbot certonly --nginx` (obtains/renews cert files only, doesn't touch any Nginx config), then manually reference the cert paths in your own self-contained server block. Always run `nginx -t` before reloading, and diff any changes to a shared config file before applying.

## 3. Authentication & session security

- Passwords hashed with `password_hash()` / bcrypt (or your framework's equivalent) — never store or log plaintext passwords, and never have an AI assistant or any tooling retain a plaintext password after a hash is generated (a bcrypt hash is one-way; if the plaintext is lost, generate a new one rather than trying to recover it).
- CSRF tokens on every state-changing form, verified with a constant-time comparison (`hash_equals()`), not `==` or `===` on the raw strings.
- Session hardening: `session_regenerate_id(true)` on login (prevents session fixation), `HttpOnly` and `Secure` cookie flags, `session.use_strict_mode`.
- Rate-limit/throttle sensitive endpoints (login, form submissions) — a simple session-based or file-based timestamp check (e.g. "don't allow another submission within 60 seconds") stops basic abuse without needing infrastructure.
- A honeypot field (hidden input that real users never fill, bots often do) is a cheap first line of defense on public forms, layered underneath reCAPTCHA rather than instead of it.

## 4. reCAPTCHA — check the version matches the widget

Google's reCAPTCHA v2 ("I'm not a robot" checkbox) and v3 (invisible, score-based) are **not interchangeable** — a v3 site key will not work with `<div class="g-recaptcha" data-sitekey="...">` markup (that's v2-only markup), and will fail with confusing "invalid domain" or silent failures. Confirm which widget the actual form markup uses before generating keys, and register the exact domain(s) (including `www` if used) under that key in the reCAPTCHA admin console.

## 5. Outbound email (SMTP) — auth failures often aren't about the password

If SMTP authentication fails with a generic "Could not authenticate" error, that single message can mean several different things, and the fix differs for each:

- Wrong password — the obvious case.
- **Provider blocks basic/legacy authentication by default** (Microsoft 365 does this tenant-wide on newer tenants via "Security Defaults" or per-mailbox "Authenticated SMTP" settings). The generic auth-failure message looks identical to a wrong password in the application's own logs.
- Provider requires an app-specific password when the account has MFA enabled — the regular login password won't work over SMTP even if it's correct.

**Diagnose, don't guess** — turn on PHPMailer's (or your mail library's) verbose debug output temporarily, log it server-side, and read the *actual* SMTP server response text, not just the library's generic summary:

```php
if ($debugEnabled) {
    $mail->SMTPDebug   = 2;
    $mail->Debugoutput = function (string $str): void {
        error_log('SMTP DEBUG: ' . trim($str));
    };
}
```

The real response (e.g. `535 5.7.139 SmtpClientAuthentication is disabled for the Tenant`) tells you definitively which of the above it is, instead of cycling through fixes by trial and error. Turn debug logging back off once diagnosed — it shouldn't run permanently in production.

**When enabling SMTP AUTH on a mailbox that was previously blocked**, override at the *individual mailbox* level rather than the tenant/organization level if only one mailbox needs to send mail — keeps the security posture tighter for every other account. On Microsoft 365 this is `Set-CASMailbox -Identity user@domain.com -SmtpClientAuthenticationDisabled $false` via PowerShell (Exchange Online Management module) — note this can take up to an hour to propagate even though the setting shows as changed immediately.

## 6. Charset/encoding as a (minor) integrity issue

Not a security vulnerability, but worth including here since it was found during this hardening pass: PHPMailer (and most mail libraries) default to a legacy charset (ISO-8859-1) unless explicitly told otherwise. If your templates are saved as UTF-8 (curly quotes, em dashes, non-ASCII characters), failing to declare `CharSet = 'UTF-8'` on every mailer instance causes those bytes to be mislabeled and display as garbled text (`â€™` instead of `'`) in the recipient's inbox. Fix once, centrally, in whatever shared "configure the mailer" function exists, rather than per call site.

## Quick audit checklist for a new site

- [ ] `APP_DEBUG` / equivalent debug flag off in production
- [ ] Secrets file excluded from deploy process
- [ ] HTTPS enforced, security headers present (verify with `curl -I`)
- [ ] Confirm the web server type before trusting `.htaccess` or any Apache-specific config
- [ ] Dotfiles and project metadata (`.env`, `.git`, `composer.json`) blocked from public HTTP access
- [ ] Passwords hashed, never logged in plaintext
- [ ] CSRF protection on all state-changing forms
- [ ] Session cookies `HttpOnly` + `Secure`, session ID regenerated on login
- [ ] CAPTCHA widget version matches the site key type
- [ ] SMTP credentials tested with verbose debug logging if auth fails, not guessed at
- [ ] Admin/internal routes both `noindex`ed and access-controlled (never rely on obscurity alone)

