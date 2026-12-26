# Records Management (File Plan)

Records-management file plan / classification scheme - a nested-set tree of classification nodes (function/series/file) with retention and disposal-action metadata. PSIS-parity port of the Heratio ahg-records-manage FilePlanService (#118). Email capture and full disposal/retention execution are follow-ups.

| | |
|---|---|
| Machine name | `ahgRecordsManagePlugin` |
| Version | 0.1.0 |
| Category | records-management |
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

## Database tables

Creates 4 table(s):

- `rm_fileplan_node`
- `rm_email_capture`
- `rm_record_fileplan` - the class a record was declared under (#258)
- `rm_function_mapping` - the class-to-function mapping log (#258)

## Functions as one entity (#258)

The ISDF function is the only function store. A file plan class points at it
(`rm_fileplan_node.function_object_id`); a class without a link inherits the
function of the nearest linked class above it.

- `/recordsManage/functionMapping` (administrators): link a class to an existing
  function, create a function from the class, or keep them apart. Each decision
  is logged with the link it replaced; class data is never changed or removed.
- Description pages show a "File plan and function" panel (display panel);
  editors declare the record under a class there (`POST /recordsManage/declare`).
- Retention and disposal stay on the class, plus the retention schedule with the
  same code where ahgExtendedRightsPlugin is installed; the function page shows
  them as the function's retention rule.
- Check: `php ahgRecordsManagePlugin/testing/function-link-check.php`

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
cd tmp-fetch && git sparse-checkout set ahgRecordsManagePlugin && cd ..
mv tmp-fetch/ahgRecordsManagePlugin ./ahgRecordsManagePlugin && rm -rf tmp-fetch

# 2. Apply the schema with the framework's installer. It stops on the first
#    error, reports it, and checks every declared table exists. Never use a
#    plain `mysql < install.sql`: it can stop half way without saying so.
cd <atom-root>
php atom-framework/bin/install-plugin-schema.php \
    --database=<database> --user=<user> --password=<password> --plugin=ahgRecordsManagePlugin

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
