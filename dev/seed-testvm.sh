#!/usr/bin/env bash
# Seed the E2E fixtures (device, port, RRDs, icon, fixture map) on the test VM. Usage: dev/seed-testvm.sh [host]
set -euo pipefail
HOST="${1:-${WM_VM_HOST:?set WM_VM_HOST or pass the host as argument}}"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SSH_OPTS=(-o BatchMode=yes -o ConnectTimeout=10)
rsync -az -e "ssh ${SSH_OPTS[*]}" "$HERE/seed/" "root@${HOST}:/root/wm-seed/"
ssh "${SSH_OPTS[@]}" "root@${HOST}" 'bash /root/wm-seed/seed.sh'
