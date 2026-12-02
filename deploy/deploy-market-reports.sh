#!/usr/bin/env bash
##############################################################################
# COMBROK – update ONLY the Market Reports page on the LIVE site
#
# Puts the new Market Intelligence dashboard on https://combrok.co.ke/market-reports
# while every other live page stays exactly as it is. Also adds the
# "Weekly Market Report" upload to the live admin panel.
#
#   ./deploy/deploy-market-reports.sh            # back up + upload
#   ./deploy/deploy-market-reports.sh rollback   # put the previous page back
#
# Files sent (nothing is deleted on the server):
#   from deploy/market-reports-live/  (versions made to fit the current live site)
#     pages/market-reports.php, pages/admin-upload.php, assets/css/mr-live.css
#   from the project
#     assets/css/market-reports.css, assets/css/admin-dashboard.css, assets/js/market-reports.js,
#     lib/weekly_report.php, api/api_admin_upload_weekly_report.php,
#     assets/vendor/jakarta/ (font)
#   assets/data/sale-highlights.json only if the server has none yet
##############################################################################
set -euo pipefail

SERVER="91.98.121.13"
SSH_USER="deploy"
REMOTE_DIR="/var/www/website/comksite"
BACKUP="/home/deploy/backups/market-reports-before-update.tgz"
R="${SSH_USER}@${SERVER}"
cd "$(dirname "$0")/.."

FILES_REPLACED="pages/market-reports.php pages/admin-upload.php assets/css/market-reports.css assets/js/market-reports.js api/api_admin_delete_market_data.php"
FILES_NEW="assets/css/mr-live.css assets/css/admin-dashboard.css assets/templates lib/weekly_report.php api/api_admin_upload_weekly_report.php assets/vendor/jakarta"

if [ "${1:-}" = "rollback" ]; then
  echo "▶ Restoring the previous Market Reports page from ${BACKUP}..."
  ssh "$R" "cd ${REMOTE_DIR} && tar xzf ${BACKUP} && echo '✓ Previous page restored'"
  exit 0
fi

echo "▶ Backing up the current live files (for rollback)..."
ssh "$R" "mkdir -p \$(dirname ${BACKUP}) && cd ${REMOTE_DIR} && \
  ( [ -f ${BACKUP} ] && echo '  (keeping the existing backup from the first update)' || \
    (tar czf ${BACKUP} ${FILES_REPLACED} 2>/dev/null && echo '  ✓ saved ${BACKUP}') )"

echo "▶ Uploading the new Market Reports page..."
PROG=(--progress)
rsync --version 2>/dev/null | head -1 | grep -qE 'version 3\.' && PROG=(--info=progress2)
# page versions built for the current live layout
(cd deploy/market-reports-live && rsync -a --relative "${PROG[@]}" pages/market-reports.php pages/admin-upload.php assets/css/mr-live.css "${R}:${REMOTE_DIR}/")
# shared files straight from the project
rsync -a --relative "${PROG[@]}" assets/css/market-reports.css assets/css/admin-dashboard.css assets/templates/ assets/js/market-reports.js api/api_admin_delete_market_data.php lib/weekly_report.php api/api_admin_upload_weekly_report.php assets/vendor/jakarta/ "${R}:${REMOTE_DIR}/"

echo "▶ Weekly report data + permissions..."
if ! ssh "$R" "test -f ${REMOTE_DIR}/assets/data/sale-highlights.json"; then
  rsync -a assets/data/sale-highlights.json "${R}:${REMOTE_DIR}/assets/data/"
  echo "  seeded sale-highlights.json"
fi
ssh "$R" "cd ${REMOTE_DIR} && \
  (chmod 644 ${FILES_REPLACED} assets/css/mr-live.css assets/css/admin-dashboard.css lib/weekly_report.php api/api_admin_upload_weekly_report.php 2>/dev/null || true) && \
  (find assets/vendor/jakarta -type d -exec chmod 755 {} + ; find assets/vendor/jakarta -type f -exec chmod 644 {} + ) 2>/dev/null; \
  (chgrp -R www-data ${FILES_REPLACED} ${FILES_NEW} 2>/dev/null || true); \
  ( [ -f assets/data/sale-highlights.json ] && chgrp www-data assets/data/sale-highlights.json && chmod 664 assets/data/sale-highlights.json || true)"

echo ""
echo "✅ Done: https://combrok.co.ke/market-reports  (hard-refresh: Cmd+Shift+R)"
echo "   Undo with: ./deploy/deploy-market-reports.sh rollback"
