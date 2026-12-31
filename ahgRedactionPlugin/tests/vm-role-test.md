# ahgRedactionPlugin - VM role test plan (#276)

Run on a VM with the plugin enabled and `database/install.sql` applied. Run
`php ahgRedactionPlugin/tests/redaction-check.php` there first; it must end
"All checks passed".

## Test data

- R1: published description with a text PDF (two or more pages) as master.
- R2: published description with a JPEG or PNG master.
- R3: draft description with a PDF master.
- R4: description with a security classification above the editor's clearance.
- R5: description under a full embargo (ahgExtendedRightsPlugin).
- R6: description in a repository the restricted editor has no update right on.

## Users

| User | Role | Notes |
| --- | --- | --- |
| anon | not signed in | |
| researcher | authenticated, no editor group | |
| editor-a | editor, update on all | no clearance |
| editor-b | editor, update limited to one repository (not R6's) | |
| admin | administrator | full clearance |

## Steps and expected results

1. `GET /admin/redaction/<R1 id>` as each user. anon and researcher: sent to
   the sign-in / "insufficient permissions" page. editor-a and admin: editor opens.
2. As editor-a on R1: draw a box on page 1, go to page 2, draw a box, Save.
   Reload: page 1 has one box, page 2 has one box (no copies, nothing lost).
   Go to page 1, draw a second box, Save, reload: 2 boxes on page 1, 1 on page 2.
3. Apply & Generate. The Download redacted copy button appears. Download it:
   - `pdftotext redacted.pdf -` must not contain the words under the boxes;
   - open it in a PDF reader, select and copy around the boxes: nothing;
   - `pdfinfo redacted.pdf`: no title/subject from the original;
   - the master file on disk is byte-identical to before (`sha256sum`).
4. Add one more box, Apply again, download: all earlier boxes are still
   redacted (regression for the 'applied' status bug).
5. Clear All, Save, reload: no regions. Download link answers 404.
6. R2 (image): draw, Apply, download; the covered pixels are solid black and
   no EXIF remains (`exiftool redacted.jpg`).
7. editor-b on R6: editor page refused; POST to `/redaction/save` with R6's id
   (token copied from an allowed page) answers 403 JSON; `/redaction/regions?id=R6`
   403; `/admin/redaction/R6/download` refused.
8. editor-a on R4 (classified above clearance) and R5 (embargoed): refused.
   admin: allowed.
9. R3 (draft): editor-a with viewDraft allowed; a user without viewDraft refused.
10. POST to `/redaction/save` or `/redaction/apply` without the CSRF token:
    refused ("CSRF token validation failed").
11. `/redaction/document?id=<R1>` JSON must not contain a `path` key; the
    Apply response must not contain a server path, only `download_url`.
12. Keyboard: Tab reaches every toolbar button, page and zoom buttons have
    spoken names, Delete removes a selected box for both PDF and image.
    Drawing a box needs a pointer (known limitation, see the user guide).
13. Region label containing `<img src=x onerror=alert(1)>` (set via the save
    JSON) shows as text, no script runs.
