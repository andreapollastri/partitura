#!/usr/bin/env bash
# The Agent page of Fernway (/partitura/agent): the stand-in agents of the demo, and the state a turn
# starts from.
#
#   tools/docs-demo/bin/agent.sh <target-dir>
#
# The agents are bin/fernway-agent: Claude Code signed in as Sam, Cursor installed and not signed in,
# Codex not installed — whatever this machine has.
set -euo pipefail
KIT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TARGET="$(cd "${1:?usage: agent.sh <target-dir>}" && pwd -P)"
AGENTS="$TARGET/work/agents"

# The command lines the page looks for. `pace` is how fast the stand-in types: 1 as recorded.
mkdir -p "$AGENTS"
for agent in claude:claude cursor-agent:cursor; do
  printf '#!/bin/sh\nDEMO_AGENT_PACE="$(cat "$(dirname "$0")/pace" 2>/dev/null || echo 1)" exec php %s %s "$@"\n' "'$KIT/bin/fernway-agent'" "${agent#*:}" > "$AGENTS/${agent%%:*}"
  chmod +x "$AGENTS/${agent%%:*}"
done
echo 1 > "$AGENTS/pace"

# codex: a path with nothing at its end, so that it is "not installed" also where it is.
"$KIT/bin/env-local.sh" "$TARGET" PARTITURA_AGENT_ \
  "PARTITURA_AGENT_CLAUDE_BIN=$AGENTS/claude" "PARTITURA_AGENT_CURSOR_BIN=$AGENTS/cursor-agent" "PARTITURA_AGENT_CODEX_BIN=$AGENTS/codex"

"$KIT/bin/agent-reset.sh" "$TARGET" --save
echo "agent: Claude Code (stand-in, signed in), Cursor (not signed in), Codex (not installed)"
