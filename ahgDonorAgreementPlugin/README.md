# Donor Agreement Management

Donor Agreement Management with contract uploads, reminders, and rights tracking

| | |
|---|---|
| Machine name | `ahgDonorAgreementPlugin` |
| Version | 1.3.7 |
| Category | rights |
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

- `ahgExtendedRightsPlugin`

## Database tables

Creates 11 table(s):

- `agreement_rights_vocabulary`
- `agreement_type`
- `donor_agreement`
- `donor_agreement_i18n`
- `donor_agreement_reminder`
- `donor_agreement_right`
- `donor_agreement_restriction`
- `donor_agreement_document`
- `donor_agreement_accession`
- `donor_agreement_record`
- `donor_agreement_history`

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
cd tmp-fetch && git sparse-checkout set ahgDonorAgreementPlugin && cd ..
mv tmp-fetch/ahgDonorAgreementPlugin ./ahgDonorAgreementPlugin && rm -rf tmp-fetch

# 2. Apply the schema with the framework's installer. It stops on the first
#    error, reports it, and checks every declared table exists. Never use a
#    plain `mysql < install.sql`: it can stop half way without saying so.
cd <atom-root>
php atom-framework/bin/install-plugin-schema.php \
    --database=<database> --user=<user> --password=<password> --plugin=ahgDonorAgreementPlugin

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

## Reminders and expiry (daily task)

Reminders added on an agreement are emailed by the `donor:reminders` task,
not by the web page. On or after a reminder's date it sends the reminder to
the address(es) in its notify field (several may be separated by commas or
semicolons; invalid ones are skipped), then marks it sent so it goes once.
A reminder more than 30 days overdue (for example when the task is first
scheduled) is not emailed: it is marked missed and recorded in the history.
The same run sets every Active agreement whose expiry date has passed to
Expired. Both are recorded in the agreement history. Mail goes through the
AHG email settings (`ahgCorePlugin` EmailService).

```bash
cd <atom-root>
php atom-framework/bin/atom donor:reminders --dry-run   # report only
php atom-framework/bin/atom donor:reminders
```

Run it daily from cron, for example in `/etc/cron.d/<instance>`:

```
15 7 * * * www-data cd <atom-root> && php atom-framework/bin/atom donor:reminders
```

Without the cron entry no reminder is ever emailed and lapsed agreements
stay Active.

## Licence

AGPL-3.0-or-later. Copyright The Archive and Heritage Digital Commons Group (Pty) Ltd.
