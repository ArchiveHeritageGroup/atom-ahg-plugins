# ISDF Function Manage

ISDF function browse, view, edit, and delete management using Laravel Query Builder

| | |
|---|---|
| Machine name | `ahgFunctionManagePlugin` |
| Version | 1.0.0 |
| Category | browse |
| Licence | AGPL-3.0-or-later |
| Author | The Archive and Heritage Group |

## Functions as one entity (#258)

The function page lists the agents that perform the function (with dates; base
AtoM's relation table, so links made in the base ISDF form are the same links),
its records (related descriptions and records declared under its file plan
classes, filtered to what the reader may see), its file plan position and
retention rule (with ahgRecordsManagePlugin), and the mandates that govern it
(with ahgMandatePlugin). Editors link and unlink agents on the page
(`POST /function/:slug/agents`). An authority record page gains a "Functions
performed" panel with dates.

RiC-O: `/function/:slug/ric` exports the function as a `rico:ActivityType`, the
activity of that type (`rico:Activity`, `rico:hasActivityType`) performed by its
agents (`rico:isOrWasPerformedBy`, dated `rico:PerformanceRelation`), documented
by its records (`rico:documents`) and regulated by its mandates.

Check: `php ahgFunctionManagePlugin/testing/function-context-check.php`

## Requirements

| Component | Version |
|---|---|
| atom framework | `>=1.0.0` |
| atom | `>=2.8` |
| php | `>=8.1` |

## Depends on

- `ahgCorePlugin`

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
cd tmp-fetch && git sparse-checkout set ahgFunctionManagePlugin && cd ..
mv tmp-fetch/ahgFunctionManagePlugin ./ahgFunctionManagePlugin && rm -rf tmp-fetch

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
