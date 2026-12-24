# ahgRicLensPlugin - contextual lenses

Contextual lenses after the OpenRiC CDKR framework (https://openric.org/cdkr/), atom-ahg-plugins#236.

**Preview** in 4.0.0: new installs leave it off; an administrator switches it on per site in Admin > Plugins.

Editors and administrators make, change, share and delete lenses. Any reader may run a lens shared with them, always under their own read rights. Donors and rights holders are never followed, and the RiC-O relation mapping in the help was approved by Dr Johan Pieterse on 24 December 2026.

A lens names starting points (descriptions, authority records, repositories, places, events), the RiC-O 1.1 relations to follow, the direction, a depth of 0 to 3, the entity types it selects, the assertion kinds and review statuses that count, and its limits. Each run is a bounded breadth-first traversal over AtoM's own tables, checked by the reader's own read rights before any entity or relation is followed, counted or named, and kept as a result (manifest plus SHA-256 checksum) shown as an SVG graph and accessible tables. A kept result is checked again against the reader and the catalogue each time it is shown. Nothing a lens does writes to a description.

- Definition grammar: RelaRiC's `lens-definition.schema.json`, schema version 1 (exchangeable). Unknown fields, relations, classes and terms are refused; version 2 (time and place) is refused as unsupported.
- Which AtoM data stands for which RiC-O property: `lib/Lens/LensVocabulary.php`, and nowhere else.
- Read checks: `lib/Lens/LensAccess.php`, which calls the framework's `RecordAccess` and `SearchAccessFilterService` and AtoM's `QubitAcl`; it copies none of them.
- Tables: `ric_lens`, `ric_lens_revision`, `ric_lens_execution`, `ric_lens_result` (`database/install.sql`).
- Routes: `/ricLens`, `/ricLens/new`, `/ricLens/save`, `/ricLens/find`, `/ricLens/{uuid}` (+ `/edit`, `/run`, `/share`, `/delete`, `/definition.json`), `/ricLens/result/{uuid}` (+ `/manifest.json`).
- Help: `docs/contextual-lenses-user-guide.md`.
- Check: `php ahgRicLensPlugin/testing/lens-check.php` (in-memory SQLite, real framework access services).

Why a plugin of its own rather than part of ahgRicExplorerPlugin: the lens has its own tables, screens and routes, shares no code with the explorer (its read checks come from the framework), reads AtoM's tables rather than the Fuseki triplestore the explorer is built around, and can be switched on or off by itself.
