# Site Record

Field recording for archaeological, heritage and rock art sites - site records attached to authority records, with role-gated locality

| | |
|---|---|
| Machine name | `ahgSiteRecordPlugin` |
| Version | 1.0.0 |
| Category | heritage |
| Licence | AGPL-3.0-or-later |
| Author | The Archive and Heritage Group |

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
- `ahgSecurityClearancePlugin`

## Database tables

Creates 3 table(s):

- `ahg_site_record`
- `ahg_site_attribute`
- `ahg_site_recorder`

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
cd tmp-fetch && git sparse-checkout set ahgSiteRecordPlugin && cd ..
mv tmp-fetch/ahgSiteRecordPlugin ./ahgSiteRecordPlugin && rm -rf tmp-fetch

# 2. Apply the schema with the framework's installer. It stops on the first
#    error, reports it, and checks every declared table exists. Never use a
#    plain `mysql < install.sql`: it can stop half way without saying so.
cd <atom-root>
php atom-framework/bin/install-plugin-schema.php \
    --database=<database> --user=<user> --password=<password> --plugin=ahgSiteRecordPlugin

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

## Site codes instead of site names

Tick the box at **AHG Plugins (cubes icon) > More > Site name settings** (`/site-record/settings`, administrators;
stored as `site_names_restricted` in `ahg_settings`) and only
editors, administrators and approved people (`site_names_readers`, account numbers) see
site names. Everyone else sees the identifier of the
site's authority record, in pages, web addresses, searches and feeds, and cannot export. It is
off by default and changes no data. `site_names_public` lists names that stay visible
and searchable for everyone, separated by semicolons, such as a town that has a site
record of its own.

The same page has three more options, all off by default: `site_names_searchable` (search by
a name the reader already knows), `site_places_restricted` with `site_places_public` (show
only the listed places) and `site_record_gate_locality_field` (hide the field with directions).

A site is an authority record with the entity type "Site", or one with a site record.
Adding a site in the browser with that type and an identifier is enough to protect it.

Not covered: files on disk (PDFs, finding aids, `sitemap.xml`) and spellings that are
not on the authority record. `php tests/SiteNameIndexTest.php` checks the rules, and
`data/english-words.txt` carries its own licence notice.

## Licence

AGPL-3.0-or-later. Copyright The Archive and Heritage Digital Commons Group (Pty) Ltd.
