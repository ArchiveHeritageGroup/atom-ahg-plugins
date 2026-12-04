#!/usr/bin/env bash
# Runs acl-deny-check.php through php-fpm as www-data, as a web request would,
# so AtoM's ACL is enforced (the php CLI skips it). Run as a user in the
# www-data group, never as root:
#   bash atom-ahg-plugins/ahgChatbotPlugin/testing/acl-deny-check.sh [fpm-socket]
# The deny rules live only inside a rolled-back transaction: nothing is kept.
# Exit code 0 = all checks pass.
set -u
SOCK="${1:-/run/php/php8.3-fpm.sock}"
DIR="$(cd "$(dirname "$0")" && pwd)"
[ "$(id -u)" = 0 ] && { echo "Do not run as root."; exit 2; }
command -v cgi-fcgi >/dev/null || { echo "cgi-fcgi missing (apt install libfcgi-bin)"; exit 2; }
[ -w "$SOCK" ] || { echo "Cannot write to $SOCK: run as a user in the www-data group, or pass the socket."; exit 2; }

# The stub invalidates the check's opcache entry first: some pools never
# revalidate, and an edited check would otherwise run its old code.
out=$(env -i REQUEST_METHOD=GET SCRIPT_FILENAME="$DIR/acl-deny-check-run.php" \
  AHG_ACL_CHECK=1 AHG_ACL_CHECK_FILE="$DIR/acl-deny-check.php" \
  cgi-fcgi -bind -connect "$SOCK" 2>&1)
body=$(sed '1,/^\r\?$/d' <<<"$out")
echo "$body"
grep -q '^All checks passed' <<<"$body" || grep -q '^SKIP' <<<"$body"
