#!/usr/bin/env bash
# Run only in WordPress Playground, never against a live WordPress installation.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BLUEPRINT="$(mktemp)"
trap 'rm -f "$BLUEPRINT"' EXIT
python3 - "$ROOT/tests/integration.php" "$BLUEPRINT" <<'PY'
import json, sys
script=open(sys.argv[1]).read().replace('<?php','<?php\ndefine("HG_LH_TEST_SANDBOX",true);',1)
json.dump({'preferredVersions':{'php':'8.3','wp':'7.2'},'steps':[{'step':'runPHP','code':script}]},open(sys.argv[2],'w'))
PY
rm -f "$ROOT/tests/.integration-result"
"${WP_PLAYGROUND_CLI:-wp-playground-cli}" run-blueprint --site-url=https://example.com --wp=7.2 --php=8.3 --mount="$ROOT:/wordpress/wp-content/plugins/link-health-manager" --blueprint="$BLUEPRINT"
cat "$ROOT/tests/.integration-result"
test "$(head -c 5 "$ROOT/tests/.integration-result")" = 'PASS:'
