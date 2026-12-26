# AHG Accession Manage

First-class accession management with intake queue, appraisal workflow, container tracking, rights inheritance, and multi-tenant isolation

| | |
|---|---|
| Machine name | `ahgAccessionManagePlugin` |
| Version | 2.0.1 |
| Category | browse |
| Licence | AGPL-3.0-or-later |
| Author | The Archive and Heritage Group |

## Features

- Accession browse via direct ES HTTP queries
- Browse facets, as in AtoM 2.11: narrow the list by acquisition type, resource type, processing status, processing priority, donor or creator. Counts leave out accessions hidden from you (for example another tenant's)
- Export CSV on the browse page (editors and administrators): exports every accession the browse is showing, across all pages, honouring the search, repository and facets. With nothing selected it exports all accessions, as base AtoM does. The file is built by a background job; the job management page shows progress and the download link. More than 60,000 matching accessions is refused with a request to narrow the filters
- Intake queue with status workflow (draft/submitted/under_review/accepted/rejected/returned)
- Configurable intake checklists with templates
- Accession timeline (chain-of-custody audit trail)
- File attachments (deed of gift, photos, correspondence)
- Formal appraisal with weighted scoring criteria and templates
- Heritage asset valuation history (GRAP 103/IPSAS 45)
- Portfolio valuation reporting
- Physical container tracking with barcode support
- Container item management with IO linking
- PREMIS-aligned rights management with inheritance to child IOs
- Per-repository accession numbering sequences
- Multi-tenant isolation (tenant_id on all tables)
- Provenance review (#259, from 4.0.0): ISAD(G) 3.2.3 and 3.2.4 proposed to linked descriptions from the accession's custodial history, sources and acquisition method; the editor accepts, edits or declines each at `/admin/accessions/provenance/:slug`; decisions kept with reviewer and time; later accession changes flag the description without changing it
- Offers and appraisal-out decisions (4.0.0, #262): an offer record before any accession, with an outcome (accepted, accepted in part, declined, referred, withdrawn); declined and referred need a reason and a decision-maker; an accepted offer becomes a linked accession; material not kept from an accession uses the same fields; search by donor and date, outcome report by reason over a period (CSV), retention schedule with disposal due date, RiC-O JSON-LD of the appraisal as a rico:Activity. Manage > Accession offers, `/admin/accessions/offers`
- CLI tasks: accession:intake, accession:report

## Requirements

| Component | Version |
|---|---|
| atom framework | `>=2.8.0` |
| atom | `>=2.8` |
| php | `>=8.1` |

## Depends on

- `ahgCorePlugin`

## Database tables

Creates 15 table(s):

- `accession_v2`
- `accession_intake_checklist`
- `accession_intake_template`
- `accession_timeline`
- `accession_attachment`
- `accession_appraisal`
- `accession_appraisal_criterion`
- `accession_appraisal_template`
- `accession_valuation_history`
- `accession_container`
- `accession_container_item`
- `accession_rights`
- `accession_rights_inherited`
- `accession_numbering_sequence`
- `accession_provenance_decision` (#259)
- `accession_config`
- `accession_offer` (4.0.0)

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
cd tmp-fetch && git sparse-checkout set ahgAccessionManagePlugin && cd ..
mv tmp-fetch/ahgAccessionManagePlugin ./ahgAccessionManagePlugin && rm -rf tmp-fetch

# 2. Apply the schema with the framework's installer. It stops on the first
#    error, reports it, and checks every declared table exists. Never use a
#    plain `mysql < install.sql`: it can stop half way without saying so.
cd <atom-root>
php atom-framework/bin/install-plugin-schema.php \
    --database=<database> --user=<user> --password=<password> --plugin=ahgAccessionManagePlugin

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

## Checks

- `php testing/offer-check.php` - offers and appraisal-out decisions: refusals, donor and date search, outcome report, disposal due date, RiC-O (in-memory SQLite)
- `php testing/browse-facets-check.php` - browse facets and the filtered CSV export, on in-memory SQLite with the search requests captured (no database, search server or Symfony needed)
- `php testing/provenance-check.php` - provenance proposals and decisions (#259), on in-memory SQLite (no database or Symfony needed)
