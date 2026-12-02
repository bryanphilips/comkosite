# Deploying comksite to Hetzner (91.98.121.13)

This runs alongside your other sites on the same box (under `/var/www/`),
told apart by hostname. comksite's hostname is a free DuckDNS subdomain:
**combrok.duckdns.org** → `91.98.121.13`. The app lives on the server at
`/var/www/website/comksite`.

## One-time server setup

Root login is disabled, so everything goes through `deploy` + `sudo`
instead (this assumes the `deploy` user is in `sudoers` — it's the same
account you already SSH in as for eatta-prism):

```bash
# From your Mac, upload the setup script into deploy's server-setup dir,
# then run it with sudo over SSH
scp deploy/00-server-setup.sh deploy@91.98.121.13:/home/deploy/server-setup/
ssh -t deploy@91.98.121.13 'sudo bash /home/deploy/server-setup/00-server-setup.sh'
```

The `-t` forces a terminal so `sudo` can actually prompt for a password —
without it you'll get `sudo: a terminal is required to authenticate`.
When prompted, enter the `deploy` user's own login password (not a "root
password" — there isn't one once root login is disabled).

This installs PHP-FPM + the extensions the app needs (`zip`, `xml`,
`mbstring`, `curl` — `zip` specifically is required for the admin
Excel-upload feature) using **Ubuntu's own default PHP packages** (no
`ondrej/php` PPA — it doesn't have builds for brand-new Ubuntu releases
right away, which is what caused the `404 Not Found` / "does not have a
Release file" error if you saw one). It also creates
`/var/www/website/comksite` and adds the `deploy` user to the `www-data`
group so both rsync deploys and the admin panel's own file writes land
with the right permissions. It does not touch your other sites or their
Nginx config.

**Check the last few lines of its output** — it prints the PHP version
and socket path it actually detected, e.g.:

```
PHP-FPM socket is: /run/php/php8.5-fpm.sock
```

`deploy/nginx-comksite.conf` is already set to `php8.5-fpm.sock` to match
this server. If a future rebuild detects a different version, update the
`fastcgi_pass` line in that file to match before the next step.

Then install the Nginx site:

```bash
scp deploy/nginx-comksite.conf deploy@91.98.121.13:/home/deploy/configs/
ssh -t deploy@91.98.121.13 '
  sudo cp /home/deploy/configs/nginx-comksite.conf /etc/nginx/sites-available/comksite &&
  sudo ln -sf /etc/nginx/sites-available/comksite /etc/nginx/sites-enabled/comksite &&
  sudo nginx -t && sudo systemctl reload nginx
'
```

comksite runs on the normal port 80 here, distinguished from your other
sites purely by `server_name combrok.duckdns.org;` — no `default_server`
(that stays with whichever site should answer requests with no matching
Host header).

### TLS (Let's Encrypt, free)

Confirm DNS is actually resolving first:

```bash
nslookup combrok.duckdns.org   # should show 91.98.121.13
```

Then issue the certificate:

```bash
ssh -t deploy@91.98.121.13 '
  sudo apt-get install -y certbot python3-certbot-nginx &&
  sudo certbot --nginx -d combrok.duckdns.org
'
```

Certbot edits `/etc/nginx/sites-available/comksite` itself to add the
443/TLS server block and redirect HTTP → HTTPS. After it succeeds, update
`APP_URL` in the server's `.env` to `https://combrok.duckdns.org` (see
below) and reload Nginx once more.

DuckDNS domains need their IP re-confirmed periodically or the free tier
can consider them stale — worth setting up their simple cron-based
updater on the server at some point, but not required for this deploy to
work today.

## First deploy

```bash
chmod +x deploy/deploy.sh
./deploy/deploy.sh
```

This rsyncs the project up (excluding `.git`, `vendor`, `.env`, and the
four data files the admin panel manages live), then runs
`composer install` and fixes permissions on `assets/data/` over SSH.

**Before it'll work, create the production `.env` by hand on the server**
— `deploy.sh` never uploads `.env`, on purpose, so your local dev values
never overwrite production secrets.

1. Copy the template up — `deploy` already owns
   `/var/www/website/comksite`, so no `sudo` is needed for this part:

   ```bash
   scp deploy/env.production.example deploy@91.98.121.13:/var/www/website/comksite/.env
   ```

2. Lock the permissions down: readable by `deploy` (you) and `www-data`
   (the user PHP-FPM runs as, which is what actually needs to read this
   file at runtime) — nobody else:

   ```bash
   ssh deploy@91.98.121.13 'chgrp www-data /var/www/website/comksite/.env && chmod 640 /var/www/website/comksite/.env'
   ```

   (Don't use `chmod 600` here — with the file owned by `deploy` alone,
   PHP-FPM running as `www-data` wouldn't be able to read it at all, and
   the site would fail to load. `640` is owner read/write, group
   read-only, nothing for anyone else.)

3. Edit it in place (`-t` gives `nano` the terminal it needs):

   ```bash
   ssh -t deploy@91.98.121.13 'nano /var/www/website/comksite/.env'
   ```

   Fill in:
   - `APP_URL="http://combrok.duckdns.org"` (already set in the template
     — switch to `https://` once the Let's Encrypt cert above is issued)
   - `APP_DEBUG=false` (already set in the template — keep it `false`
     in production)
   - Real `SMTP_USER` / `SMTP_PASS` (an app password if using Gmail)
   - Real `RECAPTCHA_SITE_KEY` / `RECAPTCHA_SECRET`
   - `ADMIN_USERNAME` and `ADMIN_PASSWORD_HASH` (see next step)

4. Generate a real admin password hash **on the server itself**, so the
   plaintext password never leaves your terminal or gets typed anywhere
   else:

   ```bash
   ssh deploy@91.98.121.13 "php -r \"echo password_hash('choose-a-strong-password', PASSWORD_BCRYPT), PHP_EOL;\""
   ```

   Paste the printed hash into `ADMIN_PASSWORD_HASH` in the `.env` you
   opened in step 3 (it'll look like `$2y$10$...` — keep the quotes
   around it in the `.env` file).

5. Double check the result — this should print `640` and show `deploy
   www-data` as owner/group:

   ```bash
   ssh deploy@91.98.121.13 'ls -l /var/www/website/comksite/.env'
   ```

## Verify

- `http://combrok.duckdns.org/` (or `https://` once TLS is set up) —
  homepage loads, images and the new social share image resolve.
- `.../?p=market-reports` — charts and tables render (confirms
  `assets/data/ctc-broker.json`/`ctc-auction.json`/`orthodox-broker.json`/
  `orthodox-auction.json` made it across).
- `.../?p=admin-login` — sign in with the admin credentials you just
  set, then try a small Excel upload on `?p=admin-upload` to confirm
  `assets/data/` is writable by PHP-FPM.

## Every subsequent deploy

```bash
./deploy/deploy.sh
```

Safe to re-run any time — it never touches `.env` or the live
`ctc-broker.json`/`ctc-auction.json`/`orthodox-broker.json`/
`orthodox-auction.json`/auction-schedule files once they exist.

## Preview site (show the client before going live)

A separate copy of the site at **https://combrok.duckdns.org** (or any
DuckDNS name you choose), on the same server, completely apart from the
live site at combrok.co.ke: its own folder (`/var/www/website/comksite-preview`),
its own `.env`, data and HTTPS certificate. It is hidden from Google
(`noindex` + `robots.txt` disallow) and can be password-protected.

1. On https://www.duckdns.org make sure `combrok` (or your chosen name)
   points to `91.98.121.13`.
2. From the project folder on your Mac:

```bash
./deploy/deploy-preview.sh setup        # first time: folder, .env, data, HTTPS, Nginx (asks for sudo password)
./deploy/deploy-preview.sh password     # optional: require a username/password to view
./deploy/deploy-preview.sh              # after any change: upload the latest code
./deploy/deploy-preview.sh sync-data    # copy the latest live market data into the preview
./deploy/deploy-preview.sh nopassword   # remove the login prompt
```

Different address: `PREVIEW_HOST=combrok-preview.duckdns.org ./deploy/deploy-preview.sh setup`

Notes
- The preview `.env` is a copy of the live one with `APP_URL` set to the
  preview address and `APP_ENV="staging"`. Forms therefore email the same
  inboxes as the live site; edit `NOTIFY_*` in the preview `.env` to send
  test enquiries elsewhere.
- reCAPTCHA: add the preview domain to the site key's allowed domains in the
  Google reCAPTCHA admin console, or the forms will show "Invalid domain".
- Admin uploads on the preview change only the preview's data.
- When the client approves, deploy to live as usual with `./deploy/deploy.sh`.

## Update only the Market Reports page on the live site

Puts the new Market Intelligence dashboard on combrok.co.ke/market-reports
while every other live page stays as it is (and adds the Weekly Market
Report upload to the live admin panel).

```bash
./deploy/deploy-market-reports.sh            # backs up the old page, then uploads
./deploy/deploy-market-reports.sh rollback   # puts the old page back
```

The live-layout versions of the page live in `deploy/market-reports-live/`
(they bring their own styles because the live site still has the old
header). When the full redesign goes live with `./deploy/deploy.sh`, those
are no longer needed.
