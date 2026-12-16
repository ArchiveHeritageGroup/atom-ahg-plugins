# 16 December 2026 - loan document upload and library bulk import repaired

Found by the function tests (create, edit, delete and roles on the test VM), starting with ahgLoanPlugin.
Unreleased: on branch upload-fixes-20261216, for the next batch.

## ahgLoanPlugin - document upload never worked

The upload action called `$request->hasFile()` and `$request->getFile()`. Symfony 1.4 has neither, only
`getFiles()`, and its catch-all `__call` returns a copy of the request instead of failing. `hasFile()`
was therefore always true and `$file['error']` always empty, so every file was refused with
"Upload error:". Now reads `getFiles('document')`; no file chosen gives "Choose a file to upload."

## ahgLibraryPlugin - acquisitions bulk import never worked (five faults, in order)

1. `getFile('file')` - same missing method; every upload answered "No file uploaded".
2. `\ahgLibraryPlugin\Service\MarcService` - the class has no namespace; blank page. Now `\MarcService`.
3. The sample file (Download sample) quoted nothing, so a subjects field with `;` shifted every later
   column and the ISBN landed in copy_count: one test row made 31,972 copy rows before it was stopped.
   Sample rewritten (multi-value fields quoted, 19 columns in every row); copy_count outside 1-500 is
   now a row error, checked before the record is created.
4. Records were inserted with lft/rgt NULL, so they could not be opened in a tree or deleted ("LFT > NULL").
   Now calls the framework's StandaloneInformationObjectWriteService::placeInHierarchy().
5. The action declared $result/$format/$error/$dryRun as real properties, which bypasses the action's
   __set, so the template never showed the outcome or any error. Declarations removed.

## Tested on the VM

Loans function test 17/17 (stuff/function-tests/ft_loan.py): create, reopen, edit and clear, objects,
PDF stored, HTML refused, status step, extend, return, signed-out and researcher refused, editor allowed.
Bulk import: sample gives 3 records placed in the tree, 4 copies, pages open, deleted cleanly; a shifted
copy_count row is reported and creates nothing. security.yml check and lint clean.

Help: catalogue loan-module-user-guide (Attaching documents) and library-module-user-guide (bulk import),
.md and .docx, on catalogue branch upload-fixes-20261216.

## Four more pages that never showed their data (unlocked by Johan the same day)

Same fault as fault 5 above: the action declared its template values as properties, so the page never
received them. Defaults moved into execute(); values now reach the template through the action's __set.

- Library > Circulation > Overdue items: always "0 overdue item(s)".
- Library > Advanced search: never showed results; also never set totalPages, so the pager read "Page 1 of 0".
- Library > Export: said "No library items found. The catalogue may be empty" with items present.
- Museum > Getty vocabulary links: always zero counts and "No Getty vocabulary links found".

Each failed on the old code and passed on the new on the VM, with one test row each (removed after).
Checked and left as they were: Museum object comparison (its template looks the objects up itself) and
Settings sector numbering (passes its values explicitly).

## Security: museum provenance and procedure status open to any signed-in user

Function test of the data-changing actions the December crawl could not visit.

- ahgMuseumPlugin cco provenanceSave, provenanceGet, provenanceDelete and museumApi
  spectrumUpdateProcedure needed only a sign-in (the module security.yml is `is_secure` only and
  says actions needing more enforce it themselves; these did not). On the VM a researcher added,
  changed and deleted provenance entries on any record and set a procedure status.
- Now editor or administrator only (403 otherwise); provenance save and delete also require POST,
  which is what the provenance page sends. Editors and administrators still save, read and delete
  through the page's /museum/provenance/* addresses.
- Tests: stuff/function-tests/ft_museum_writes.py (14/14).

Also checked, no change needed: the 18 data-changing actions security.yml leaves open (Display,
Discovery, Gallery). Display ones check sign-in and role in code (ft_open_actions.py, with a positive
control); Discovery click and page-index search are public by design; the two Gallery ones only
redirect to the protected exhibition pages. Display browse settings are each user's own.

## Security: exhibition spaces changeable by any signed-in user

A scan of the 178 data-changing actions whose security.yml gives no role (stuff/function-tests/
scan_signin_only.py: finds actions with no role or permission check in their own code) left 12.
Physical object delete is protected by AtoM's own ACL (researcher refused, VM). The other 11 were
ahgExhibitionPlugin exhibitionSpace actions that called requireAuth() (sign-in only).

On the VM a researcher created and renamed spaces, changed room settings, built a generated
exhibition, and started an AI curation call (which spends gateway quota). Create, edit, place,
remove placement, save room, plan and the generator now use requireEditor(); generate suggest and
build need an editor too. The builder's JSON calls already did. ft_exhibition_space.py 16/16,
including editor create, edit, place, remove, room save and the plan and generator pages.

## Function tests: Storage (no defects) and Condition (one fix)

- ahgStorageManagePlugin: storage locations (create, reopen, edit, place and move physical objects,
  delete refused while holding objects, delete when empty), scanning station (move, confirm) and
  strongrooms (add, edit, assign, unassign, delete), each with editor, researcher and signed-out
  checks. ft_storage.py 16/16, ft_storage2.py 19/19. Nothing to fix.
- ahgConditionPlugin: condition check create, reopen, edit and clear, view, photo upload (HTML refused),
  photo details, annotation, photo list, report export, photo delete (file removed from disk), roles.
  Defect: photo delete and photo details changes were accepted by GET, so a link or image on any page
  could delete or relabel a staff member's condition photos. Both now need POST, which the pages
  already send. ft_condition.py 24/24.

## GET-reachable writes (scan_get_writes.py) and Data Migration mappings

A scan for actions that write without checking for POST gave 15 leads in the plugins under test; the
risky ones were probed on the VM as administrator with a plain GET, each with a POST control
(ft_get_writes.py). Rights clear, TK label removal and mapping delete are already POST-only through
ahgCorePlugin's STATE_CHANGING_ACTIONS list.

- ahgDataMigrationPlugin renameMapping changed a mapping on GET (CSRF). Now POST only.
- The same plugin's map page sent Rename and Delete as GET. deleteMapping is on the core POST-only
  list, so the page's Delete button has been refused (405) since that list went in. Both calls now POST.
  ft_datamigration_mapping.py 6/6, reaching the map page through a real CSV upload.
- ahgExtendedRightsPlugin: the old /extendedRights/liftEmbargo address is removed (approved by Johan,
  16 Dec 2026): its action file called a method ExtendedRightsService does not have (blank page, nothing
  linked to it) and it shadowed an executeLiftEmbargo with no checks at all; the file, the method and
  the route are gone together. Embargoes are lifted from the embargo screen's Lift form, which is
  staff only and POST only. ft_embargo_lift.py 6/6.
- ahgIngestPlugin setWatchFolder (route /ingest/:id/watch-folder) took a GET, so a link opened by an
  administrator could register a watched folder on their ingest session. Now POST only; the upload
  page's button already posts. ft_ingest_watch.py 4/4, and the GET check fails on the old code.
- Checked and left: display toggleGlamBrowse (flips only the signed-in user's own browse
  preference, nothing calls it), artworkRequest createLoan (editor only, link, refuses a second loan).
- The 31 links to actions on the core POST-only list (scan_postonly_callers.py) still work: a browser
  GET gets the one-click Confirm page. Only script calls get 405, and the one script caller found
  (data migration Delete) is fixed above.

## Custom Fields (no defects) and Rights (one fix)

- ahgCustomFieldsPlugin: definitions (create, duplicate key, edit, export, import, reorder, soft and hard
  delete), values on a record (validation, editor save, researcher refused), public visibility on the
  record page and the values endpoint, GET refusals. ft_custom_fields.py 26/26. Hard delete refusing a
  field that still has values is by design (soft delete keeps them).
- ahgRightsPlugin rightsAdmin completeOrphanSearch took a GET, so a link opened by an administrator
  could record an orphan work's diligence search as complete, or the rights holder as found. The three
  buttons (orphan works list, orphan work edit page) are now small POST forms with the same confirm
  prompts, and the action refuses anything else. processExpired was left on GET: it only lifts embargoes
  already past their end date, which the nightly job does anyway. ft_rights.py 21/21; on the old code
  the GET marked the search complete with the rights holder found.

## Extended Rights (batch rights tool repaired)

- Batch "Assign rights" crashed on every run: ExtendedRightsService called now(), a Laravel helper
  that does not exist here. Behind the crash it also wrote columns that do not exist
  (cc_license_id, rights_holder_id) and TK labels keyed by object id into extended_rights_tk_label.
- Batch "Apply embargo" wrote to the old `embargo` table, which the embargo screen, the record's rights
  screen and enforcement do not read, so a batch embargo would have been invisible and unenforced.
  Its "Thumbnail only" type is not one the site enforces.
- Batch "Clear" removed only extended_rights; the record's own Clear also removes the statement, TK
  labels and holder and lifts active embargoes.
- Fix: the batch-only service functions now write exactly what the record's rights screen and the
  embargo screen write (object_rights_statement, extended_rights.creative_commons_license_id,
  rights_object_tk_label, object_rights_holder; embargoes through EmbargoService into rights_embargo
  with the user recorded), Clear matches the record's Clear, and the batch embargo types are those of
  the embargo screen (full, metadata only, digital object only). Repeating an assign makes no duplicates.
- Embargo screen (add, view, edit, exceptions, lift), record rights screen, clear via the confirm page,
  dashboard, browse and export all worked. ft_extended_rights.py 34/34.

## Artwork Request (one fix)

- "Create loan record" on an approved request was a plain link, so a link opened by an editor could
  create a loan. It is now a POST form button (same place, same label) and the action refuses GET.
- Request (researcher), own-requests list and view, availability check, review and decision (editor;
  researcher and GET refused), loan creation (one only), placements and approvers (administrator only)
  all worked. ft_artwork_request.py 21/21; on the old code a GET created the loan. The plugin was not
  installed on the test VM and was installed there for the test (it is enabled on PSIS).

## Exhibition module (one fix)

- Adding, updating, removing and reordering exhibition objects and ticking a checklist item took a GET,
  so a link opened by an editor could change an exhibition's object list or mark tasks done. The pages
  already send POST; the actions now refuse anything else (reorder answers 405 to a script GET).
- Create, edit, status change, sections, objects, storylines and stops, events, checklists from a
  template and their items, deletes, dashboard, object list and CSV, object search all worked, with
  researcher refusals. ft_exhibition.py 34/34; on the old code a GET added, updated and reordered
  objects and completed a checklist item.

## Display (one fix)

- /glam/changeType took a GET, and with recursive set it re-types a record and every record below it,
  so a link opened by an editor could switch a whole fonds to another sector's display. Nothing calls it
  by GET (no page calls it at all; bulk type changes use bulkSetType). Now POST only.
  ft_display_changetype.py 5/5, puts the record back; on the old code the GET re-typed the record.
- Checked and left: updateMapping (administrator, posted from the reindex page), resetBrowseSettings and
  toggleGlamBrowse (the signed-in user's own preferences), physical object edit (base edit action and its
  ACL, covered by the Storage tests).

## Data Migration import (no defects)

- CSV upload, auto-mapping (legacyId, parentId, title, identifier, levelOfDescription), preview, the
  Import button, the confirm form and the import: both records created, the file under the fonds,
  nested set placed, identifiers and levels kept, pages open; researcher refused; a GET with
  confirm=yes imports nothing. ft_datamigration_import.py 15/15, removes its records and upload.
