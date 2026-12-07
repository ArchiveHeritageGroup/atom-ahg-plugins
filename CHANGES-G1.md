# CHANGES-G1 (branch audit-g1-features, from v3.121.264)

## 1. ahgRightsPlugin

- `rights/editEmbargo`, `rights/tkLabels`, `rights/orphanWork` had no templates. rightsAdmin already covers all three, so no screens were built. A GET (or a failed POST) now redirects to the matching rightsAdmin screen: `embargoEdit?id=` (or `?object_id=` for a new one), `tkLabels?object_id=`, `orphanWorkEdit?id=` (or `?object_id=`). The POST save is unchanged. rightsAdmin is administrator-only, so editors are sent back to the record with a notice. A successful TK label POST now returns to the record. The rightsAdmin TK label form pre-fills Object ID from `object_id`.
- `RightsService::EMBARGO_IN_FORCE = ['active', 'extended']`. `extendEmbargo()` writes `extended`, and those embargoes no longer drop out. The constant is now used by getEmbargo, getActiveEmbargoes, getExpiringEmbargoes, getEmbargoesForReview, processExpiredEmbargoes (its log now records the real old status) and the dashboard counts.
- `DisplayRightsExtension::getRightsSummary()` now reads this plugin's `rights_embargo` table (active/extended, with no end date or an end date today or later) instead of `embargo` from ahgExtendedRightsPlugin.

## 2. Gallery import/export (ahgDataMigrationPlugin)

- New `lib/Services/GalleryDataStore.php` uses the same storage as the gallery edit form: a `property` row named `galleryData` with JSON in `property_i18n.value`. Merges keep existing keys and use updateOrInsert for the i18n row.
- `GalleryCsvImportCommand`, `galleryCsvImportTask`, the web import (`executeAhgImportAction`, gallery case) and `GalleryExporter` now use it instead of the nonexistent `gallery_metadata` table.
- Column map: workType->work_type, stylePeriod->style, culturalContext->culture, technique->techniques, measurements->dimensions_display, inscriptions, stateEdition->edition_number, creditLine->credit_line, rights->rights_statement, medium->materials_display, support, dimensions->dimensions_display, editionNumber->edition_number. exhibitionHistory has no edit-form field. It is stored as `exhibition_history` and exported, but the next edit-form save drops it.
- The storage logic is copied from ahgGalleryPlugin's editAction (no cross-plugin classes). This duplicate could move into a framework service (for example GalleryDataService).

## 3. Voice alt text (ahgThemeB5Plugin ahgVoice)

- `saveDescriptionAction::saveAltText()` wrote to `digital_object_i18n`, which does not exist. It now upserts into ahgAccessibilityPlugin's `image_alt_text` table (digital_object_id, lang = default culture, contributed_by/updated_by, append or replace), behind a hasTable guard. If nothing can be saved for an alt-text-only request, it returns 422 with a reason. ahgAccessibilityPlugin was not changed because it already uses `image_alt_text` correctly.

## 4. Help

- `ahgRightsPlugin/README.md` has a new "Using the rights edit form" section. It covers the removed expiry date, licence URL and rights holder fields and where to record each instead, plus the rightsAdmin redirects and extended embargoes.
- `ahgWorkflowPlugin/docs/AtoM_Heratio_Publish_Gates_Feature_Overview.md` explains the security clearance check: a record classified above level 0 fails until it is declassified. The `.docx` was regenerated with the letterhead reference. `ahgWorkflowPlugin/docs/README.md` has a one-line note.
- Outside this worktree and not edited: `atom-extensions-catalog/docs/publish-gates-user-guide.md` (+.docx) needs the same security-clearance paragraph. `rights-management-user-guide.md` does not mention the removed fields.

## Checks

php -l passes on all changed PHP. Nothing was run against a database, and there is no runtime test yet.
