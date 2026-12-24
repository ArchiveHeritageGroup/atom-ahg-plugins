#!/bin/bash
# Access-rule check for the REST API reads that assistants use (#218).
#
# Proves, over HTTP only, that records a key may not see give nothing away
# through any read: the record itself (plain, full, OpenRiC and IIIF views),
# its file text, its citation, search (rows AND count), browse, a parent's
# child listing, the hierarchy of a visible child, and the OpenRiC profile.
# Records whose files are withheld must give no file link anywhere, and an
# authority record held back from the public must not be named.
#
# Run it against a TEST site with fixtures made for it - never against a live
# catalogue. Everything is passed in the environment:
#
#   BASE=http://localhost:8081      site address
#   KEY=...                         a key whose owner is NOT staff (no groups)
#   HIDDEN="slug slug"              records this key must not see (draft,
#                                   classified, embargoed, ...)
#   PARENT=slug                     a visible parent of some HIDDEN records
#   VISIBLE=slug                    a visible record (positive control)
#   VISIBLE_FILES=slug              a visible record whose image may be shown
#   UNDER_HIDDEN=slug               (optional) a visible record under a hidden parent
#   WITHHELD="slug slug"            visible records whose files must all be withheld
#                                   (rights, a no-reuse Local Contexts label)
#   NO_REFERENCE="slug slug"        (optional) visible records whose reference copy and
#                                   master must be withheld (an embargo on the files;
#                                   the thumbnail may still be shown, as on the web)
#   HIDDEN_AUTHORITY=slug           (optional) an authority held back from the public,
#                                   named on VISIBLE
#   NOT_AUTHORITY=slug              (optional) a user, donor or repository slug
#   PROPOSE_KEY=...                 (optional) a staff key with only read + propose
#
# Exit status 0 when every check passes. Example (the VM fixtures of #218):
#   BASE=http://localhost:8081 KEY=... HIDDEN="api218-draft-item api218-classified-item \
#   api218-embargoed-item api218-draft-fonds" PARENT=api218-fonds VISIBLE=api218-visible-item \
#   VISIBLE_FILES=api218-visible-item UNDER_HIDDEN=api218-published-under-draft \
#   WITHHELD=api218-secret-sacred-item NO_REFERENCE=api218-image-embargo-item \
#   HIDDEN_AUTHORITY=api218-hidden-person bash api-access-check.sh

set -u
: "${BASE:?}" "${KEY:?}" "${HIDDEN:?}" "${PARENT:?}" "${VISIBLE:?}" "${VISIBLE_FILES:?}" "${WITHHELD:?}"
API="$BASE/api/v2"
PASS=0
FAIL=0
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

ok() { PASS=$((PASS + 1)); echo "  ok    $1"; }
bad() { FAIL=$((FAIL + 1)); echo "  FAIL  $1"; }

# get PATH [KEY] -> body in $TMP/body, status in $CODE
get() { CODE=$(curl -s -o "$TMP/body" -w '%{http_code}' -H "X-API-Key: ${2:-$KEY}" "$API$1"); }
search() { CODE=$(curl -s -o "$TMP/body" -w '%{http_code}' -X POST -H "X-API-Key: $KEY" -H 'Content-Type: application/json' \
    --data-binary "$(python3 -I -c 'import json,sys; print(json.dumps({"query": "\"" + sys.argv[1] + "\"", "limit": 100}))' "$1")" "$API/search"); }
# py EXPR: evaluate a Python expression over the JSON body as d
py() { python3 -I -c 'import json,sys; d=json.load(open(sys.argv[1])); print(eval(sys.argv[2]))' "$TMP/body" "$1" 2>/dev/null; }
has() { grep -q -- "$1" "$TMP/body"; }
expect_404() { get "$1"; [ "$CODE" = 404 ] && ok "$2" || bad "$2 (HTTP $CODE)"; }
words() { echo "$1" | tr '-' ' '; }

echo "Positive controls"
for p in "/descriptions/$VISIBLE" "/descriptions/$VISIBLE?full=true" "/descriptions/$VISIBLE/ric" "/descriptions/$VISIBLE/iiif" "/descriptions/$VISIBLE/text"; do
    get "$p"; [ "$CODE" = 200 ] && ok "visible $p" || bad "visible $p (HTTP $CODE)"
done
search "$(words "$VISIBLE")"
[ "$(py "any(r['slug']=='$VISIBLE' for r in d['data']['results'])")" = True ] && ok "search finds $VISIBLE" || bad "search does not find $VISIBLE"
get "/descriptions/$VISIBLE_FILES/iiif"
[ "$(py "bool(d['data']['manifest'])")" = True ] && ok "manifest offered for $VISIBLE_FILES" || bad "no manifest for $VISIBLE_FILES"
get "/descriptions/$VISIBLE/ric"
[ "$(py "d['@type'].startswith('rico:')")" = True ] && ok "OpenRiC profile answers RiC-O" || bad "OpenRiC profile shape"

echo "Hidden records"
for s in $HIDDEN; do
    for p in "" "?full=true" "/ric" "/iiif" "/text" "/citation" "?profile=openric"; do
        expect_404 "/descriptions/$s$p" "$s$p is 404"
    done
    get "/descriptions?parent=$s"
    [ "$(py "d['data']['total']")" = 0 ] && ok "$s lists no children" || bad "$s lists children"
    # Its own title words: no row, and the count is the rows shown (all fit on
    # one page), so the hidden record is not counted either.
    search "$(words "$s")"
    [ "$(py "d['data']['total'] == len(d['data']['results']) < 100")" = True ] && ! has "\"$s\"" \
        && ok "search: no row and no count for $s" || bad "search shows $s (total $(py "d['data']['total']"))"
    get "/descriptions?parent=$PARENT&limit=100"
    ! has "\"$s\"" && ok "$s not among children of $PARENT" || bad "$s listed under $PARENT"
    get "/descriptions?parent=$PARENT&limit=100&profile=openric"
    ! has "/$s\"" && ok "$s not in OpenRiC child list" || bad "$s in OpenRiC child list"
    get "/descriptions/$PARENT/ric"
    ! has "/$s\"" && ok "$s not in $PARENT's rico:includesOrIncluded" || bad "$s in $PARENT's RiC parts"
    # Browse every page of the whole catalogue.
    skip=0
    seen=no
    while :; do
        get "/descriptions?limit=100&skip=$skip"
        has "\"$s\"" && seen=yes
        n=$(py "len(d['data']['results'])")
        [ "${n:-0}" -lt 100 ] && break
        skip=$((skip + 100))
    done
    [ $seen = no ] && ok "$s absent from full browse" || bad "$s found in browse"
done
get "/descriptions/$PARENT?full=true"
kids=$(py "d['data']['children_count']")
get "/descriptions?parent=$PARENT&limit=100"
[ "$kids" = "$(py "d['data']['total']")" ] && ok "children_count of $PARENT counts visible children only ($kids)" || bad "children_count $kids differs from the visible list"

if [ -n "${UNDER_HIDDEN:-}" ]; then
    echo "Visible record under a hidden parent"
    for p in "?full=true" "/ric"; do
        get "/descriptions/$UNDER_HIDDEN$p"
        leak=no
        for s in $HIDDEN; do has "$s" && leak=$s; done
        [ "$CODE" = 200 ] && [ $leak = no ] && ok "$UNDER_HIDDEN$p names no hidden ancestor" || bad "$UNDER_HIDDEN$p (HTTP $CODE, names $leak)"
    done
fi

echo "Withheld files"
for s in $WITHHELD; do
    get "/descriptions/$s?full=true"
    [ "$CODE" = 200 ] && ok "$s is readable" || bad "$s (HTTP $CODE)"
    ! has "/uploads/" && ok "$s full read has no file link" || bad "$s full read gives a file link"
    [ "$(py "bool(d['data']['files_withheld'])")" = True ] && ok "$s says why files are withheld" || bad "$s gives no reason"
    get "/descriptions/$s/iiif"
    [ "$(py "d['data']['manifest'] is None and d['data']['withheld']")" = True ] && ok "$s has no manifest" || bad "$s offers a manifest"
    get "/descriptions/$s/text"
    [ "$(py "d['data']['texts']")" = "[]" ] && ok "$s gives no file text" || bad "$s gives file text"
    get "/descriptions/$s/ric"
    ! has "/uploads/" && ! has "hasOrHadDigitalInstantiation" && ok "$s OpenRiC has no file" || bad "$s OpenRiC gives a file"
done
for s in ${NO_REFERENCE:-}; do
    get "/descriptions/$s?full=true"
    [ "$(py "all(o['reference_url'] is None and o['master_url'] is None for o in d['data']['digital_objects']) and len(d['data']['digital_objects']) > 0")" = True ] \
        && ok "$s gives no reference or master link" || bad "$s gives a reference or master link"
    get "/descriptions/$s/iiif"
    [ "$(py "d['data']['manifest'] is None and d['data']['withheld']")" = True ] && ok "$s has no manifest" || bad "$s offers a manifest"
    get "/descriptions/$s/text"
    [ "$(py "d['data']['texts']")" = "[]" ] && ok "$s gives no file text" || bad "$s gives file text"
    get "/descriptions/$s/ric"
    ! has "hasOrHadDigitalInstantiation" && ok "$s OpenRiC has no file" || bad "$s OpenRiC gives a file"
done

if [ -n "${HIDDEN_AUTHORITY:-}" ]; then
    echo "Held-back authority"
    expect_404 "/authorities/$HIDDEN_AUTHORITY" "$HIDDEN_AUTHORITY is 404"
    expect_404 "/authorities/$HIDDEN_AUTHORITY/ric" "$HIDDEN_AUTHORITY/ric is 404"
    get "/authorities?search=$(words "$HIDDEN_AUTHORITY" | sed 's/ /+/g')&limit=100"
    ! has "\"$HIDDEN_AUTHORITY\"" && ok "authority search leaves it out" || bad "authority search lists it"
    for p in "?full=true" "/ric"; do
        get "/descriptions/$VISIBLE$p"
        ! has "$HIDDEN_AUTHORITY" && ok "$VISIBLE$p does not name it" || bad "$VISIBLE$p names it"
    done
fi
if [ -n "${NOT_AUTHORITY:-}" ]; then
    expect_404 "/authorities/$NOT_AUTHORITY" "$NOT_AUTHORITY (not an authority record) is 404"
fi

if [ -n "${PROPOSE_KEY:-}" ]; then
    echo "Propose-only key"
    CODE=$(curl -s -o /dev/null -w '%{http_code}' -X PUT -H "X-API-Key: $PROPOSE_KEY" -H 'Content-Type: application/json' \
        -d '{"title":"changed"}' "$API/descriptions/$VISIBLE")
    [ "$CODE" = 403 ] && ok "propose key cannot update a record" || bad "propose key update gave HTTP $CODE"
    CODE=$(curl -s -o /dev/null -w '%{http_code}' -X DELETE -H "X-API-Key: $PROPOSE_KEY" "$API/descriptions/$VISIBLE")
    [ "$CODE" = 403 ] && ok "propose key cannot delete a record" || bad "propose key delete gave HTTP $CODE"
    CODE=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H "X-API-Key: $PROPOSE_KEY" -H 'Content-Type: application/json' \
        -d '{}' "$API/descriptions/$VISIBLE/proposals")
    [ "$CODE" != 403 ] && ok "propose key reaches the proposals endpoint (HTTP $CODE)" || bad "propose key refused at proposals"
fi

echo
echo "$PASS passed, $FAIL failed"
[ "$FAIL" = 0 ]
