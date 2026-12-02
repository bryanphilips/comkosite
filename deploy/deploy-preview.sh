#!/usr/bin/env bash
##############################################################################
# COMBROK (comksite) – PREVIEW deploy
#
# Puts the upgraded site on a separate preview address (default
# https://combrok.duckdns.org) on the same server, so the client can review
# it before it replaces the live site at combrok.co.ke. The live site, its
# folder, .env, data and certificate are never touched.
#
# Usage (run from the project folder on your Mac):
#   ./deploy/deploy-preview.sh setup       # first time only (asks for your sudo password)
#   ./deploy/deploy-preview.sh             # upload the latest code (run after every change)
#   ./deploy/deploy-preview.sh password    # require a login to view the preview
#   ./deploy/deploy-preview.sh nopassword  # remove the login prompt
#   ./deploy/deploy-preview.sh sync-data   # refresh preview data from the live site
#
# Different address? e.g.  PREVIEW_HOST=combrok-preview.duckdns.org ./deploy/deploy-preview.sh setup
# The DuckDNS name must point to the server IP below (set it on duckdns.org).
##############################################################################
set -euo pipefail

SERVER="91.98.121.13"
SSH_USER="deploy"
PREVIEW_HOST="${PREVIEW_HOST:-combrok.duckdns.org}"
PREVIEW_DIR="/var/www/website/comksite-preview"
LIVE_DIR="/var/www/website/comksite"
CONF_DIR="/home/deploy/configs"
MODE="${1:-deploy}"

cd "$(dirname "$0")/.."
R="${SSH_USER}@${SERVER}"

check_dns() {
  local ip
  ip="$(dig +short "$PREVIEW_HOST" A 2>/dev/null | tail -n1 || true)"
  if [ "$ip" != "$SERVER" ]; then
    echo "✗ ${PREVIEW_HOST} points to '${ip:-nothing}', not ${SERVER}."
    echo "  Log in at https://www.duckdns.org, set the IP of '${PREVIEW_HOST%%.duckdns.org}' to ${SERVER}, wait a minute, then re-run."
    exit 1
  fi
  echo "✓ ${PREVIEW_HOST} → ${SERVER}"
}

upload_code() {
  echo "▶ Uploading code to ${PREVIEW_HOST} (${PREVIEW_DIR})..."
  echo "  (first upload sends ~70 MB of images and can take several minutes; later uploads only send changes)"
  # Live progress: overall % with rsync 3.x (Homebrew), per-file with the rsync macOS ships.
  local PROG=(--progress)
  if rsync --version 2>/dev/null | head -1 | grep -qE 'version 3\.'; then PROG=(--info=progress2 --no-inc-recursive); fi
  # No -z: photos are already compressed, so compressing again only slows the upload.
  rsync -a --checksum --delete --partial "${PROG[@]}" \
    --exclude='.DS_Store' --exclude='.git' --exclude='/vendor' --exclude='/node_modules' --exclude='/.env' \
    --exclude='/documentation' --exclude='/invoices' --exclude='/_backups' --exclude='/_to_delete' \
    --exclude='/deploy' --exclude='/tools' --exclude='/cache' --exclude='/Dockerfile' --exclude='*.sh' \
    --exclude='/.cpanel.yml' --exclude='/.gitignore' \
    --exclude='/assets/data/ctc-broker.json' --exclude='/assets/data/ctc-auction.json' \
    --exclude='/assets/data/orthodox-broker.json' --exclude='/assets/data/orthodox-auction.json' \
    --exclude='/assets/data/auction-schedule-current.pdf' --exclude='/assets/data/auction-schedule-meta.json' \
    --exclude='/assets/data/sale-highlights.json' --exclude='/assets/data/broker.json' --exclude='/assets/data/auction.json' \
    ./ "${R}:${PREVIEW_DIR}/"
  echo "▶ composer install + permissions..."
  ssh "$R" "cd ${PREVIEW_DIR} && \
    (composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader || echo '⚠ composer install failed, check manually') && \
    (find . -type d -exec chmod 755 {} + || true) && \
    (find . -type f ! -name '.env' -exec chmod 644 {} + || true) && \
    (chgrp -R www-data . 2>/dev/null || true) && \
    (chmod -R g+rwX assets/data || true) && \
    (find assets/data -type d -exec chmod g+s {} + || true) && \
    ( [ -f .env ] && chmod 640 .env && chgrp www-data .env || true )"
}

# Runs a generated root script on the server in one sudo session (one password prompt).
run_root() {
  local name="$1" body="$2"
  ssh "$R" "mkdir -p ${CONF_DIR}"
  printf '%s\n' "$body" | ssh "$R" "cat > ${CONF_DIR}/${name} && chmod 700 ${CONF_DIR}/${name}"
  ssh -t "$R" "sudo bash ${CONF_DIR}/${name}; rm -f ${CONF_DIR}/${name}"
}

case "$MODE" in
  setup)
    check_dns
    # Fill in the Nginx template; the first server block alone (port 80) is
    # enough for Let's Encrypt to issue the certificate.
    sed -e "s#__HOST__#${PREVIEW_HOST}#g" -e "s#__ROOT__#${PREVIEW_DIR}#g" deploy/nginx-comksite-preview.conf > /tmp/comksite-preview.conf
    awk 'BEGIN{n=0} /^server \{/{n++} n<=1{print} n==1 && /^\}/{exit}' /tmp/comksite-preview.conf > /tmp/comksite-preview-http.conf
    ssh "$R" "mkdir -p ${CONF_DIR}"
    scp -q /tmp/comksite-preview.conf /tmp/comksite-preview-http.conf "${R}:${CONF_DIR}/"

    run_root "preview-setup.sh" "set -e
H='${PREVIEW_HOST}'; P='${PREVIEW_DIR}'; L='${LIVE_DIR}'; C='${CONF_DIR}'
echo '▶ Creating preview folder'
mkdir -p \"\$P/assets/data\"
chown -R ${SSH_USER}:www-data \"\$P\"; chmod -R g+rwX \"\$P\"; find \"\$P\" -type d -exec chmod g+s {} +

if [ ! -f \"\$P/.env\" ]; then
  echo '▶ Creating preview .env (copy of live, with the preview address)'
  cp \"\$L/.env\" \"\$P/.env\"
  sed -i -E \"s#^APP_URL=.*#APP_URL=\\\"https://\$H\\\"#; s#^APP_ENV=.*#APP_ENV=\\\"staging\\\"#; s#^APP_DEBUG=.*#APP_DEBUG=\\\"false\\\"#\" \"\$P/.env\"
  grep -q '^APP_ENV=' \"\$P/.env\" || echo 'APP_ENV=\"staging\"' >> \"\$P/.env\"
  chown ${SSH_USER}:www-data \"\$P/.env\"; chmod 640 \"\$P/.env\"
fi

echo '▶ Copying live market data into the preview (existing preview data is kept)'
cp -an \"\$L/assets/data/.\" \"\$P/assets/data/\" 2>/dev/null || true
chown -R ${SSH_USER}:www-data \"\$P/assets/data\"; chmod -R g+rwX \"\$P/assets/data\"

[ -f /etc/nginx/snippets/comksite-preview-auth.conf ] || : > /etc/nginx/snippets/comksite-preview-auth.conf

OTHER=\$(grep -rlE \"server_name[^;]*\\b\$H\\b\" /etc/nginx/sites-enabled/ 2>/dev/null | grep -v comksite-preview || true)
[ -n \"\$OTHER\" ] && echo \"⚠ \$H is also named in: \$OTHER (old setup?). Remove that server block if the preview shows the wrong site.\"

if [ ! -f \"/etc/letsencrypt/live/\$H/fullchain.pem\" ]; then
  echo '▶ Getting an HTTPS certificate for' \"\$H\"
  cp \"\$C/comksite-preview-http.conf\" /etc/nginx/sites-available/comksite-preview
  ln -sf /etc/nginx/sites-available/comksite-preview /etc/nginx/sites-enabled/comksite-preview
  nginx -t && systemctl reload nginx
  certbot certonly --nginx -d \"\$H\"
fi

echo '▶ Installing the preview site'
cp \"\$C/comksite-preview.conf\" /etc/nginx/sites-available/comksite-preview
ln -sf /etc/nginx/sites-available/comksite-preview /etc/nginx/sites-enabled/comksite-preview
nginx -t && systemctl reload nginx
echo '✓ Server ready'"
    upload_code
    echo ""
    echo "✅ Preview ready: https://${PREVIEW_HOST}"
    echo "   Optional: ./deploy/deploy-preview.sh password   (require a login)"
    ;;

  deploy)
    check_dns
    upload_code
    echo ""
    echo "✅ Preview updated: https://${PREVIEW_HOST}"
    ;;

  password)
    read -r -p "Preview username: " U
    read -r -s -p "Preview password: " PW; echo
    HASH="$(openssl passwd -apr1 "$PW")"
    run_root "preview-auth.sh" "set -e
printf '%s\n' '${U}:${HASH}' > /etc/nginx/.htpasswd-comksite-preview
chown root:www-data /etc/nginx/.htpasswd-comksite-preview; chmod 640 /etc/nginx/.htpasswd-comksite-preview
printf 'auth_basic \"Combrok preview\";\nauth_basic_user_file /etc/nginx/.htpasswd-comksite-preview;\n' > /etc/nginx/snippets/comksite-preview-auth.conf
nginx -t && systemctl reload nginx
echo '✓ Preview now asks for a login'"
    ;;

  nopassword)
    run_root "preview-noauth.sh" "set -e
: > /etc/nginx/snippets/comksite-preview-auth.conf
nginx -t && systemctl reload nginx
echo '✓ Login prompt removed'"
    ;;

  sync-data)
    ssh "$R" "cp -a ${LIVE_DIR}/assets/data/. ${PREVIEW_DIR}/assets/data/ && (chmod -R g+rwX ${PREVIEW_DIR}/assets/data 2>/dev/null || true) && echo '✓ Preview data refreshed from live'"
    ;;

  *)
    echo "Unknown mode '$MODE'. Use: setup | deploy | password | nopassword | sync-data"; exit 1 ;;
esac
