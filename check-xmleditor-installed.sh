#!/usr/bin/env bash
#
# check-xmleditor-installed.sh
#
# Probes an OJS journal's REST API to determine whether the "xmlEditor"
# generic plugin is installed & enabled.
#
# The plugin registers its own API at:  api/v1/xmlEditor
# We ping the lightest route:           GET /api/v1/xmlEditor/journals
#
# How to read the result:
#   HTTP 200          -> plugin INSTALLED and ENABLED (and your token is valid)
#   HTTP 401 / 403    -> route EXISTS, so plugin IS installed; token/permission issue
#   HTTP 404          -> plugin NOT installed (or not enabled -> route not registered)
#
# Usage:
#   ./check-xmleditor-installed.sh -s https://your-site.org -j journalPath -t YOUR_TOKEN
#
#   or via environment variables:
#   OJS_SITE=https://your-site.org OJS_JOURNAL=journalPath OJS_TOKEN=xxx ./check-xmleditor-installed.sh
#
set -euo pipefail

# ----- defaults from environment (optional) -----
SITE="${OJS_SITE:-}"
JOURNAL="${OJS_JOURNAL:-}"
TOKEN="${OJS_TOKEN:-}"
INSECURE=""          # set to "-k" via -k flag to skip TLS verification
VERBOSE=0

usage() {
    cat <<'EOF'
Check whether the OJS "xmlEditor" plugin is installed on a journal.

Options:
  -s <url>       OJS site base URL, no trailing slash (e.g. https://journals.example.org)
  -j <path>      Journal path as it appears in the URL (e.g. "myjournal")
  -t <token>     OJS API token (sent as: Authorization: Bearer <token>)
  -k             Allow insecure TLS (skip certificate verification)
  -v             Verbose: also print full response headers and body
  -h             Show this help

Environment variables (used if the matching flag is omitted):
  OJS_SITE, OJS_JOURNAL, OJS_TOKEN

Example:
  ./check-xmleditor-installed.sh -s https://journals.example.org -j myjournal -t eyJ0eXAi...
EOF
}

while getopts ":s:j:t:kvh" opt; do
    case "$opt" in
        s) SITE="$OPTARG" ;;
        j) JOURNAL="$OPTARG" ;;
        t) TOKEN="$OPTARG" ;;
        k) INSECURE="-k" ;;
        v) VERBOSE=1 ;;
        h) usage; exit 0 ;;
        \?) echo "Unknown option: -$OPTARG" >&2; usage; exit 2 ;;
        :)  echo "Option -$OPTARG requires an argument." >&2; usage; exit 2 ;;
    esac
done

# ----- validate inputs -----
missing=0
[ -z "$SITE" ]    && { echo "ERROR: site URL is required (-s or OJS_SITE)"    >&2; missing=1; }
[ -z "$JOURNAL" ] && { echo "ERROR: journal path is required (-j or OJS_JOURNAL)" >&2; missing=1; }
[ -z "$TOKEN" ]   && { echo "ERROR: API token is required (-t or OJS_TOKEN)"  >&2; missing=1; }
[ "$missing" -eq 1 ] && { echo; usage; exit 2; }

# Normalise: strip any trailing slash from the site URL.
SITE="${SITE%/}"

URL="${SITE}/index.php/${JOURNAL}/api/v1/xmlEditor/journals"

echo "==> Probing: GET ${URL}"
echo "==> Auth:    Authorization: Bearer <token hidden>"
echo

# ----- make the request -----
# We capture body to a temp file and status code separately so we can
# interpret them independently. --max-time guards against hangs.
BODY_FILE="$(mktemp)"
trap 'rm -f "$BODY_FILE"' EXIT

HTTP_CODE="$(curl -sS $INSECURE \
    --connect-timeout 10 \
    --max-time 30 \
    -H "Authorization: Bearer ${TOKEN}" \
    -H "Accept: application/json" \
    -o "$BODY_FILE" \
    -w "%{http_code}" \
    "$URL" || echo "000")"

if [ "$VERBOSE" -eq 1 ]; then
    echo "----- response body -----"
    cat "$BODY_FILE"
    echo
    echo "-------------------------"
    echo
fi

echo "==> HTTP status: ${HTTP_CODE}"
echo

# ----- interpret -----
case "$HTTP_CODE" in
    200)
        echo "RESULT: ✅ INSTALLED & ENABLED"
        echo "The xmlEditor API responded successfully — the plugin is present, enabled,"
        echo "and your token is authorized."
        exit 0
        ;;
    401|403)
        echo "RESULT: ✅ INSTALLED (auth/permission issue)"
        echo "The xmlEditor route EXISTS (OJS only registers it when the plugin is loaded),"
        echo "so the plugin IS installed. The ${HTTP_CODE} means the token was rejected or the"
        echo "user lacks the required role (Manager/Sub-editor). Check the token / user roles."
        exit 0
        ;;
    404)
        echo "RESULT: ❌ NOT INSTALLED (or not enabled)"
        echo "The endpoint was not found. Either the plugin is not installed, or it is"
        echo "installed but disabled (the API route is only registered when enabled)."
        echo "Tip: confirm under Settings > Website > Plugins in OJS."
        exit 1
        ;;
    000)
        echo "RESULT: ⚠️  CONNECTION FAILED"
        echo "Could not reach the server (DNS, TLS, timeout, or wrong URL)."
        echo "Double-check the site URL. For a self-signed cert, retry with -k."
        exit 3
        ;;
    *)
        echo "RESULT: ⚠️  UNEXPECTED STATUS ${HTTP_CODE}"
        echo "Re-run with -v to see the full response body for details."
        exit 4
        ;;
esac
