#!/usr/bin/env bash
# Stops the servers serve.sh / serve-all.sh started for <target-dir> (and only those): stop.sh <target-dir> [port]
set -euo pipefail
TARGET="$(cd "${1:?usage: stop.sh <target-dir> [port]}" && pwd -P)"
for pid in "$TARGET"/serve-${2:-*}.pid; do
  [ -e "$pid" ] || continue
  # The workers of php -S are its children, and outlive it.
  pkill -P "$(cat "$pid")" 2>/dev/null || true
  kill "$(cat "$pid")" 2>/dev/null || true
  rm -f "$pid"
done
