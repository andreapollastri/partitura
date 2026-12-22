#!/usr/bin/env bash
# Replaces the lines of Fernway's .env.local that start with a prefix: env-local.sh <target-dir> <PREFIX_> NAME=value …
set -euo pipefail
FILE="$(cd "$1" && pwd -P)/fernway/.env.local"; PREFIX="$2"; shift 2
touch "$FILE"
{ grep -v "^$PREFIX" "$FILE" || true; printf '%s\n' "$@"; } > "$FILE.new"
mv "$FILE.new" "$FILE"
