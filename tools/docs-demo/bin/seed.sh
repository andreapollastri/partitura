#!/usr/bin/env bash
# The database and the runtime records of Fernway: tables and rows, then a weekend of traffic through
# the app's own routes (logs, mail, messages, failures, dumps), then the anonymization map.
#
#   tools/docs-demo/bin/seed.sh <target-dir> [port]     (port: a free one for a temporary server, 8849)
#
# Run after history.py. The traffic needs every class of the app, also those still on unmerged
# branches (the waitlist of US-006), the way Sam ran it on his machine: the full source is copied over
# the working tree for the run and the checked-out branch is put back afterwards (.partitura/ kept).
set -euo pipefail
KIT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TARGET="$(cd "${1:?usage: seed.sh <target-dir> [port]}" && pwd -P)"
PORT="${2:-8849}"
APP="$TARGET/fernway"
export DEMO_SHIFT_DAYS="$(cat "$TARGET/work/demo-shift")"

if lsof -nP -iTCP:"$PORT" -sTCP:LISTEN >/dev/null 2>&1; then
  echo "Port $PORT is taken: pass a free one." >&2; exit 2
fi

rm -rf "${TARGET:?}/state-seed" && cp -R "$APP/.partitura" "$TARGET/state-seed"
rsync -a "$TARGET/work/source/src" "$TARGET/work/source/templates" "$TARGET/work/source/config" "$APP/"

rm -rf "${APP:?}/var" "${TARGET:?}/work/cache"
mkdir -p "$APP/var/log"
DEMO_NOW="$(python3 -c "from datetime import datetime,timedelta;print((datetime.fromisoformat('2026-10-09T07:00:00+00:00')+timedelta(days=$DEMO_SHIFT_DAYS)).isoformat())")" \
  DEMO_KIT=1 "$KIT/bin/fw" "$TARGET" fernway:demo-seed

# null:// sends nothing and says it did: the mail is kept by Partitura all the same.
DEMO_KIT=1 MAILER_DSN=null://null "$KIT/bin/serve.sh" "$TARGET" "$PORT" dev >/dev/null
trap '"$KIT/bin/stop.sh" "$TARGET" "$PORT"' EXIT
python3 "$KIT/bin/traffic.py" "$TARGET" "$PORT"
"$KIT/bin/stop.sh" "$TARGET" "$PORT"
trap - EXIT

# Back to the branch Sam has checked out, with the backlog as the story left it.
cd "$APP"
git checkout -q -f -- .
git clean -q -fd -- src templates config tests
rsync -a --delete "$TARGET/state-seed/" "$APP/.partitura/"
rm -rf "${TARGET:?}/state-seed" "${APP:?}/var/cache"

python3 "$KIT/bin/retime.py" "$TARGET"
python3 "$KIT/bin/anonymization.py" "$TARGET"
echo "seeded: $(wc -l < "$APP/var/log/dev.log") log lines"
