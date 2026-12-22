#!/usr/bin/env bash
# Puts Fernway back where a turn of the Agent page found it: agent-reset.sh <target-dir> [--save]
#
# The turn of the demo is real — US-015 gets its answer and its plan — so the Board would read
# 2 TODO and 3 PLANNED for every picture taken after it. `--save` keeps .partitura/ as it is now
# (bin/agent.sh does, at the end of the build); without it, that copy is put back: the chats, the
# accounts, and what the turn wrote are gone, and .gitignore loses the line the chat added.
set -euo pipefail
TARGET="$(cd "${1:?usage: agent-reset.sh <target-dir> [--save]}" && pwd -P)"
APP="$TARGET/fernway"
STATE="$TARGET/state-agent"

if [ "${2:-}" = "--save" ]; then
  mkdir -p "$STATE"
  rsync -a --delete "$APP/.partitura/" "$STATE/"
  cp "$APP/.gitignore" "$TARGET/state-gitignore"
  exit 0
fi

[ -d "$STATE" ] || { echo "No saved state: run bin/agent.sh $TARGET first." >&2; exit 2; }
# A runner still waiting for the next message of a chat is let go first: the ones of this app only.
for pid in $(pgrep -f 'bin/console partitura:agent-' || true); do
  if lsof -a -p "$pid" -d cwd -Fn 2>/dev/null | grep -qxF "n$APP"; then kill "$pid" 2>/dev/null || true; fi
done
rsync -a --delete "$STATE/" "$APP/.partitura/"
cp "$TARGET/state-gitignore" "$APP/.gitignore"
