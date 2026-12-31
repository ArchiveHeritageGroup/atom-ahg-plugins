# NARSSA Transfer (South Africa)

South African National Archives and Records Service Act 1996 compliance - generates NARSSA-compliant transfer manifests (METS-EAD2002 XML + digital files + manifest.csv) for records reaching disposal-due via the ahgExtendedRightsPlugin disposal workflow.

| | |
|---|---|
| Machine name | `ahgNARSSAPlugin` |
| Version | 0.1.0 |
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
- The refusal is the safe default. A hand-off flow (the other system's owner
  confirms, then disposal continues) is a later choice for Dr Johan Pieterse.
- Checks: `php testing/shared-storage-check.php` (no database) and the role test
  plan in `testing/role-matrix.md`.
