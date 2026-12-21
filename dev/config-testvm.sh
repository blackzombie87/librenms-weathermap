#!/usr/bin/env bash
# Switch the test VM between the RRD configurations the E2E is run against.
#   dev/config-testvm.sh A [host]   rrdtool backend, no rrdcached
#   dev/config-testvm.sh B [host]   rrdtool backend + rrdcached on unix:/run/rrdcached.sock
#   dev/config-testvm.sh C [host]   rrd.backend=php-rrd (installs php8.4-rrd), no rrdcached
set -euo pipefail
CFG="${1:?usage: config-testvm.sh A|B|C [host]}"
HOST="${2:-${WM_VM_HOST:?set WM_VM_HOST or pass the host as argument}}"
ssh -o BatchMode=yes -o ConnectTimeout=10 "root@${HOST}" CFG="$CFG" bash -s <<'REMOTE'
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
as_ln() { su - lnms -s /bin/bash -c "cd /opt/librenms && $*"; }
rrdcached_off() {
  as_ln "./lnms config:set rrdcached ''" >/dev/null 2>&1 || as_ln "./lnms config:clear rrdcached" >/dev/null 2>&1 || true
  systemctl stop rrdcached 2>/dev/null || true
}
rrdcached_on() {  # doc/Extensions/RRDCached.md (Debian), user/group = lnms
  apt-get install -y -qq rrdcached >/dev/null
  cat > /etc/default/rrdcached <<CONF
BASE_OPTIONS="-B -F -R"
BASE_PATH=/opt/librenms/rrd/
DAEMON_GROUP=lnms
DAEMON_USER=lnms
DAEMON=/usr/bin/rrdcached
JOURNAL_PATH=/var/lib/rrdcached/journal/
PIDFILE=/var/run/rrdcached.pid
SOCKFILE=/run/rrdcached.sock
SOCKGROUP=lnms
WRITE_JITTER=1800
WRITE_THREADS=4
WRITE_TIMEOUT=1800
CONF
  chown lnms:lnms /var/lib/rrdcached/journal/
  systemctl restart rrdcached
  as_ln "./lnms config:set rrdcached unix:/run/rrdcached.sock" >/dev/null
}
case "$CFG" in
  A) rrdcached_off; as_ln "./lnms config:set rrd.backend rrdtool" >/dev/null ;;
  B) rrdcached_on;  as_ln "./lnms config:set rrd.backend rrdtool" >/dev/null ;;
  C) rrdcached_off
     apt-get install -y -qq php8.4-rrd >/dev/null
     systemctl restart php8.4-fpm
     as_ln "./lnms config:set rrd.backend php-rrd" >/dev/null ;;
  *) echo "unknown configuration $CFG" >&2; exit 2 ;;
esac
as_ln "php artisan config:clear >/dev/null"
echo "configuration $CFG: rrd.backend=$(as_ln './lnms config:get rrd.backend') rrdcached='$(as_ln './lnms config:get rrdcached')' php-rrd=$(php -m | grep -qx rrd && echo yes || echo no)"
REMOTE
