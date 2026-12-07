# Gallery & Exhibition Management

Gallery and exhibition management with artist tracking, loans, insurance, and facility reports

| | |
|---|---|
| Machine name | `ahgGalleryPlugin` |
| Version | 1.2.11 |
| Category | sector |
| Licence | AGPL-3.0-or-later |
| Author | The Archive and Heritage Group |

## Exhibition history

The gallery edit form has an Exhibition History field (under Related Works): the exhibitions a work has been shown in, one per line with title, venue and dates. It is shown on the record and is filled by the Data Migration gallery CSV import (column exhibitionHistory).

## Requirements

| Component | Version |
|---|---|
| atom framework | `>=1.0.0` |
| atom | `>=2.8` |
| php | `>=8.1` |

## Depends on

- `ahgCorePlugin`

## Optional integrations

These are used when present and are not required:

- `ahgConditionPlugin`
- `ahgGrapPlugin`

## Database tables

Creates 12 table(s):

- `gallery_exhibition_checklist`
- `gallery_exhibition_object`
- `gallery_venue`
- `gallery_artist`
- `gallery_artist_bibliography`
- `gallery_artist_exhibition_history`
- `gallery_loan`
- `gallery_loan_object`
- `gallery_facility_report`
- `gallery_valuation`
- `gallery_insurance_policy`
- `gallery_space`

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
cd tmp-fetch && git sparse-checkout set ahgGalleryPlugin && cd ..
mv tmp-fetch/ahgGalleryPlugin ./ahgGalleryPlugin && rm -rf tmp-fetch

# 2. Apply the schema with the framework's installer. It stops on the first
#    error, reports it, and checks every declared table exists. Never use a
#    plain `mysql < install.sql`: it can stop half way without saying so.
cd <atom-root>
php atom-framework/bin/install-plugin-schema.php \
    --database=<database> --user=<user> --password=<password> --plugin=ahgGalleryPlugin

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
