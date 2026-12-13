#!/usr/bin/env bash
# Scan the project for things that must never be published:
# Twilio IDs, keys, private keys, real-looking phone numbers, emails, IPs, non-example domains,
# home/root paths, and any extra private terms you list in a local file.
#
# Usage:  bash tools/scrub_check.sh [path]          (default: the project folder)
#         SCRUB_TERMS_FILE=~/private_terms.txt bash tools/scrub_check.sh
# The terms file (one word or phrase per line, # comments allowed) stays OUTSIDE the repo.
# Exit code 0 = clean, 1 = hits found. Writes a timestamped TXT report next to the terms file
# or in /tmp, and prints only its path and the verdict.
#
# Public hosts that are meant to appear in the project (the live demo). Override with
# SCRUB_ALLOW_PUBLIC="host1 host2" (space separated). Forks should set their own.
set -uo pipefail
ALLOW_PUBLIC="${SCRUB_ALLOW_PUBLIC:-tilty3d.askzaz.com}"
ROOT="${1:-$(cd "$(dirname "$0")/.." && pwd)}"
TS="$(date +%Y%m%d_%H%M%S)"
OUTDIR="${SCRUB_REPORT_DIR:-/tmp}"
REPORT="$OUTDIR/SCRUB_CHECK_$TS.txt"
HITS=0

files() {
  cd "$ROOT" && find . -type f \
    ! -path './.git/*' ! -path './data/*' \
    ! -name '*.png' ! -name '*.jpg' ! -name '*.jpeg' ! -name '*.gif' ! -name '*.ico' ! -name '*.webp' \
    -print | sort
}

check() { # name, extended regex, optional allow-regex
  local name="$1" re="$2" allow="${3:-}" out
  out="$(cd "$ROOT" && files | xargs -d '\n' grep -nIoE -- "$re" 2>/dev/null || true)"
  if [ -n "$allow" ] && [ -n "$out" ]; then out="$(printf '%s\n' "$out" | grep -vE -- "$allow" || true)"; fi
  # This script's own pattern text is not a finding.
  if [ -n "$out" ]; then out="$(printf '%s\n' "$out" | grep -v '^\./tools/scrub_check\.sh:' || true)"; fi
  local n=0; [ -n "$out" ] && n="$(printf '%s\n' "$out" | wc -l)"
  printf '%-22s %s\n' "$name" "$n" >> "$REPORT"
  if [ "$n" -gt 0 ]; then printf '%s\n' "$out" | sed 's/^/    /' >> "$REPORT"; HITS=$((HITS + n)); fi
}

{
  echo "SCRUB CHECK $TS"
  echo "ROOT=$ROOT"
  echo "FILES_SCANNED=$(files | wc -l)"
  echo
} > "$REPORT"

check "twilio_sid"   '\b(AC|SK|SM|MM|RE|CA|PN|MG|CF|AP|AD|IS)[0-9a-f]{32}\b'
check "hex_token"    '\b[0-9a-f]{32,}\b'
check "api_key"      '(sk-[A-Za-z0-9_-]{20,}|\bre_[A-Za-z0-9_]{16,}|AIza[0-9A-Za-z_-]{30,}|gh[pousr]_[A-Za-z0-9]{20,}|xox[abprs]-[A-Za-z0-9-]+|AKIA[0-9A-Z]{16})'
check "private_key"  '-----BEGIN [A-Z ]*PRIVATE KEY-----'
check "password_hash" '\$2[aby]\$[0-9]{2}\$[./A-Za-z0-9]{53}|\$argon2id?\$[^ "]+'
# Phone numbers: anything that is not a reserved fictional 555-01xx number.
check "phone"        '(\+?1[ .-]?)?\(?\b[2-9][0-9]{2}\)?[ .-]?[2-9][0-9]{2}[ .-]?[0-9]{4}\b' '555[ .)-]*01[0-9]{2}|:\+?1?555'
check "email"        '[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}' '@example\.(com|org|net)|\.invalid|\.test'
check "ipv4"         '\b([0-9]{1,3}\.){3}[0-9]{1,3}\b' '127\.0\.0\.1|0\.0\.0\.0'
check "domain"       '\b[a-z0-9-]+(\.[a-z0-9-]+)*\.(com|net|org|io|co|app|dev|us|info|biz|me|site|ai)\b' '(^|[/@.:])(tilty3d\.askzaz\.com|example\.(com|org|net)|twilio\.com|api\.twilio\.com|www\.twilio\.com|php\.net|www\.php\.net|letsencrypt\.org|certbot\.eff\.org|github\.com|choosealicense\.com|opensource\.org|www\.w3\.org)\b'
check "home_or_root" '(/root/|/home/[a-z0-9_-]+/|/Users/[A-Za-z0-9_-]+/)'

# Files where your own name is expected (the copyright line). Space-separated, relative paths.
ALLOW_FILES="${SCRUB_ALLOW_FILES:-./LICENSE}"
if [ -n "${SCRUB_TERMS_FILE:-}" ] && [ -f "$SCRUB_TERMS_FILE" ]; then
  echo "PRIVATE_TERMS_SKIPPED_FILES=$ALLOW_FILES (intentional, e.g. copyright holder)" >> "$REPORT"
  n_terms=0
  while IFS= read -r term || [ -n "$term" ]; do
    term="${term%%#*}"; term="$(printf '%s' "$term" | sed 's/[[:space:]]*$//')"
    [ -z "$term" ] && continue
    n_terms=$((n_terms + 1))
    out="$(cd "$ROOT" && files | grep -vxF -f <(tr ' ' '\n' <<< "$ALLOW_FILES") | grep -vxF './tools/scrub_check.sh' | xargs -d '\n' grep -nIiF -- "$term" 2>/dev/null || true)"
    if [ -n "$out" ]; then # ignore lines whose only match sits inside an allowed public host
      for pub in $ALLOW_PUBLIC; do out="$(printf '%s\n' "$out" | sed "s/$(printf '%s' "$pub" | sed 's/[.[\*^$/]/\\&/g')//Ig" | grep -iF -- "$term" || true)"; done
    fi
    if [ -n "$out" ]; then
      c="$(printf '%s\n' "$out" | wc -l)"; HITS=$((HITS + c))
      echo "private_term #$n_terms  $c" >> "$REPORT"
      printf '%s\n' "$out" | sed 's/^/    /' >> "$REPORT"
    fi
  done < "$SCRUB_TERMS_FILE"
  echo "PRIVATE_TERMS_CHECKED=$n_terms (terms are not printed)" >> "$REPORT"
else
  echo "PRIVATE_TERMS_CHECKED=0 (set SCRUB_TERMS_FILE to add your own names, domains and paths)" >> "$REPORT"
fi

echo >> "$REPORT"
echo "TOTAL_HITS=$HITS" >> "$REPORT"
if [ "$HITS" -eq 0 ]; then echo "STATUS=PASS" >> "$REPORT"; else echo "STATUS=FAIL" >> "$REPORT"; fi
sha256sum "$REPORT" | awk '{print "REPORT_SHA256=" $1}' >> "$REPORT"
echo "$REPORT"
[ "$HITS" -eq 0 ] && echo "PASS" || { echo "FAIL ($HITS hits)"; exit 1; }
