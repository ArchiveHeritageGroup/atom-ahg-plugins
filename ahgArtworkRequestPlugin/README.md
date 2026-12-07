# Artwork Request

Staff requests to place artworks in offices and shared spaces. Captures the request, checks availability, notifies the responsible staff and records the decision - the conversation itself stays with people.

| | |
|---|---|
| Machine name | `ahgArtworkRequestPlugin` |
| Version | 0.3.1 |
| Category | collection_management |
| Licence | AGPL-3.0-or-later |
| Author | The Archive and Heritage Group |

## Who sees what

A request page shows the requester's name, email address and office, so it opens only for the requester, for active approvers, and for users with the editor or administrator credential. Anyone else gets "not found", the same as for a request that does not exist.

While filling in the form, a requester sees only that a work is busy and between which dates. Who asked for it, and the request number, are shown to reviewers only.

## Requirements

| Component | Version |
|---|---|
| atom | `>=2.9` |
| php | `>=8.1` |

## Depends on

- `ahgCorePlugin`

## Database tables

Creates 4 table(s):

- `artwork_request`
- `artwork_request_object`
- `artwork_request_approver`
- `artwork_request_log`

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
cd tmp-fetch && git sparse-checkout set ahgArtworkRequestPlugin && cd ..
mv tmp-fetch/ahgArtworkRequestPlugin ./ahgArtworkRequestPlugin && rm -rf tmp-fetch

# 2. Apply the schema with the framework's installer. It stops on the first
#    error, reports it, and checks every declared table exists. Never use a
#    plain `mysql < install.sql`: it can stop half way without saying so.
cd <atom-root>
php atom-framework/bin/install-plugin-schema.php \
    --database=<database> --user=<user> --password=<password> --plugin=ahgArtworkRequestPlugin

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
