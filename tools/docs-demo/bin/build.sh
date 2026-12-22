#!/usr/bin/env bash
# Rebuilds the Fernway demo from nothing: build.sh [target-dir]
# (default: $TMPDIR/fernway-demo — never inside the repository). About two minutes.
set -euo pipefail
KIT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TARGET="${1:-${TMPDIR:-/tmp}/fernway-demo}"
mkdir -p "$TARGET"
"$KIT/bin/stop.sh" "$TARGET"
"$KIT/bin/setup-app.sh" "$TARGET"
# Mate, the skills, and the runtime files of Partitura: what the first commit of the team holds.
"$KIT/bin/fw" "$TARGET" partitura:install --skip-composer >/dev/null
python3 "$KIT/bin/history.py" "$TARGET"
"$KIT/bin/seed.sh" "$TARGET"
"$KIT/bin/finish.sh" "$TARGET"
"$KIT/bin/agent.sh" "$TARGET"
echo "built: $TARGET — next: bin/serve-all.sh $TARGET, then node shots.mjs shots.json <out> --login=maya:fernway-demo-maya, node agent.mjs <out> --demo=$TARGET"
