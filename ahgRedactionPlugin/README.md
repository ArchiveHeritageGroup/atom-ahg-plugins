# AHG Redaction Plugin

Manual visual redaction of digital objects: draw regions over a PDF or image, save them, and generate a redacted copy. The original file is never modified.

| | |
|---|---|
| Machine name | `ahgRedactionPlugin` |
| Version | 1.1.0 |
| Category | compliance |
| Licence | AGPL-3.0-or-later |
| Author | The Archive and Heritage Group |

## Requirements

| Component | Version |
|---|---|
| atom framework | `>=2.14.0` |
| atom | `>=2.8` |
| php | `>=8.1` |

## PDF and image requirements

- PDF redaction: Python 3 with PyMuPDF 1.23 or later (tested on 1.23.7, the
  Ubuntu 24.04 `python3-fitz` package, and on 1.27.2). Older PyMuPDF is refused
  with "PyMuPDF 1.23.0 or later is required" before anything is written.
- PyMuPDF releases whose `Page.apply_redactions()` has no `graphics` option
  (1.23.x) cannot remove vector drawing. On those, a document with vector
  drawing under a region (outlined text, a drawn signature) is refused as a
  whole, with no copy written; text and image pixels are removed as usual.
  1.27.2 removes vector drawing and has no such limit.
- Image redaction: the PHP GD extension (JPEG, PNG, GIF, WebP).

If any region cannot be applied, no redacted copy is kept or offered for
download. Check a server with `php ahgRedactionPlugin/tests/redaction-check.php
[path/to/atom-framework/vendor/autoload.php]`.

## Database tables

Creates 2 table(s):

- `redaction_region`
- `redaction_cache`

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
cd tmp-fetch && git sparse-checkout set ahgRedactionPlugin && cd ..
mv tmp-fetch/ahgRedactionPlugin ./ahgRedactionPlugin && rm -rf tmp-fetch

# 2. Apply the schema with the framework's installer. It stops on the first
#    error, reports it, and checks every declared table exists. Never use a
#    plain `mysql < install.sql`: it can stop half way without saying so.
cd <atom-root>
php atom-framework/bin/install-plugin-schema.php \
    --database=<database> --user=<user> --password=<password> --plugin=ahgRedactionPlugin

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
