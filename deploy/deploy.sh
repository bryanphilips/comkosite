#!/usr/bin/env bash
##############################################################################
# COMBROK (comksite) – Deploy Script
#
# Usage:
#   chmod +x deploy/deploy.sh
#   ./deploy/deploy.sh
#
# Prerequisites (first time only):
#   1. Run deploy/00-server-setup.sh once on the server (as root) — installs
#      PHP-FPM + extensions and creates /var/www/website/comksite. On this
#      server it lives at /home/deploy/server-setup/00-server-setup.sh.
#   2. Install deploy/nginx-comksite.conf on the server (comksite runs on
#      combrok.co.ke via normal port 80/443, alongside the other
#      sites on this box — all told apart by hostname, no port juggling
#      needed). On this server it lives at /home/deploy/configs/.
#   3. Create /var/www/website/comksite/.env by hand on the server — see
#      deploy/README.md. This script never overwrites it.
##############################################################################

set -euo pipefail

# ── Configuration ────────────────────────────────────────────────────────────
SERVER="91.98.121.13"
SSH_USER="deploy"
REMOTE_DIR="/var/www/website/comksite"

# ── 1. Seed data files on a brand-new server (first deploy only) ────────────
# The 4 market-report datasets (ctc-broker/ctc-auction/orthodox-broker/
# orthodox-auction) are excluded from the regular sync below so a deploy
# never clobbers data an admin has uploaded since. But on a fresh server
# they won't exist yet — push the starting copies once if missing.
echo "▶ Checking for existing market-report data on the server..."
if ! ssh "${SSH_USER}@${SERVER}" "test -f ${REMOTE_DIR}/assets/data/ctc-broker.json"; then
  echo "  Not found — seeding initial dataset files"
  ssh "${SSH_USER}@${SERVER}" "mkdir -p ${REMOTE_DIR}/assets/data"
  rsync -avz assets/data/ctc-broker.json assets/data/ctc-auction.json \
    assets/data/orthodox-broker.json assets/data/orthodox-auction.json \
    "${SSH_USER}@${SERVER}:${REMOTE_DIR}/assets/data/"
else
  echo "  Found — leaving live data alone"
fi

# Weekly market report highlights (home-page live card) — also written live
# from the admin panel, so it's excluded below; seed it once if missing.
if ! ssh "${SSH_USER}@${SERVER}" "test -f ${REMOTE_DIR}/assets/data/sale-highlights.json"; then
  echo "  Seeding sale-highlights.json"
  rsync -avz assets/data/sale-highlights.json "${SSH_USER}@${SERVER}:${REMOTE_DIR}/assets/data/"
fi

# ── 2. Upload everything else ────────────────────────────────────────────────
# --checksum: compare files by content hash, not size+mtime. Without this,
# rsync's default "quick check" can decide a file is unchanged purely from
# its timestamp and skip re-uploading it even though the content differs —
# this has actually happened (a deploy reported ~15KB transferred for a
# ~40MB site, meaning real edits were silently skipped). Slower, but correct.
echo "▶ Uploading to ${SSH_USER}@${SERVER}:${REMOTE_DIR} ..."
rsync -avz --checksum --delete \
  --exclude='.DS_Store' \
  --exclude='.git' \
  --exclude='/vendor' \
  --exclude='/node_modules' \
  --exclude='/.env' \
  --exclude='/documentation' \
  --exclude='/invoices' \
  --exclude='/_backups' \
  --exclude='/_to_delete' \
  --exclude='/deploy' \
  --exclude='/tools' \
  --exclude='/cache' \
  --exclude='/Dockerfile' \
  --exclude='*.sh' \
  --exclude='/.cpanel.yml' \
  --exclude='/.gitignore' \
  --exclude='/assets/data/ctc-broker.json' \
  --exclude='/assets/data/ctc-auction.json' \
  --exclude='/assets/data/orthodox-broker.json' \
  --exclude='/assets/data/orthodox-auction.json' \
  --exclude='/assets/data/auction-schedule-current.pdf' \
  --exclude='/assets/data/auction-schedule-meta.json' \
  --exclude='/assets/data/sale-highlights.json' \
  --exclude='/assets/data/broker.json' \
  --exclude='/assets/data/auction.json' \
  ./ \
  "${SSH_USER}@${SERVER}:${REMOTE_DIR}/"
echo "✓ Upload complete"

# Private files are excluded so they never reach the public web root:
# documentation/ and invoices/ (client invoices, security write-ups),
# _backups/ and _to_delete/ (local safety copies), deploy/ + tools/ +
# Dockerfile + *.sh (server IP, setup scripts). Because rsync runs with
# --delete, any copies a previous deploy left on the server are removed.
#
# Note on the excludes above: .env holds production secrets and is created
# once by hand on the server (never pushed from here). The four ctc-*/
# orthodox-* files are updated live through the admin Data Upload panel —
# excluding them means a deploy never overwrites or deletes data an admin
# uploaded after the last release. broker.json/auction.json are the old,
# now-unused pre-migration files (superseded by the ctc-*/orthodox-* ones)
# — excluded because they were once written by the live admin panel (so
# they're owned by www-data on the server) and rsync can't set an mtime on
# a file it doesn't own, which was aborting the ENTIRE deploy every run —
# --checksum still compares content, but touching an excluded file's
# metadata is skipped entirely, so this is a permanent fix, not a workaround.

# ── 3. Install dependencies + fix permissions on the server ─────────────────
# rsync -a preserves permission bits from the SOURCE (your Mac). If files
# there are overly restrictive (e.g. 600, owner-only — this has happened
# before), PHP-FPM/Nginx (running as www-data) can't read them at all and
# the whole site 403s/500s. So every deploy normalises perms on the server
# itself rather than trusting whatever arrived over rsync.
#
# Every step below is wrapped in "|| echo ..." so ONE bad file can never
# silently skip everything after it. This has bitten us twice already:
#   1. composer erroring out (network hiccup etc.) stopped the whole && chain
#      before permissions were touched at all.
#   2. chgrp -R www-data . failing on a file it doesn't own (broker.json,
#      once written by the live admin panel as www-data, so 'deploy' — not
#      root — can't reassign its group) stopped everything queued after it,
#      including the assets/data write-permission fix the admin upload
#      feature actually depends on.
# broker.json/auction.json are now excluded from rsync entirely (see step 2
# notes), but this defends against any future file with the same mismatch
# rather than relying on every such file being remembered and excluded.
echo "▶ Running composer install + permission fix on the server..."
ssh "${SSH_USER}@${SERVER}" "cd ${REMOTE_DIR} && \
  (composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader || echo '⚠ composer install failed — continuing anyway, check server manually') && \
  (find . -type d -exec chmod 755 {} + || echo '⚠ chmod (dirs) had errors — continuing anyway') && \
  (find . -type f ! -name '.env' -exec chmod 644 {} + || echo '⚠ chmod (files) had errors — continuing anyway') && \
  (chgrp -R www-data . || echo '⚠ chgrp had errors on some files (likely owned by a different user, e.g. www-data) — continuing anyway') && \
  (chmod -R g+rwX assets/data || echo '⚠ chmod on assets/data had errors — continuing anyway') && \
  (find assets/data -type d -exec chmod g+s {} + || echo '⚠ setgid on assets/data had errors — continuing anyway') && \
  ( [ -f .env ] && chmod 640 .env && chgrp www-data .env || true )"
echo "✓ Remote setup complete"

# ── 4. Done ───────────────────────────────────────────────────────────────────
echo ""
echo "✅ Deployment complete!"
echo "   Open: https://combrok.co.ke"
