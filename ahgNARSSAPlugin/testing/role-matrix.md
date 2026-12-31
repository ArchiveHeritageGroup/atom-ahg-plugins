# NARSSA disposal - role test plan (#287)

Run on a test instance only. Users: `anon` (signed out), `editor` (Editor group),
`admin1`, `admin2`, `admin3` (Administrator group), and for hand-off `owner` (an
Editor, named as shared-storage owner in Settings). Setting: Shared storage paths
holds the test folder `/srv/shared-test` (create it, and attach one test record's
master file there by pointing its repository folder at it, or copy the file there and
adjust `digital_object.path` on the VM).

Expected answer for each page: OK = page or download, LOGIN = sent to sign in,
DENIED = 403 or the not-authorised page.

| Step / URL | anon | editor | admin1 | admin2 | admin3 |
| --- | --- | --- | --- | --- | --- |
| /admin/narssa (manifests, settings) | LOGIN | DENIED | OK | OK | OK |
| /admin/narssa/retention (assign) | LOGIN | DENIED | OK | OK | OK |
| /admin/narssa/due, create manifest | LOGIN | DENIED | OK (creates) | OK | OK |
| Manifest page, remove item, submit | LOGIN | DENIED | OK (submits) | OK | OK |
| /admin/narssa/manifest/N/export/csv and /pdf | LOGIN | DENIED | OK | OK | OK |
| /admin/narssa/manifest/N/export/files (deletion list) | LOGIN | DENIED | OK | OK | OK |
| Record NARSSA reply and authority number | LOGIN | DENIED | OK | OK (records) | OK |
| /admin/narssa/manifest/N/letter | LOGIN | DENIED | OK | OK | OK |
| Dispose of approved items | LOGIN | DENIED | refused: submitted | refused: recorded reply | OK |
| Item with a file under the shared path | - | - | - | - | refused, files named, item "failed" |
| Withhold the refused item (reason required) | LOGIN | DENIED | OK | OK | OK |
| /admin/narssa/manifest/N/export/certificate | LOGIN | DENIED | OK after disposal | OK | OK |
| /admin/narssa/stubs | LOGIN | DENIED | OK | OK | OK |
| /narssa/handoff (owner page), owner = `owner` | LOGIN | DENIED | DENIED | DENIED | DENIED |
| Stub record page, visibility staff | 404/denied | OK | OK | OK | OK |
| Stub record page, visibility public | OK, "Disposed record" | OK | OK | OK | OK |

Hand-off mode (Files on shared storage = hand off, owner = `owner`):

| Step | Expected |
| --- | --- |
| Save hand-off with no owner chosen | refused: "Choose the shared-storage owner" |
| admin3 disposes; item has a file under the shared path | item `awaiting_owner`, file still on disk, manifest stays replied |
| `owner` opens /narssa/handoff | OK: the item, each file's real path, SHA-256, bytes |
| admin1, admin2, admin3, editor open /narssa/handoff | DENIED (administrators are not the owner) |
| An administrator POSTs a confirm to /narssa/handoff | DENIED, nothing changes |
| `owner` confirms | item back to `none`; owner, time and checksums stored |
| Change the shared file on disk, admin3 disposes | refused: "files changed after confirmation", file still there |
| Add a file to the record after confirming, admin3 disposes | refused the same way |
| admin3 disposes again | a fresh request to `owner` |
| `owner` confirms, admin3 disposes, files unchanged | disposed of; certificate shows `owner` and the time under "Shared storage confirmed by" |
| `owner` declines with a reason | item withheld with "Declined by the shared-storage owner: ..." |
| Owner page opened, file changed, then Confirm pressed | refused: "changed since this page was opened" |

Also check:

- A POST without the form token (copy the form, drop `_ahg_csrf_token`) is refused
  with "Your session has expired" and changes nothing.
- The refusal is in `ahg_audit_log` as `narssa_disposal_refused_shared_storage`
  with the file list; the withhold as `narssa_disposal_withheld`.
- The shared file is still on disk after the refused run.
- Hand-off audit entries: `narssa_disposal_handoff_requested`,
  `narssa_disposal_handoff_confirmed` (with the checksums),
  `narssa_disposal_handoff_declined`, `narssa_disposal_refused_files_changed`.
- A POST to /narssa/handoff without the form token is refused and changes nothing.
- With the setting empty and uploads/r outside the AtoM folder, disposal is blocked
  until either a path is listed or "No other system uses these files" is ticked.
- The certificate names the authority number and date, method, witness, the list
  SHA-256 and one row per disposed record with its stub SHA-256; withheld items are
  not on it.
