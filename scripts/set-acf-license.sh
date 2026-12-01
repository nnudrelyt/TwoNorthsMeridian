#!/bin/bash
# Saves the ACF Pro license key from your clipboard into
# wp-content/mu-plugins/_secrets.php (define ACF_PRO_LICENSE) on the
# Two Norths Meridian server, without printing it anywhere. ACF Pro reads the
# constant and activates the license itself.
# Usage: copy the key in your ACF account, then run: scripts/set-acf-license.sh
set -euo pipefail
KEY=$(pbpaste | tr -d '[:space:]')
if [[ ! $KEY =~ ^[A-Za-z0-9=+/_-]{20,}$ ]]; then
  echo "Clipboard doesn't look like an ACF license key. Copy it and run again." >&2
  exit 1
fi
printf '%s' "$KEY" | ssh -i "$HOME/.ssh/tnm_cloudways" -o IdentitiesOnly=yes master_chfuxjrfzz@157.245.14.148 \
  'cd applications/herewnrnpe/public_html/wp-content/mu-plugins && php -r '"'"'
$k = trim(file_get_contents("php://stdin"));
$f = "_secrets.php";
$s = file_get_contents($f);
$s = preg_replace("/^.*ACF_PRO_LICENSE.*\R?/m", "", $s);
$s = rtrim($s) . "\n" . "defined(\"ACF_PRO_LICENSE\") || define(\"ACF_PRO_LICENSE\", " . var_export($k, true) . ");\n";
file_put_contents($f, $s);
echo "Saved ACF Pro license (" . strlen($k) . " characters) in _secrets.php.\n";
'"'"' && php -l _secrets.php >/dev/null && echo "_secrets.php syntax OK."'
printf '' | pbcopy   # clear the clipboard
echo "Clipboard cleared."
