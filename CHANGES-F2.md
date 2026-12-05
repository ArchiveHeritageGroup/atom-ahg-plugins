# F2 - ahgRightsPlugin: legacy RightsService retired

Branch `audit-f2-rights`, from main v3.121.263. Plugin touched: ahgRightsPlugin only.

## Callers moved to `Plugins\ahgRightsPlugin\Services\RightsService`

All callers were inside ahgRightsPlugin. A search of the whole plugins tree found no other plugin using the legacy class. The framework's own `AtomFramework\Services\RightsService` is a different class and was not touched.

- `modules/rights/actions/actions.class.php`: index, add/edit (processForm), delete, editEmbargo, releaseEmbargo, tkLabels, orphanWork, apiCheck and apiEmbargo all use the namespaced service now. Permission checks are unchanged. A redirect inside a `try` block is no longer swallowed (`sfStopException` is rethrown).
- `modules/rights/templates/_rightsPanel.php`: the partial.
- `lib/Display/DisplayRightsExtension.php`: `getRightsData()`, which feeds `templates/display/_rights_section.php`.
- `modules/rights/templates/editSuccess.php`: reads statements and licences as objects. Three inputs had no database column and never saved, so they were removed: copyright expiry date, licence URL and rights holder.
- `templates/display/_rights_section.php` and `_rightsPanel.php` show restrictions from `checkAccess()['messages']`.

## Methods added to the namespaced service

- `saveRightsRecord(array $data, ?int $userId)`: creates or updates the record, upserts `rights_record_i18n` notes, replaces the grants and writes an audit entry.
- `replaceGrants()`: writes to `rights_grant` and `rights_grant_i18n`. A grant's restriction reason is stored as `restriction_note`.
- `getRightsRecordAsArray()` and `getRightsForObjectAsArrays()`: return the array shape the templates read.
- `updateEmbargo()`: also writes a `rights_embargo_log` row. `updateOrphanWork()`.
- Pure helpers: `recordColumnsFromForm()`, `grantsFromForm()`, `normaliseGrants()`, `recordToViewArray()` and `restrictionMessage()`.
- `logAudit()` uses the optional `AhgAuditTrail\Services\AhgAuditService` hook, the same pattern as the other AHG services. It never throws.
- Changed: `deleteRightsRecord()` now writes an audit entry. Grants and i18n rows are removed by the existing ON DELETE CASCADE. `checkAccess()` also returns `allowed` (an alias of `accessible`) and `messages`. A disallowed `disseminate` grant now blocks access, as the legacy service did, and grant restrictions carry `reason`.

No new tables, columns or migrations were added. Every write goes to columns in `database/install.sql`.

## Files deleted

- `lib/Service/RightsService.php` (the legacy service)
- `lib/RightsConstants.php`, which only the legacy service used

## Check

`php ahgRightsPlugin/testing/check-rights-mapping.php` runs 30 checks without a database and all pass. It reads the `rights_record` and `rights_grant` column lists from install.sql and fails if the form mapping writes any column not listed there. `php -l` is clean on every changed file.

## Left open

- Not tested against a live database. The PSIS root login needs a password, which I did not read. Not tested in a browser.
- `rights/editEmbargo`, `rights/tkLabels` and `rights/orphanWork` have no templates. Their POST handlers are fixed, but a GET still fails. The rightsAdmin screens cover the same work for administrators.
- The embargo flags `allow_staff` and `allow_researchers` and the orphan-work fields title, creator, methodology, sources and conducted-by have no columns, so they are not stored.
- `getEmbargo()` only matches status `active`, so an embargo with status `extended` is not shown.
- `DisplayRightsExtension::getRightsSummary()` queries a table called `embargo`, which belongs to ExtendedRights. The error is caught, and the code was not changed.
- Help: the rights edit form lost three inputs that never saved. Any help page that describes them needs updating.
