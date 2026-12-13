#!/usr/bin/env bash
#
# Checks that the site really serves the live release's frontend after a switch.
#
#   bash deploy/smoke-check.sh <app-path> <site-url>
#
# /up only proves that some PHP code answers. After the c7e73db deploy it answered 200 while PHP
# still ran the previous release, whose pages referenced CSS the new release no longer had. This
# check reads the asset names from the live release's manifest (whatever release <app-path> points
# to, so it works after a rollback too) and requires that /login references them and that they are
# served with the right status and content type.
set -euo pipefail

APP_PATH="${1:?app path required}"
SITE_URL="${2:?site url required}"

APP_PATH="${APP_PATH%/}"
SITE_URL="${SITE_URL%/}"
MANIFEST="$APP_PATH/public/build/manifest.json"

log() { printf '[smoke] %s\n' "$*"; }
fail() { printf '[smoke] ERROR: %s\n' "$*" >&2; exit 1; }

[[ -f "$MANIFEST" ]] || fail "Manifest not found: $MANIFEST"

# Prints the built file of a manifest entry, or nothing.
asset() {
    php -r '$m = json_decode((string) file_get_contents($argv[1]), true); echo is_array($m) ? ($m[$argv[2]]["file"] ?? "") : "";' "$MANIFEST" "$1"
}

css="$(asset resources/css/app.css)"
js="$(asset resources/js/app.js)"
[[ -n "$css" ]] || fail "resources/css/app.css is missing from $MANIFEST"
[[ -n "$js" ]] || fail "resources/js/app.js is missing from $MANIFEST"

release="$(basename "$(readlink "$APP_PATH" 2>/dev/null || echo "$APP_PATH")")"
log "Release $release expects build/$css and build/$js."

page="$(curl --silent --show-error --max-time 20 --retry 3 --retry-delay 5 --retry-all-errors \
    --write-out '\n%{http_code}' "$SITE_URL/login")" || fail "GET /login failed."
status="${page##*$'\n'}"
html="${page%$'\n'*}"
[[ "$status" == 200 ]] || fail "GET /login answered $status, expected 200."

for file in "$css" "$js"; do
    if [[ "$html" != *"/build/$file"* ]]; then
        referenced="$(grep -o '/build/assets/[^"]*' <<<"$html" | sort -u | tr '\n' ' ')"
        fail "/login does not reference build/$file (it references: ${referenced:-nothing}). PHP may still serve an older release."
    fi
done
log "/login references the expected assets."

# Prints "<status> <content type>" for a URL.
probe() {
    curl --silent --output /dev/null --max-time 20 --retry 3 --retry-delay 5 --retry-all-errors \
        --write-out '%{http_code} %{content_type}' "$1" || true
}

check_asset() {
    local file="$1" pattern="$2" result code type
    result="$(probe "$SITE_URL/build/$file")"
    code="${result%% *}"
    type="${result#* }"
    [[ "$code" == 200 ]] || fail "build/$file answered ${code:-no response}, expected 200."
    [[ "${type,,}" =~ $pattern ]] || fail "build/$file is served as '$type', expected $3."
    log "build/$file: $code $type"
}

check_asset "$css" '^text/css' 'text/css'
check_asset "$js" '^(application|text)/(x-)?javascript' 'JavaScript'

log "Smoke check passed."
