#!/usr/bin/env bash
#
# Clears PHP-FPM's OPcache after the release symlink has been switched.
#
#   bash deploy/reset-opcache.sh <app-path> <site-url> [delay-seconds]
#
# Why: OPcache keys scripts by the path the web server asks for (<app-path>/public/index.php,
# opcache.revalidate_path=0), while __DIR__ inside a compiled script is the resolved release
# directory. A worker that recompiles index.php while its realpath cache still points at the old
# release bakes the old directory in, and the timestamp check never fixes it: the file under the
# symlink no longer changes. The old release then keeps serving pages (with its own asset hashes)
# until PHP restarts. So wait until every worker's realpath cache has expired
# (realpath_cache_ttl, 120 s on the host) and only then clear the shared OPcache.
#
# opcache_reset() only works inside the FPM pool, not from the CLI, so the script places a
# one-off, randomly named file in the public directory, requests it over HTTP and removes it.
set -euo pipefail

APP_PATH="${1:?app path required}"
SITE_URL="${2:?site url required}"
DELAY="${3:-125}"

APP_PATH="${APP_PATH%/}"
SITE_URL="${SITE_URL%/}"

log() { printf '[opcache] %s\n' "$*"; }

[[ "$DELAY" =~ ^[0-9]+$ ]] || { log "Invalid delay: $DELAY"; exit 1; }
[[ -d "$APP_PATH/public" ]] || { log "Public directory not found: $APP_PATH/public"; exit 1; }

log "Waiting ${DELAY}s for PHP realpath caches to expire."
sleep "$DELAY"

token="$(head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n')"
name="opcache-reset-${token}.php"
file="$APP_PATH/public/$name"
trap 'rm -f "$file"' EXIT

cat > "$file" <<'PHP'
<?php
header('Content-Type: text/plain');
header('Cache-Control: no-store');
echo function_exists('opcache_reset') && opcache_reset() ? 'reset' : 'unavailable', "\n";
PHP

result="$(curl --silent --show-error --max-time 20 "$SITE_URL/$name" || true)"
case "$result" in
    reset) log "OPcache cleared." ;;
    unavailable) log "WARNING: opcache_reset() is not available; old code may serve until PHP restarts." ;;
    *) log "WARNING: unexpected response from the reset script: ${result:0:200}" ;;
esac
