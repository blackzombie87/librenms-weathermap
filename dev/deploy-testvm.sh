#!/usr/bin/env bash
# Deploy the plugin from the current working tree to the LibreNMS test VM and (re)install it.
# Usage: dev/deploy-testvm.sh [host]        (default host: $WM_VM_HOST)
# Needs key-based `ssh root@host`. Contains no credentials. Nothing is pushed anywhere except to the VM.
#
# What it does on the VM (LibreNMS user "lnms", install dir /opt/librenms, see dev/README.md):
#  1. rsync the tree (without vendor/.git/.ref/.claude/node_modules/.phpunit.cache) to /opt/librenms-weathermap
#  2. first run only: register the directory as a global composer path repository and run
#     `lnms plugin:add blackzombie87/librenms-weathermap @dev` (the documented LibreNMS way; composer symlinks it)
#  3. migrate, give lnms the storage dirs, optimize:clear (+ route:cache when the plugin is enabled,
#     exactly what `lnms plugin:enable` does), `lnms plugin:enable weathermap`
set -euo pipefail

HOST="${1:-${WM_VM_HOST:?set WM_VM_HOST or pass the host as argument}}"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEST=/opt/librenms-weathermap
SSH_OPTS=(-o BatchMode=yes -o ConnectTimeout=10)

ssh "${SSH_OPTS[@]}" "root@${HOST}" "mkdir -p ${DEST} && chown lnms:lnms ${DEST}"
rsync -az --delete -e "ssh ${SSH_OPTS[*]}" \
  --exclude '/vendor/' --exclude '/.git/' --exclude '/.ref/' --exclude '/.claude/' \
  --exclude '/node_modules/' --exclude '/.phpunit.cache/' --exclude '.DS_Store' \
  "${ROOT}/" "root@${HOST}:${DEST}/"

ssh "${SSH_OPTS[@]}" "root@${HOST}" DEST="${DEST}" bash -s <<'REMOTE'
set -euo pipefail
chown -R lnms:lnms "$DEST"
as_ln() { su - lnms -s /bin/bash -c "cd /opt/librenms && $*"; }

if [ ! -e /opt/librenms/vendor/blackzombie87/librenms-weathermap ]; then
  as_ln "composer config -g repositories.librenms-weathermap path $DEST"
  as_ln "./lnms plugin:add blackzombie87/librenms-weathermap @dev"
else
  as_ln "composer dump-autoload --no-dev -q" || true
fi

# storage tree used by the plugin (A2), owned by the web/CLI user
as_ln "mkdir -p storage/app/weathermap/{configs,output,history,images/objects,images/backgrounds}"
as_ln "php artisan migrate --force --no-interaction"
as_ln "php artisan optimize:clear"
as_ln "./lnms plugin:enable weathermap"   # also runs route:cache
as_ln "./lnms plugin:enable weathermap" >/dev/null
systemctl reload php8.4-fpm 2>/dev/null || true
echo "deployed: $(as_ln "php artisan route:list --name=weathermap --json" | php -r '$j=json_decode(stream_get_contents(STDIN),true);echo count($j)," weathermap routes";')"
REMOTE
