#!/usr/bin/env bash
# Anonymous metadata exposure check (security review finding 8, 3 Dec 2026).
#
# Covers four plugins: ahgDedupePlugin, ahgCustomFieldsPlugin,
# ahgStatisticsPlugin and ahgFormsPlugin. Every request is made with no session,
# so each one must refuse. Read-only: the autosave probe is refused before any
# write, and a pass means nothing was written.
#
# Usage: anonymous-metadata-check.sh [base-url] [draft-description-id]
# Without an id, one draft description is looked up with a read-only SELECT.
# After deploying, reload php-fpm first: PSIS opcache does not revalidate.

set -u
BASE="${1:-https://psis.theahg.co.za}"
DRAFT="${2:-}"
if [ -z "$DRAFT" ]; then
  DRAFT=$(mysql -u root archive -N -e "SELECT object_id FROM status WHERE type_id = 158 AND status_id = 159 AND object_id > 1 LIMIT 1" 2>/dev/null)
fi
[ -n "$DRAFT" ] || { echo "No draft description id: pass one as the second argument"; exit 2; }

fail=0
check() { # name, expected-ok (0/1), detail
  if [ "$2" = 1 ]; then echo "PASS  $1"; else echo "FAIL  $1  ($3)"; fail=1; fi
}

# 1-2. Dedupe APIs: signed-in data-entry staff only.
for path in "/api/dedupe/realtime?title=collection" "/api/dedupe/check?title=collection"; do
  out=$(curl -sk -w '\n%{http_code}' "$BASE$path")
  code=${out##*$'\n'}; body=${out%$'\n'*}
  ok=0; [ "$code" = 403 ] && ! grep -q '"record_id"' <<<"$body" && ok=1
  check "dedupe $path refused" $ok "HTTP $code"
done

# 3. Custom field values of a draft description.
body=$(curl -sk "$BASE/customFields/get/informationobject/$DRAFT")
ok=0; grep -q '"success":false' <<<"$body" && ok=1
check "customFields/get on draft $DRAFT refused" $ok "$(head -c 120 <<<"$body")"

# 4. Same id asked for as another entity type.
body=$(curl -sk "$BASE/customFields/get/actor/$DRAFT")
ok=0; grep -q '"success":false' <<<"$body" && ok=1
check "customFields/get with wrong entity type refused" $ok "$(head -c 120 <<<"$body")"

# 5. Item statistics: sign-in required.
code=$(curl -sk -o /dev/null -w '%{http_code}' "$BASE/statistics/item/$DRAFT")
ok=0; [ "$code" != 200 ] && ok=1
check "statistics/item/$DRAFT not shown" $ok "HTTP $code"

# 6. Form autosave: sign-in and edit rights required.
out=$(curl -sk -w '\n%{http_code}' -X POST -H 'Content-Type: application/json' \
  -d '{"template_id":1,"object_type":"information_object","object_id":null,"form_data":{"probe":"x"}}' \
  "$BASE/api/forms/autosave")
code=${out##*$'\n'}; body=${out%$'\n'*}
ok=0; [ "$code" = 403 ] && ! grep -q '"draft_id"' <<<"$body" && ok=1
check "forms autosave refused" $ok "HTTP $code"

exit $fail
