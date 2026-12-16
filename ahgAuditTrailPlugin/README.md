# ahgAuditTrailPlugin for AtoM 2.10

Comprehensive audit trail logging plugin for AtoM 2.10 Laravel rebuild.

## Features
- Full CRUD action logging
- Authentication event tracking
- Download/access logging
- Security classification tracking
- POPIA/NARSSA compliance
- Statistics dashboard
- Export to CSV/JSON

## Installation

1. Extract to `plugins/ahgAuditTrailPlugin`
2. Run database migration: `php atom-framework/bin/install-plugin-schema.php --database=<database> --user=<user> --password=<password> --plugin=ahgAuditTrailPlugin` (from the AtoM root)
3. Enable in `apps/qubit/config/settings.yml`
4. Clear cache: `php symfony cc`

## Usage

Access via Admin menu: **Admin → Audit Trail**

## Retention

Audit Trail Settings has a Retention section: when it is switched on, entries
older than the set number of days (default 365) are deleted once a day by:

```bash
php atom-framework/bin/atom audit:retention            # report only
php atom-framework/bin/atom audit:retention --apply    # delete
```

Schedule it daily (`15 2 * * *`). `--export=DIR` keeps a gzipped copy of what is
deleted; `--days=N` overrides the setting. The hash chain stays verifiable: the
cut point is recorded in `ahg_audit_chain_state` and `audit:chain` checks from
there. Existing sites need `database/migrations/2026_12_16_audit_retention.sql`.

## Author

The Archive and Heritage Group (Pty) Ltd
