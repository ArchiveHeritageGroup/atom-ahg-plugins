# 2026-12-23 Data Ingest: dcterms crosswalk

Requested by Dr Johan Pieterse: "ingest should use the dcterms crosswalk", as one more import method.

## What changed (ahgIngestPlugin)

- `IngestService::DCTERMS_CROSSWALK`: dcterms and DC 1.1 terms to the AtoM column each is saved in, following the OpenRiC draft crosswalk dcterms to RiC-O 1.1 (spec v0.64.0). Only columns the commit writes; publisher, contributor, type, language and the unmatched terms are left out on purpose.
- Upload accepts Dublin Core XML (oai_dc, RDF/XML, any wrapper): file type `dcterms`, one row per element holding DC children, `isPartOf` naming another record's identifier builds the tree.
- Auto-mapping maps CSV and Excel headers such as `dcterms:title`, `dc.creator` or a purl.org/dc URI through the same crosswalk.
- Defect fixed on the way: a creation event takes `creationDates` when `creatorDates` is empty. EAD and dcterms rows that named a creator lost their dates.
- The existing Dublin Core standard's extra fields (type, format, language, relation, coverage, contributor, publisher, rights, date) are offered at the Map step but never saved by the commit. Not changed here; noted for a decision.

## Checks

- `tests/dcterms_crosswalk_test.php` (CI): 49/49, including that every crosswalk column is one the commit saves.
- VM clean site: OAI-PMH oai_dc file (1 record) and RDF/XML file (2 records, child under parent) parsed, mapped, validated, committed and rolled back; fields, subject and place terms, creator with date checked in the database. Scripts in `stuff/function-tests/ingest-dcterms/` on the host.

## State

New capability: on branch `ingest-dcterms-20261223` (plugins and catalogue), unreleased until the feature freeze is lifted for it.
