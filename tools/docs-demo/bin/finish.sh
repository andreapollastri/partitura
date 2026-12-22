#!/usr/bin/env bash
# The last touches of the Fernway demo: the dashboard users, the API token, the scanner's address, the
# static security scan, and the time of the files.
#
#   tools/docs-demo/bin/finish.sh <target-dir> [hackly-port]   (hackly-port: where hackly-stub.php will answer, 8863)
set -euo pipefail
KIT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TARGET="$(cd "${1:?usage: finish.sh <target-dir>}" && pwd -P)"
HACKLY_PORT="${2:-8863}"
APP="$TARGET/fernway"
SHIFT="$(cat "$TARGET/work/demo-shift")"
at() { python3 -c "from datetime import datetime,timedelta;print((datetime.fromisoformat('$1')+timedelta(days=$SHIFT)).isoformat())"; }
fw() { local when; when="$(at "$1")"; shift; DEMO_NOW="$when" "$KIT/bin/fw" "$TARGET" "$@"; }

# The team on the dashboard of the shared staging host: one person per role.
fw 2026-10-05T11:20:00+00:00 partitura:dashboard-user add maya --role=admin --password=fernway-demo-maya >/dev/null
fw 2026-10-05T11:22:00+00:00 partitura:dashboard-user add luca --role=dev --password=fernway-demo-luca >/dev/null
fw 2026-10-05T11:23:00+00:00 partitura:dashboard-user add sam --role=dev --password=fernway-demo-sam >/dev/null
fw 2026-10-05T11:25:00+00:00 partitura:dashboard-user add priya --role=pm --password=fernway-demo-priya >/dev/null
fw 2026-10-05T11:31:00+00:00 partitura:dashboard-user add erin --role=ext --password=fernway-demo-erin >/dev/null
fw 2026-10-05T11:40:00+00:00 partitura:api-token generate >/dev/null
DEMO_KIT=1 DEMO_SHIFT_DAYS="$SHIFT" "$KIT/bin/fw" "$TARGET" fernway:demo-team

# The MCP servers the agents reach: Partitura's own, the tracker, the error tracker, and the docs of the
# libraries — written to the agents of the team.
for preset in partitura linear sentry context7; do
  fw 2026-10-05T11:05:00+00:00 partitura:mcp-add --preset="$preset" --agent=claude --agent=cursor --agent=vscode >/dev/null
done

# Hackly, the scanner settings-set associated on 5 October: php/hackly-stub.php answers its API here.
"$KIT/bin/env-local.sh" "$TARGET" PARTITURA_HACKLY_ \
  "PARTITURA_HACKLY_URL=http://127.0.0.1:$HACKLY_PORT" "PARTITURA_HACKLY_TOKEN=hk_demo_fernway_not_a_real_token"

# The static security scan of Friday, on the branch Sam has checked out: one finding, in the work of US-008.
fw 2026-10-09T17:20:00+00:00 partitura:checkpoint-scan >/dev/null || true

# Nightly self-updates on, and last night's run to the version of the repository. The dashboard server
# runs on the real clock, so the run is stamped last night, whatever week the story is built in.
"$KIT/bin/fw" "$TARGET" partitura:self-update auto --on >/dev/null
NIGHTLY="$("$KIT/bin/fw" "$TARGET" partitura:self-update status 2>/dev/null | python3 -c 'import json,sys; print(json.load(sys.stdin)["data"].get("nightly_at") or "04:31")')"
python3 - "$APP/.partitura" "$(python3 "$KIT/bin/lock.py" --version)" "$NIGHTLY" <<'PY'
import json, sys
from datetime import datetime, timedelta, timezone
folder, version, nightly = sys.argv[1:]
major, minor, patch = (int(x) for x in version.split("."))
previous = f"{major}.{minor}.{patch - 1}" if patch else f"{major}.{minor - 1}.0" if minor else f"{version}-RC2"
now = datetime.now(timezone.utc)
night_hour, night_minute = (int(x) for x in nightly.split(":"))
night = now.replace(hour=night_hour, minute=night_minute, second=2, microsecond=0)
if night > now:
    night -= timedelta(days=1)
iso = lambda d: d.strftime("%Y-%m-%dT%H:%M:%S+00:00")
message = f"Partitura {previous} → {version}; runtime, skills, and the files of Mate refreshed."
state = {"auto": True, "status": "done", "current": version, "latest": version, "target": None, "major": None, "update_available": False,
         "checked_at": iso(night), "check_error": None, "started_at": iso(night), "finished_at": iso(night + timedelta(seconds=98)),
         "previous": previous, "message": message, "forced": False, "trigger": "nightly", "lock_changed": False, "constraint": f"^{major}.0"}
open(f"{folder}/self-update.json", "w").write(json.dumps(state, indent=4) + "\n")
log = [f"=== {iso(night)} · nightly · from {previous}",
       "$ composer update andreapollastri/partitura --with-dependencies",
       "Lock file operations: 0 installs, 1 update, 0 removals",
       # As Composer writes it to a terminal: the package in green, the versions in yellow.
       f"  - Upgrading \x1b[32mandreapollastri/partitura\x1b[39m (\x1b[33mv{previous}\x1b[39m => \x1b[33mv{version}\x1b[39m)",
       "$ php bin/console partitura:update",
       "Partitura runtime refreshed; the skills and the instructions of Mate are up to date.",
       f"--- done: {message}"]
open(f"{folder}/self-update.log", "w").write("\n".join(log) + "\n")
PY

# The dependencies checked against OSV.dev on Sunday night (needs the network; skipped offline).
fw 2026-10-11T23:19:00+00:00 partitura:vendor-audit >/dev/null 2>&1 || echo "vendor-audit skipped (offline?)"

# Files the File manager lists keep the day they arrived, not the minute of the build.
stamp() { python3 -c "from datetime import datetime,timedelta;print((datetime.fromisoformat('$1')+timedelta(days=$SHIFT)).strftime('%Y%m%d%H%M'))"; }
find "$APP/.partitura/design-systems" -exec touch -t "$(stamp 2026-09-07T08:45)" {} +
find "$APP/.partitura/brand" "$APP/.partitura/client-materials" "$APP/.partitura/legacy" -exec touch -t "$(stamp 2026-09-07T08:48)" {} +


# choices.yaml is stamped with PHP's own clock: put it back on the morning of the inception.
python3 - "$APP/.partitura/choices.yaml" "$(at 2026-09-07T11:15:00+00:00)" <<'PY'
import re, sys
path, when = sys.argv[1], sys.argv[2]
text = open(path).read()
open(path, "w").write(re.sub(r"(?m)^updated_at: .*$", f"updated_at: '{when}'", text))
PY

# The log was last written on Sunday evening.
touch -t "$(stamp 2026-10-11T20:28)" "$APP/var/log/dev.log"
echo "finished: users maya (admin), luca and sam (dev), priya (pm), erin (ext); passwords fernway-demo-<name>"
