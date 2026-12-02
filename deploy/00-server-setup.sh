#!/usr/bin/env bash
# deploy/00-server-setup.sh
#
# One-time setup for comksite on your existing Hetzner box (91.98.121.13),
# which already runs Nginx for other sites. Root login is disabled, so
# this runs via the "deploy" user + sudo instead. Run this ONCE:
#
#   scp deploy/00-server-setup.sh deploy@91.98.121.13:/home/deploy/server-setup/
#   ssh -t deploy@91.98.121.13 'sudo bash /home/deploy/server-setup/00-server-setup.sh'
#
# The -t forces a terminal so sudo can prompt for a password — without it
# you'll hit "sudo: a terminal is required to authenticate".
#
# What it does:
#   - Installs PHP-FPM + the extensions this app needs (zip, xml,
#     mbstring, curl) — ext-zip specifically is required for the admin
#     Excel-upload feature — using Ubuntu's own default PHP packages
#     (no ondrej/php PPA: it doesn't publish builds for very new Ubuntu
#     releases yet, and Ubuntu's own repo already ships a PHP 8.x that's
#     new enough for this app). Nginx is assumed already installed for
#     eatta-prism; this is safe to re-run either way.
#   - Installs Composer, if not already present.
#   - Creates /var/www/website/comksite, owned by deploy:www-data with the
#     setgid bit so files created by either the deploy user (via rsync)
#     or PHP-FPM (via the admin data-upload feature) stay group-writable.
#   - Adds the "deploy" user to the www-data group.
#   - Raises PHP upload limits so .xlsx/.pdf uploads via the admin panel
#     don't get rejected before the app even sees them.
#
# comksite runs on normal port 80/443 via its own hostname
# (combrok.duckdns.org — see deploy/nginx-comksite.conf), told apart from
# other sites on this box by server_name, not by port. No ufw port-opening
# needed for comksite itself.
#
# It does NOT copy your code or set up .env — that's deploy/deploy.sh
# plus the one manual .env step described in deploy/README.md.

set -euo pipefail

DEPLOY_USER="deploy"
APP_DIR="/var/www/website/comksite"

echo "==> Removing any previously-added ondrej/php PPA (not published for this"
echo "    Ubuntu release yet — a leftover broken entry would fail every apt update)"
if command -v add-apt-repository >/dev/null 2>&1; then
  add-apt-repository --remove -y ppa:ondrej/php >/dev/null 2>&1 || true
fi
rm -f /etc/apt/sources.list.d/*ondrej*php* 2>/dev/null || true

echo "==> Updating package lists"
apt-get update -y

echo "==> Installing Nginx (no-op if already present) + PHP-FPM + extensions"
echo "    (using Ubuntu's own default PHP version — no third-party PPA)"
apt-get install -y software-properties-common ca-certificates lsb-release apt-transport-https curl nginx
apt-get install -y \
  php-fpm php-cli php-common \
  php-curl php-mbstring php-xml php-zip \
  git unzip

# OPcache is a separate package on some Ubuntu/PHP releases and bundled
# into php-common on others. Try it, but don't fail the whole script if
# this specific package name doesn't exist on this release.
apt-get install -y php-opcache || echo "    (php-opcache not available as a separate package — likely already bundled, continuing)"

echo "==> Installing Composer"
if ! command -v composer >/dev/null 2>&1; then
  curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
fi

# Ubuntu's default PHP version varies by release (8.1, 8.3, 8.4, ...) — detect
# whatever just got installed rather than assuming a specific number.
PHP_VER="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
PHP_FPM_SERVICE="php${PHP_VER}-fpm"
PHP_INI="/etc/php/${PHP_VER}/fpm/php.ini"
PHP_FPM_SOCK="/run/php/php${PHP_VER}-fpm.sock"
echo "==> Detected PHP ${PHP_VER} (service: ${PHP_FPM_SERVICE}, socket: ${PHP_FPM_SOCK})"

echo "==> Raising PHP upload limits (admin panel uploads .xlsx up to 8MB, .pdf up to 15MB)"
sed -i \
  -e "s/^upload_max_filesize\s*=.*/upload_max_filesize = 20M/" \
  -e "s/^post_max_size\s*=.*/post_max_size = 20M/" \
  "$PHP_INI"

echo "==> Creating ${APP_DIR}, owned by ${DEPLOY_USER}:www-data (setgid so PHP-FPM"
echo "    can write assets/data/ after admin uploads, and deploy can rsync)"
mkdir -p "$APP_DIR"
id -u "$DEPLOY_USER" >/dev/null 2>&1 || useradd -m -s /bin/bash "$DEPLOY_USER"
usermod -aG www-data "$DEPLOY_USER"
chown -R "${DEPLOY_USER}:www-data" "$APP_DIR"
chmod -R g+rwX "$APP_DIR"
find "$APP_DIR" -type d -exec chmod g+s {} \;

echo "==> Restarting PHP-FPM"
systemctl restart "$PHP_FPM_SERVICE"
systemctl enable "$PHP_FPM_SERVICE"

echo ""
echo "==> Done. IMPORTANT — check this against deploy/nginx-comksite.conf:"
echo "    PHP-FPM socket is: ${PHP_FPM_SOCK}"
echo "    If that does NOT say php8.3-fpm.sock, edit the fastcgi_pass line in"
echo "    deploy/nginx-comksite.conf to match before installing it."
echo ""
echo "    Next steps:"
echo "    1. Run deploy/deploy.sh from your Mac to push the code."
echo "    2. Install /home/deploy/configs/nginx-comksite.conf on the server (see its header comment)."
echo "    3. Create /var/www/website/comksite/.env by hand on the server (see deploy/README.md)."
