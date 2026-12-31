# NARSSA Transfer (South Africa)

South African National Archives and Records Service Act 1996 compliance - generates NARSSA-compliant transfer manifests (METS-EAD2002 XML + digital files + manifest.csv) for records reaching disposal-due via the ahgExtendedRightsPlugin disposal workflow.

| | |
|---|---|
| Machine name | `ahgNARSSAPlugin` |
| Version | 0.4.0 |
| Category | compliance |
| Licence | AGPL-3.0-or-later |
| Author | The Archive and Heritage Group (Pty) Ltd |

## Requirements

| Component | Version |
|---|---|
| atom framework | `>=1.0.0` |
| atom | `>=2.8` |
| php | `>=8.1` |

## Depends on

- `ahgCorePlugin`
- `ahgExtendedRightsPlugin`

## Database tables

Creates 2 table(s):

- `narssa_transfer`
- `narssa_transfer_item`

## Installation

This plugin requires **atom-framework**. It is not optional: the framework
provides `AhgController`, `AtomFramework\*` and the routing and settings
services that this plugin builds on.

```bash
# 1. Fetch into the AtoM plugins directory as a REAL DIRECTORY.
#    A symlink fails the prefix test in pluginsAction.class.php and the
#    plugin is then invisible in the stock admin UI with no error shown.
cd <atom-root>/plugins
git clone --depth 1 --filter=blob:none --sparse \
    https://github.com/ArchiveHeritageGroup/atom-ahg-plugins.git tmp-fetch
cd tmp-fetch && git sparse-checkout set ahgNARSSAPlugin && cd ..
mv tmp-fetch/ahgNARSSAPlugin ./ahgNARSSAPlugin && rm -rf tmp-fetch

# 2. Apply the schema with the framework's installer. It stops on the first
#    error, reports it, and checks every declared table exists. Never use a
#    plain `mysql < install.sql`: it can stop half way without saying so.
cd <atom-root>
php atom-framework/bin/install-plugin-schema.php \
    --database=<database> --user=<user> --password=<password> --plugin=ahgNARSSAPlugin

# 3. Enable it, then clear the cache and reload PHP-FPM.
cd <atom-root>
php symfony cc
sudo systemctl reload php8.3-fpm
```

**Enabling differs by instance shape.** Check which list governs:

```bash
grep -c 'loadPluginsFromDatabase' <atom-root>/config/ProjectConfiguration.class.php
```

- `0` (stock AtoM): plugins load from the serialised `plugins` row in
  `setting_i18n`. The `atom_plugin` table is inert and the admin screen can
  show a plugin as enabled that does not load.
- `1` or more (AHG): `atom_plugin` is the source of truth.

Verify against whichever list governs, not against the admin screen.

## Licence

AGPL-3.0-or-later. Copyright The Archive and Heritage Digital Commons Group (Pty) Ltd.

## Disposal manifests (0.2.0)

Manage > NARSSA disposal, administrators only: assign retention, list due records, build a manifest, submit it, record NARSSA's decision per item with the disposal authority number, dispose of approved items, keep a stub.

Setup on each site:

1. Run `ahgExtendedRightsPlugin/database/migrations/2026_05_17_retention_schedule_disposal_workflow.sql` if `retention_schedule` is missing. It is not in that plugin's install.sql.
2. Run `database/install.sql` (safe to repeat).
3. Create `/var/lib/ahg-narssa/<AtoM folder name>`, owned by www-data, mode 0750, for NARSSA's letters.
4. `uploads/narssa` must be writable by www-data and not served by nginx.

Disposal strips the record and never deletes it. If `uploads/r` is outside the AtoM folder it is blocked until an administrator confirms that no other system uses the files. The audit log and backups are not changed.

## Shared storage, deletion list and certificate (0.3.0, #287)

- **Shared storage paths** (Settings on the NARSSA disposal page, empty by default):
  one folder per line. Disposal refuses any record whose master or derivative files
  lie under one of them, names the files on the item, and writes
  `narssa_disposal_refused_shared_storage` to the audit log. Nothing is touched. PSIS
  would list `/mnt/nas/heratio/archive` (the target of its `uploads/r`).
- Listing a path replaces the old all-or-nothing block: with `uploads/r` outside the
  AtoM folder, disposal starts once a path is listed or the "no other system uses
  these files" box is ticked.
- **Files disposal would delete** (CSV, from a submitted or replied manifest): every
  file per item with its real path, checksum, size and whether it is on shared
  storage. It is the hand-off list for the owner of the shared storage.
- **Withhold** a refused item, with a reason, to keep the record and let the
  manifest close.
- **Disposal certificate** (PDF, once an item is disposed of): authority number and
  date, method, witness, list and letter SHA-256, and each disposed record with its
  stub SHA-256.
- The refusal is the safe default. Hand-off (below) is the alternative.
- Checks: `php testing/shared-storage-check.php` (no database) and the role test
  plan in `testing/role-matrix.md`.

## Shared-storage hand-off (0.4.0, #287)

Settings on the NARSSA disposal page gain two fields. **Files on shared storage**
stays on "Refuse the item" unless an administrator changes it; any value other than
`handoff` is read as refuse. **Shared-storage owner** names the one user who may
confirm, and hand-off cannot be saved without one.

In hand-off mode a disposal run deletes nothing for an item with files under a
shared path. The item goes to `awaiting_owner`, a request is stored in
`narssa_disposal_handoff`, and `narssa_disposal_handoff_requested` is logged. The
manifest stays open.

The owner signs in on the same site and opens `/narssa/handoff` (linked from the
settings and from the manifest page; the plugin has no notification channel of its
own, so the administrator passes the link on). The owner need not be an
administrator, and an administrator who is not the named owner cannot confirm. Each
item lists every file disposal would delete with its real path, SHA-256 (read from
disk when the page opens) and size.

- **Confirm** stores who, when and the checksums shown, and logs
  `narssa_disposal_handoff_confirmed`. If the files changed while the page was open,
  the confirmation is refused. The item returns to the disposal queue; an
  administrator runs disposal again (the separation-of-duty rule still applies).
- Immediately before deleting, disposal reads every file again. A changed checksum,
  an added file or a missing file refuses the item with "files changed after
  confirmation", logs `narssa_disposal_refused_files_changed` and deletes nothing.
  The next disposal run asks the owner afresh.
- **Decline** needs a reason. The item is withheld with that reason through the
  normal withhold path, and `narssa_disposal_handoff_declined` plus
  `narssa_disposal_withheld` are logged.
- An administrator can still withhold a waiting item; the request is then closed as
  withdrawn.
- The disposal certificate has a "Shared storage confirmed by" column with the
  owner and the time of confirmation for hand-off items.
- Schema: the new table comes from the same idempotent `database/install.sql`, so
  re-running the plugin schema installer upgrades an existing site. The settings live
  in `ahg_settings` (`narssa_shared_storage_mode`, `narssa_shared_storage_owner`).
- Checks: `php testing/handoff-check.php` runs the whole flow on an in-memory
  SQLite database (needs atom-framework's vendor folder and pdo_sqlite, no site
  database).
