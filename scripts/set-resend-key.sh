#!/bin/bash
# Saves the Resend API key from your clipboard into WP Mail SMTP on the
# Two Norths Meridian server, without printing it anywhere.
# Usage: copy the key (re_…) in Resend, then run: scripts/set-resend-key.sh
set -euo pipefail
KEY=$(pbpaste | tr -d '[:space:]')
if [[ ! $KEY =~ ^re_[A-Za-z0-9_]{20,}$ ]]; then
  echo "Clipboard doesn't hold a Resend key (should start with re_). Copy it and run again." >&2
  exit 1
fi
printf '%s' "$KEY" | ssh -i "$HOME/.ssh/tnm_cloudways" -o IdentitiesOnly=yes master_chfuxjrfzz@157.245.14.148 \
  'cd applications/herewnrnpe/public_html && wp eval '"'"'$k = trim(file_get_contents("php://stdin")); $o = get_option("wp_mail_smtp", []); $o["resend"]["api_key"] = $k; update_option("wp_mail_smtp", $o); echo "Saved Resend key (" . strlen($k) . " characters) in WP Mail SMTP.\n";'"'"''
printf '' | pbcopy   # clear the clipboard
echo "Clipboard cleared."
