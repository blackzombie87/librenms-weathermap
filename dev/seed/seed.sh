#!/usr/bin/env bash
# Seeds the E2E fixtures ON THE VM (run as root; copied and invoked by dev/seed-testvm.sh):
#  fake ping-only device + one port (DB row), port RRD at the exact LibreNMS path, a plain RRD, an overlay icon,
#  and the fixture map in storage/app/weathermap/configs/. Idempotent; re-running refreshes the RRD data.
set -euo pipefail
HOST_NAME=wm-router1.test
LNMS_DIR=/opt/librenms
HERE="$(cd "$(dirname "$0")" && pwd)"
as_ln() { su - lnms -s /bin/bash -c "cd $LNMS_DIR && $*"; }

grep -q " $HOST_NAME" /etc/hosts || echo "127.0.0.2 $HOST_NAME" >> /etc/hosts
if [ -z "$(mysql -N librenms -e "select device_id from devices where hostname='$HOST_NAME'")" ]; then
  as_ln "./lnms device:add --ping-only --force $HOST_NAME" >/dev/null
fi
DEV_ID=$(mysql -N librenms -e "select device_id from devices where hostname='$HOST_NAME'")
mysql librenms -e "insert into ports (device_id, ifIndex, ifName, ifDescr, ifAlias, ifSpeed, ifOperStatus, ifAdminStatus, ifType, ifPhysAddress)
  select $DEV_ID, 1, 'eth0', 'eth0', 'wm-e2e uplink', 100000000, 'up', 'up', 'ethernetCsmacd', '' from dual
  where not exists (select 1 from ports where device_id=$DEV_ID and ifIndex=1)"
PORT_ID=$(mysql -N librenms -e "select port_id from ports where device_id=$DEV_ID and ifIndex=1")

RRD_DIR=$(as_ln "./lnms config:get rrd_dir")
D="$RRD_DIR/$HOST_NAME"
as_ln "mkdir -p $D"
NOW=$(date +%s)
START=$(( (NOW - 6000) / 300 * 300 ))

make_rrd() {  # file; ~20 updates 300 s apart, the last one at or just before now
  as_ln "rm -f $1 && rrdtool create $1 --start $START --step 300 \
    DS:INOCTETS:COUNTER:600:0:12500000000 DS:OUTOCTETS:COUNTER:600:0:12500000000 \
    RRA:AVERAGE:0.5:1:2016 RRA:AVERAGE:0.5:6:1440 RRA:MAX:0.5:1:2016"
  local in=0 out=0 t=$START upd=""
  while [ $((t + 300)) -le "$NOW" ]; do
    t=$((t + 300))
    in=$((in + 500000000 + (t / 300 % 7) * 40000000))      # roughly 13-18 Mbit/s
    out=$((out + 250000000 + (t / 300 % 5) * 30000000))    # roughly 7-10 Mbit/s
    upd="$upd $t:$in:$out"
  done
  # a final point at "now" so the read window (last 800 s) is populated
  in=$((in + 10000000)); out=$((out + 5000000)); upd="$upd $NOW:$in:$out"
  as_ln "rrdtool update $1 $upd"
}
make_rrd "$D/port-id$PORT_ID.rrd"
make_rrd "$D/wm-plain.rrd"

S=$LNMS_DIR/storage/app/weathermap
as_ln "mkdir -p $S/configs $S/output $S/history $S/images/objects $S/images/backgrounds"
as_ln "php -r '\$i=imagecreatetruecolor(48,48);imagefill(\$i,0,0,imagecolorallocate(\$i,40,90,200));imagefilledellipse(\$i,24,24,30,30,imagecolorallocate(\$i,250,250,250));imagepng(\$i,\"$S/images/objects/wm-e2e-icon.png\");'"

sed -e "s#@PORT_ID@#$PORT_ID#g" -e "s#@RRD_DIR@#$RRD_DIR#g" -e "s#@HOST@#$HOST_NAME#g" "$HERE/wm-e2e.conf" > "$S/configs/wm-e2e.conf"
chown lnms:lnms "$S/configs/wm-e2e.conf"
echo "seeded: device=$DEV_ID port=$PORT_ID rrd=$D/port-id$PORT_ID.rrd"
