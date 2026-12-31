# AHG Reparative Description Review Plugin

Harmful-language review of archival descriptions. A term list (a small sourced
starter list ships; administrators add, edit and switch off terms), a scan run
from the command line, a review queue, and a log of every decision. No
description is changed automatically: a reviewer saves a revision or a context
note, and the description changes only when a reviewer applies the revision,
with a reason. The text as it stood before the first decision is kept.

| | |
|---|---|
| Machine name | `ahgReparativeDescriptionPlugin` |
| Version | 0.1.0 |
| Category | compliance |
| Licence | AGPL-3.0-or-later |

Parity twin of Heratio issue 1862 (atom-ahg-plugins#274).

## Database tables

`reparative_term`, `reparative_scan_run`, `reparative_match`,
`reparative_review`, `reparative_decision` (see `database/install.sql`).

## Use

- Scan: `php symfony reparative:scan` (all) or `--root-id=<id>` (one record and
  everything below it). Schedule it weekly with cron; decisions already taken
  are kept.
- Queue: Manage > Reparative description review (`/admin/reparative`), editors
  and administrators, limited to records the user may edit and read.
- Term list and AI setting: `/admin/reparative/terms`, administrators only.
- AI suggestions: off by default; only through the AHG AI gateway client; never
  for records excluded from AI use; logged as suggestions and never applied.
- Public context notes appear under the heading of the description page.

## Starter list

The starter list is a starting point only. Review it with the communities
concerned and with subject experts before relying on it. Each entry names its
source.

## Check

`php ahgReparativeDescriptionPlugin/tests/scanner-check.php` (no database).

## Licence

AGPL-3.0-or-later. Copyright The Archive and Heritage Digital Commons Group (Pty) Ltd.
