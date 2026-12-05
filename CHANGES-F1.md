# Audit F1 - GRAP panels read heritage_asset

Decision (Dr Johan Pieterse): GRAP heritage-asset panels read the existing
`heritage_asset` table owned by ahgHeritageAccountingPlugin, not the never-created
`grap_heritage_asset` (on PSIS a placeholder view returning literal 1s) or
`grap_spectrum_procedure_link`. No grap_* tables added.

Lookup used everywhere: `information_object_id = :id OR object_id = :id`, newest
row first (heritage_asset links on information_object_id; object_id is usually NULL).
Every PHP reader checks `DB::schema()->hasTable('heritage_asset')` first, so the
panel hides itself when the plugin's tables are not installed.

## Files changed

- `ahgMuseumPlugin/modules/museum/actions/indexAction.class.php` - getGrapData() reads
  heritage_asset (+ heritage_asset_class name), hasTable guard, logs swallowed errors.
- `ahgMuseumPlugin/modules/museum/templates/indexSuccess.php` - removed the template's own
  grap_heritage_asset query (it overwrote the action's data); panel uses the action's
  $grapData; columns remapped; section edit link pointed at a non-existent `grap/edit`
  module, now `heritageAccounting/editByObject`; added pending/derecognised labels.
- `ahgMuseumPlugin/modules/cco/actions/objectComparisonAction.class.php` - insurance value
  and valuation date read heritage_asset via a cached getHeritageAsset() with hasTable guard.
- `ahgSpectrumPlugin/modules/spectrum/actions/actions.class.php` - executeIndex: removed an
  unused grap_heritage_asset query (indexSuccess never showed it). grapDashboard: hasTable
  guard and object_id fallback; export read non-existent `current_value`/`valuation_date`,
  now `current_carrying_amount`/`last_valuation_date`. Removed executeGrapSpectrumLink: it
  wrote and read grap_spectrum_procedure_link, had no route reference, no template, and no
  heritage_* table holds procedure-to-asset links.
- `ahgSpectrumPlugin/modules/spectrum/templates/grapDashboardSuccess.php` - dropped the
  "Asset number" row (no such column).
- `ahgRicExplorerPlugin/tools/ric_extractor_v5.py` - GRAP extraction reads heritage_asset
  joined to heritage_asset_class; missing columns selected as NULL so they drop out.

## Column mapping (grap_heritage_asset -> heritage_asset)

| Old | New |
| --- | --- |
| initial_recognition_value | initial_carrying_amount |
| initial_recognition_date | recognition_date |
| asset_class | heritage_asset_class.name via asset_class_id |
| acquisition_method_grap | acquisition_method |
| cost_of_acquisition | acquisition_cost |
| last_revaluation_date | last_valuation_date |
| revaluation_amount | last_valuation_amount |
| insurance_coverage_actual | insurance_value |
| heritage_significance_rating | heritage_significance |
| restrictions_use_disposal | restrictions_on_use + restrictions_on_disposal |
| current_value (export) | current_carrying_amount |
| valuation_date (export) | last_valuation_date |
| object_id | information_object_id, then object_id |

Same name in both: recognition_status, recognition_status_reason, measurement_basis,
fair_value_at_acquisition, depreciation_policy, useful_life_years, residual_value,
accumulated_depreciation, valuation_method, valuer_credentials, insurance_expiry_date.

## Fields dropped (no heritage_asset column)

asset_number, gl_account_code, cost_center, fund_source, depreciation_method (the
method is held in depreciation_policy), conservation_commitments, risk_level,
insurance_coverage_required (heritage_asset has only an insurance_required flag),
and the whole GRAP-procedure link feature.

## Left alone, for follow-up

- `ahgMuseumPlugin/modules/cco/templates/indexSuccess.php` has a large GRAP panel using
  the old keys, but no action renders that template (cco index forwards to provenance)
  and nothing sets its $grapData. Dead; not edited.
- `ahgHeritageAccountingPlugin/lib/Extensions/Grap/` (GrapService, CreateGrapTables,
  README) creates and uses grap_* tables but nothing outside that folder calls it.
  Not a panel; not edited. Candidate for removal.
- `ahgSpectrumPlugin/lib/Outcomes/HeritageRevaluationOutcome.class.php` and
  `spectrum/templates/indexSuccess.php` mention grap_heritage_asset in comments only.
- `ahgAPIPlugin/docs/technical/02-architecture.md` lists grap_heritage_asset and
  grap_valuation as API tables; not verified against the API code, not edited.

Checks: php -l clean on all changed PHP files; py_compile clean on the extractor.
Not run against a database (read access was refused).
