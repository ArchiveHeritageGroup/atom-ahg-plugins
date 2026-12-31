# NARSSA disposal - role test plan (#287)

Run on a test instance only. Users: `anon` (signed out), `editor` (Editor group),
`admin1`, `admin2`, `admin3` (Administrator group). Setting: Shared storage paths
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
| Stub record page, visibility staff | 404/denied | OK | OK | OK | OK |
| Stub record page, visibility public | OK, "Disposed record" | OK | OK | OK | OK |

Also check:

- A POST without the form token (copy the form, drop `_ahg_csrf_token`) is refused
  with "Your session has expired" and changes nothing.
- The refusal is in `ahg_audit_log` as `narssa_disposal_refused_shared_storage`
  with the file list; the withhold as `narssa_disposal_withheld`.
- The shared file is still on disk after the refused run.
- With the setting empty and uploads/r outside the AtoM folder, disposal is blocked
  until either a path is listed or "No other system uses these files" is ticked.
- The certificate names the authority number and date, method, witness, the list
  SHA-256 and one row per disposed record with its stub SHA-256; withheld items are
  not on it.
