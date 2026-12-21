#!/usr/bin/env bash
# Provision a fresh LibreNMS 26.12.x on the Debian 13 test VM (nginx + php8.4-fpm, scheduler timer, rrdtool).
# Follows doc/Installation/Install-LibreNMS.md (Debian 13 / NGINX), with a CLI instead of the web installer.
# Usage: dev/provision-testvm.sh [host]      (default host: $WM_VM_HOST)
# Destructive on the VM: replaces /opt/librenms and the "librenms" database. Never touches the local machine.
# Credentials: the DB password and the E2E admin password are generated ON THE VM (.env, /root/.wm-e2e.env).
set -euo pipefail

HOST="${1:-${WM_VM_HOST:?set WM_VM_HOST or pass the host as argument}}"
TAG="${WM_LIBRENMS_TAG:-26.12.2}"
SSH=(ssh -o BatchMode=yes -o ConnectTimeout=10 "root@${HOST}")

"${SSH[@]}" "TAG='${TAG}' bash -s" <<'REMOTE'
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
LN=lnms
as_ln() { su - "$LN" -s /bin/bash -c "cd /opt/librenms && $*"; }

apt-get update -qq
apt-get install -y -qq acl curl fping git mariadb-client mariadb-server mtr-tiny nginx-full nmap \
  php8.4-cli php8.4-curl php8.4-fpm php8.4-gd php8.4-gmp php8.4-mbstring php8.4-mysql php8.4-snmp php8.4-xml php8.4-zip php8.4-intl \
  python3-command-runner python3-dotenv python3-pip python3-psutil python3-pymysql python3-redis python3-setuptools python3-systemd \
  rrdtool snmp snmpd unzip whois composer

if [ ! -d /opt/librenms/.git ]; then
  rm -rf /opt/librenms
  git clone --quiet https://github.com/librenms/librenms.git /opt/librenms
fi
chown -R "$LN:$LN" /opt/librenms
git config --global --add safe.directory /opt/librenms
as_ln "git fetch -q --tags && git checkout -q -f $TAG"
chmod 771 /opt/librenms
mkdir -p /opt/librenms/rrd /opt/librenms/logs /opt/librenms/bootstrap/cache /opt/librenms/storage
chown -R "$LN:$LN" /opt/librenms
setfacl -d -m g::rwx /opt/librenms/rrd /opt/librenms/logs /opt/librenms/bootstrap/cache/ /opt/librenms/storage/
setfacl -R -m g::rwx /opt/librenms/rrd /opt/librenms/logs /opt/librenms/bootstrap/cache/ /opt/librenms/storage/

# this VM's LibreNMS user is "lnms" (not the documented "librenms"): LIBRENMS_USER tells LibreNMS so
as_ln "LIBRENMS_USER=$LN ./scripts/composer_wrapper.php install --no-dev"

sed -i 's#^;\?date.timezone =.*#date.timezone = Etc/UTC#' /etc/php/8.4/fpm/php.ini /etc/php/8.4/cli/php.ini
timedatectl set-timezone Etc/UTC 2>/dev/null || true

# MariaDB
CNF=/etc/mysql/mariadb.conf.d/50-server.cnf
grep -q '^lower_case_table_names' "$CNF" || sed -i '/^\[mariadbd\]/a innodb_file_per_table=1\nlower_case_table_names=0' "$CNF"
systemctl enable mariadb >/dev/null 2>&1; systemctl restart mariadb
DBPASS="$(openssl rand -hex 16)"
mysql -e "DROP DATABASE IF EXISTS librenms; DROP DATABASE IF EXISTS librenms_phpunit_78hunjuybybh;
 CREATE DATABASE librenms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
 CREATE USER IF NOT EXISTS 'librenms'@'localhost' IDENTIFIED BY '$DBPASS';
 ALTER USER 'librenms'@'localhost' IDENTIFIED BY '$DBPASS';
 GRANT ALL PRIVILEGES ON *.* TO 'librenms'@'localhost'; "
# (all privileges because LibreNMS' own phpunit would want extra DBs; this is a throw-away VM)

# .env (composer's postInstall creates it with an APP_KEY)
cd /opt/librenms
[ -f .env ] || { cp .env.example .env; as_ln "php artisan key:generate --force"; }
sed -i '/^INSTALL=/d;/^LIBRENMS_USER=/d;/^DB_\(HOST\|DATABASE\|USERNAME\|PASSWORD\|SOCKET\|PORT\)=/d;/^APP_ENV=/d;/^APP_DEBUG=/d;/^APP_URL=/d' .env
cat >> .env <<ENV
LIBRENMS_USER=$LN
APP_ENV=production
APP_DEBUG=false
APP_URL=http://$(hostname -I | awk '{print $1}')
DB_HOST=localhost
DB_DATABASE=librenms
DB_USERNAME=librenms
DB_PASSWORD=$DBPASS
ENV
chown "$LN:$LN" .env; chmod 640 .env

# php-fpm pool + nginx
cp -n /etc/php/8.4/fpm/pool.d/www.conf /etc/php/8.4/fpm/pool.d/librenms.conf
sed -i 's/^\[www\]/[librenms]/;s/^user = .*/user = '$LN'/;s/^group = .*/group = '$LN'/;s#^listen = .*#listen = /run/php-fpm-librenms.sock#' /etc/php/8.4/fpm/pool.d/librenms.conf
rm -f /etc/php/8.4/fpm/pool.d/www.conf /etc/nginx/sites-enabled/default /etc/nginx/sites-available/default
cat > /etc/nginx/conf.d/librenms.conf <<'NGINX'
server {
 listen      80 default_server;
 server_name _;
 root        /opt/librenms/html;
 index       index.php;
 charset utf-8;
 gzip on;
 gzip_types text/css application/javascript text/javascript application/x-javascript application/json image/svg+xml text/plain text/xsd text/xsl text/xml image/x-icon;
 location / {
  try_files $uri $uri/ /index.php?$query_string;
 }
 location ~ [^/]\.php(/|$) {
  fastcgi_pass unix:/run/php-fpm-librenms.sock;
  fastcgi_split_path_info ^(.+\.php)(/.+)$;
  include fastcgi.conf;
 }
 location ~ /\.(?!well-known).* {
  deny all;
 }
}
NGINX
systemctl enable nginx php8.4-fpm >/dev/null 2>&1
systemctl restart php8.4-fpm; systemctl restart nginx

# DB schema + seed, admin user for the E2E
as_ln "php artisan migrate --seed --force --no-interaction" | tail -3
ln -sf /opt/librenms/lnms /usr/bin/lnms
cp /opt/librenms/misc/lnms-completion.bash /etc/bash_completion.d/ 2>/dev/null || true
if [ ! -f /root/.wm-e2e.env ]; then
  ( umask 077
    printf 'WM_E2E_USER=wm-e2e\nWM_E2E_PASS=%s\n' "$(openssl rand -hex 16)" > /root/.wm-e2e.env )
fi
chmod 600 /root/.wm-e2e.env
set -a; . /root/.wm-e2e.env; set +a
as_ln "./lnms user:add --no-interaction -p $WM_E2E_PASS -r admin -e wm-e2e@example.invalid $WM_E2E_USER" 2>&1 | tail -2 || true

# scheduler, cron, logrotate
sed -E "s/^(([^ ]+ +){5})librenms( +)/\1$LN\3/" /opt/librenms/dist/librenms.cron > /etc/cron.d/librenms; chmod 644 /etc/cron.d/librenms
cp /opt/librenms/dist/librenms-scheduler.timer /etc/systemd/system/
sed "s/^User=.*/User=$LN/;s/^Group=.*/Group=$LN/" /opt/librenms/dist/librenms-scheduler.service > /etc/systemd/system/librenms-scheduler.service
systemctl daemon-reload; systemctl enable --now librenms-scheduler.timer >/dev/null 2>&1
cp /opt/librenms/misc/librenms.logrotate /etc/logrotate.d/librenms; chmod 644 /etc/logrotate.d/librenms
as_ln "./lnms --version" || true
echo PROVISION-DONE
REMOTE
