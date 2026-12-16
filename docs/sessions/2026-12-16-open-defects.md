# AHG Extensions for AtoM: plugins v3.121.301 - four open defects (16 December 2026)

Author: Dr Johan Pieterse

Four defects that had been carried for weeks, fixed together and tested on the 2.10 test VM. Guides are in catalogue v1.13.99. The framework is unchanged (v2.19.73).

## GLAM search was empty: display:reindex

`/glam/search/results` showed nothing on PSIS because the display fields it searches had never been written to the search index. The task that writes them failed three ways. `php symfony display:reindex` is not listed on a stock AtoM setup. `php atom-framework/bin/atom display:reindex` crashed on the missing web session, then on the empty plugin folder setting, then on AtoM's term classes not being loaded; all three are fixed in ahgDisplayPlugin.

Even when it ran, it did not stay current. AtoM replaces a record's whole search entry on every save, which drops the display fields, and the plugin's save listener never fires because AtoM 2.10.2 sends no `QubitInformationObject.save` event. Base AtoM stays untouched, so the task gained `--changed-within=N`: a 10-minute pass repairs recently saved records and a nightly full pass catches the rest. Tested on the VM: a published record dropped out of GLAM search after a save and came back after one short pass. The AHG Settings scheduled-task entry described it as a facet cache rebuild; it now gives the right commands.

## Audit retention was a setting nothing enforced

`ahg_audit_settings.retention_days` (365) existed and the scheduled-task list advertised `tools:audit-retention`, a command that never existed. Now:

- Audit Trail Settings has a Retention section with an on switch (off by default) and the period in days.
- `php atom-framework/bin/atom audit:retention` reports what it would delete; `--apply` deletes, `--export=DIR` keeps a gzipped JSON-lines copy first, `--days=N` overrides the setting.
- The hash chain stays verifiable. Only the oldest run of entries goes, the cut point and the hash of the last deleted entry are recorded in `ahg_audit_chain_state`, and `audit:chain` verifies from there. The purge itself is written into the chain.
- Without the new columns (migration `2026_12_16_audit_retention.sql`) the task refuses to delete. If a database trigger blocks deletes, the cut is put back and nothing is deleted.
- The settings store wrote every value as 1 or 0, which would have turned 365 days into 1; numbers now keep their value. The "Mask sensitive data" switch now saves.

VM test: 180 log and 119 sign-in entries older than 60 days deleted with an export; 3,601 remaining entries verified; a second run deleted nothing; deleting one remaining entry by hand was reported as tampering at that entry.

## Heritage assets counted twice (#264)

The heritage asset queries joined on `information_object_id OR object_id`, so an asset whose two columns named different records appeared once under each. The join now uses the record link first and `object_id` only when the link is empty. The candidate cap discussed in #264 was declined: totals stay exact.

## Plugins with no way in on stock AtoM (#292)

Ten plugins that mostly work inside record pages now register their overview page under a "Used inside records" heading, on the AHG theme and in stock AtoM's Manage menu: museum, library, gallery, digital assets, rights and embargoes, privacy, reproduction orders, publication requests, display configuration and search templates. ahgRicManagePlugin has no page of its own and stays contextual. The readable labels listed as open in #292 were already done in v3.121.117.

## On each site after the update

- `php atom-framework/bin/atom display:reindex --update-mapping` once, then cron every 10 minutes with `--changed-within=15` and nightly in full.
- Apply `ahgAuditTrailPlugin/database/migrations/2026_12_16_audit_retention.sql`; add a daily `audit:retention --apply` cron. Nothing is deleted until an administrator switches retention on.
