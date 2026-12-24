#!/usr/bin/env bash
# Run only in isolated WordPress Playground; this never sends mail.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BLUEPRINT="$(mktemp)"
trap 'rm -f "$BLUEPRINT"' EXIT
python3 "$ROOT/tests/build-blueprint.py" "$BLUEPRINT"
rm -f "$ROOT/tests/.integration-result"
"${WP_PLAYGROUND_CLI:-wp-playground-cli}" run-blueprint --wp=7.2 --php=8.3 --mount="$ROOT:/wordpress/wp-content/plugins/inquiry-monitor" --blueprint="$BLUEPRINT"
cat "$ROOT/tests/.integration-result"
test "$(head -c 5 "$ROOT/tests/.integration-result")" = 'PASS:'
