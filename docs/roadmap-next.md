# AHG Extensions for AtoM (PSIS): stable line and roadmap for next

Prepared 23 December 2026. Status: APPROVED by Dr Johan Pieterse on 23 December 2026. The `next` branch was created the same day.

Covers the plugins (atom-ahg-plugins), the framework (atom-framework) and the help catalogue (atom-extensions-catalog). The base stays stock AtoM and permanently locked: nothing in this roadmap patches or shadows it.

## Progress (updated 29 December 2026)

Each item links to the issue that holds its requirements: [atom-ahg-plugins](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues) unless marked "catalogue" ([atom-extensions-catalog](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues)). Items with no issue link to the section of this roadmap that sets them out. "Completed" means built and tested on the major branch `atom-plugins-4`; nothing here reaches PSIS or a client site before the 4.0.0 release at the end of March 2027.

### Completed new functionality

#### Release line and Dublin Core import

| Item | Requirements | Where |
|------|-------|-------|
| Major branches and release tooling T1 to T5 | [section 5](#5-tooling-changes-needed) | all three repositories |
| Dublin Core XML upload in Data Ingest | [section 3.2](#32-monthly-objectives) | ahgIngestPlugin |
| dcterms and dc column headers in CSV and Excel mapped through the dcterms crosswalk | [section 3.2](#32-monthly-objectives) | ahgIngestPlugin |

: Completed: release line and Dublin Core import

#### Museum procedures (gaps from the Mimsy XG assessment)

| Item | Requirements | Where |
|------|-------|-------|
| Insurance and indemnity form, with renewals on the dashboard | [#239](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/239) | museum procedures plugin |
| Conservation treatment form, started from a condition check | [#240](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/240) | museum procedures plugin |
| Emergency plan: salvage priorities by location, contacts, printable plan | [#241](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/241) | museum procedures plugin |
| Loss and damage form | [#242](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/242) | museum procedures plugin |
| Documentation planning form and backlog | [#243](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/243) | museum procedures plugin |
| Collections review with scores, feeding deaccession | [#244](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/244) | museum procedures plugin |
| Object exit form | [#245](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/245) | museum procedures plugin |
| Inventory rounds and the not-found list | [#246](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/246) | museum procedures plugin |
| Use of collections form | [#247](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/247) | museum procedures plugin |
| Automated tests for the procedures plugin (134 checks in CI) | [#248](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/248) | museum procedures plugin |

: Completed: museum procedures

The ten museum issues were closed as completed on 24 December 2026 (decided by Dr Pieterse). The forms ship in the March 2027 release; they are not on the stable 3.121.x line before then.

### Still outstanding

| Item | Requirements | Planned | State |
|------|-------|---------|-------|
| Finalise the Stable, Preview and Deprecated lists (2.3, 2.4) | [2.3](#23-proposed-preview), [2.4](#24-proposed-deprecated-notice-from-now-removed-no-earlier-than-50) | December 2026 | Proposed, not final |
| 2.11 readiness: Elasticsearch 8, imagick, MySQL, base patches | catalogue [#316](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/316) | January 2027 | In progress; connection helper done; upstream 2.11 still not tagged |
| 2.11 fixes on screens we replace | catalogue [#317](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/317) | January 2027 | In progress; 12 of 17 items ported or settled |
| Preview mechanics in the Plugin Manager (T6) | [section 5](#5-tooling-changes-needed) (T6) | January 2027 | DONE 28 Dec 2026 on atom-plugins-4 and atom-framework-3: `maturity` set on the 15 Preview plugins and ahgFtpPlugin (Deprecated), badges and legend in the Plugin Manager, Maturity column in `extension:discover`, install leaves Preview off and never switches one off |
| Single sign-on, SAML and OIDC | [#200](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/200) | February 2027 | Built earlier; live test against a real identity provider waiting |
| GLAM MCP: PSIS API readiness | [#218](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/218) | February 2027 | Closed 24 Dec 2026: built on atom-plugins-4; the access-rule fixes released on main in v3.121.337 |
| Language lists limited to the 12 official South African languages | catalogue [#235](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/235) | February 2027 | Not started |
| Vision-model OCR through the AI gateway | [#194](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/194) | March 2027 | Built on atom-plugins-4 (24 Dec 2026). Gateway test passed 29 Dec 2026 on a stock-base VM site, 7/7 (run 1 had found no `bin/atom` route for `ai:ocr`, `ai:grounded-entities`, `ai:gazetteer-load`; fixed ce92f1746). Word match Tesseract / vision: easy 100/100, mid 96/100, hard 20/100; no-key fallback says so |
| Collection cross-referencing | [#196](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/196) | March 2027 | Steps 1 to 3 released in v3.121.144; name extraction and the GeoNames review list built on atom-plugins-4 (24 Dec 2026) |
| AGM wish list umbrella | [#193](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/193) | - | Storage locations released in v3.111.0 to v3.115.0, CAAIS and the accession repository link in v3.118.0; the 2020 carry-over items are all closed (#199 to #211). Closed 24 Dec 2026; #200 and #213 continue on their own |
| CDKR Contextual Lens | [#236](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/236) | March 2027 | Built on atom-plugins-4 (24 Dec 2026) as ahgRicLensPlugin, Preview; editors and administrators make lenses, donors kept out, relation mapping approved by Dr Pieterse 24 Dec 2026 |
| Accession provenance proposals | [#259](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/259) | March 2027 | Built on atom-plugins-4 (26 Dec 2026); archivist accepts, edits or declines each proposal, decisions logged |
| Offers and non-acquisition decisions | [#262](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/262) | March 2027 | Built on atom-plugins-4 (26 Dec 2026): Manage > Accession offers, decisions report, disposal due list |
| Mandates as linked records | [#261](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/261) | March 2027 | Built on atom-plugins-4 (26 Dec 2026) as ahgMandatePlugin; ISAAR mandate text can be turned into links |
| Places with name history | [#260](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/260) | March 2027 | Built on atom-plugins-4 (26 Dec 2026) as ahgPlacePlugin; the main search box matches a place's other names since v3.121.353 (main) |
| Functions as one entity | [#258](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/258) | March 2027 | Built on atom-plugins-4 (26 Dec 2026): file plan classes point at the ISDF function, mapping step for existing classes. VM-tested 28 Dec 2026 (18/18): the RiC-O record export names each function by the address of its own RiC-O; editors can declare a record, contributors and guests cannot, the file plan stays administrators only |
| Reparative description review | [#274](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/274) | March 2027 | Approved by Dr Pieterse 27 Dec 2026; to be built on atom-plugins-4 as its own plugin, Preview |
| Transfer offer and selection | [#268](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/268) | March 2027 | Approved by Dr Pieterse 27 Dec 2026 (priority 2); to be built on atom-plugins-4, Preview |
| Decision records | [#264](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/264) | March 2027 | Approved by Dr Pieterse 27 Dec 2026 (priority 2); to be built on atom-plugins-4, Preview |
| Provable archive | [#263](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/263) | March 2027 | Approved by Dr Pieterse 27 Dec 2026 (priority 2); to be built on atom-plugins-4, Preview |
| Africa first: cross-language search and reviewed translations | [#265](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/265) | March 2027 | Approved by Dr Pieterse 27 Dec 2026 (priority 2); to be built on atom-plugins-4, Preview |
| Africa first: community and Indigenous vocabularies | [#267](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/267) | March 2027 | Approved by Dr Pieterse 27 Dec 2026 (priority 2); to be built on atom-plugins-4, Preview |
| Africa first: text-to-speech in African languages (GPU capacity permitting) | [#266](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/266) | March 2027 | Approved by Dr Pieterse 27 Dec 2026 (priority 2); to be built on atom-plugins-4, Preview |
| 3D and immersive set: AR, kiosk window, hologram export, headset mode, depth pop-out | [#269](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/269), [#270](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/270), [#271](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/271), [#272](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/272), [#273](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/273) | 4.x minor after March 2027 | Approved by Dr Pieterse 27 Dec 2026 (priority 3); after 4.0.0, once the Heratio twins prove the approach |
| Mobile field cataloguing (offline web app): photo in situ, attach to find, context or site, phone GPS with its accuracy | catalogue [#307](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/307) | March 2027 | Approved by Dr Pieterse 29 Dec 2026; scoping (capture scope, field identity, offline sign-in, which entity holds the position) |
| Native mobile app for archaeological and rock art field work, on the same API as #307 | catalogue [#308](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/308) | March 2027 | Approved by Dr Pieterse 29 Dec 2026; API side (device keys, idempotent upload, sync) first, app after #307 proves the workflow |
| Full embargo enforcement on every access path | catalogue [#252](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/252) | March 2027 | Approved by Dr Pieterse 29 Dec 2026 (was parked). In progress: the restricted-files test now covers every access path (record pages, files, IIIF, search, CSV, REST and GraphQL APIs, linked data, labels, heritage and discovery search, RiC explorer, OAI, metadata export); first run 29 Dec 2026 on a stock-base VM site, all four roles; fixes for what it found go to `main` first |
| Heratio standalone full-page rendering (WP7), identical to the Symfony pages | catalogue [#253](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/253) | March 2027 | Approved by Dr Pieterse 29 Dec 2026 (was parked); stays on the Symfony fallback for any page not yet identical |
| Redaction: prove ahgRedactionPlugin (role test, redacted copy really drops the content), then Stable and on PSIS | [#276](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/276) | March 2027 | Opened 29 Dec 2026 from the product comparison; plugin exists, never installed on PSIS |
| SharePoint: dashboard counts, column mapping editor, subscriptions list, live tenant test | [#282](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/282) | March 2027 | ahgSharePointPlugin; Added by Dr Pieterse 29 Dec 2026 |
| Exhibition space builder: live-data simulation and guided-tour audio upload | [#283](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/283) | March 2027 | ahgExhibitionPlugin; Added by Dr Pieterse 29 Dec 2026 |
| Multi-tenant: per-tenant uploads, search indices and caches, cross-tenant leak tests | [#284](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/284) | March 2027 | ahgMultiTenantPlugin (Preview); Added by Dr Pieterse 29 Dec 2026 |
| Library KBART sync delta between runs | [#286](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/286) | March 2027 | Built on atom-plugins-4 (29 Dec 2026): added and removed counts per fetch, tests/kbart-delta.php |
| Repository theme upload: PNG conversion (defect, fixed on `main` first) | [#285](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/285) | March 2027 | Not a defect (29 Dec 2026): uploads are PNG only; the TODO is from stock AtoM; issue to be closed |
| NARSSA disposal onto 4.0.0, with shared-storage handling | [#287](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/287) | March 2027 | Built on branch narssa-disposal-20261201; Added by Dr Pieterse 29 Dec 2026 |
| Ask the Archive: Elasticsearch keyword search | [#288](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/288) | March 2027 | ahgChatbotPlugin; plan of 7 Oct 2026; Added by Dr Pieterse 29 Dec 2026 |
| Grid editing of many descriptions | [#289](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/289) | March 2027 | From the catalogue roadmap (9 Nov 2026); Added by Dr Pieterse 29 Dec 2026 |
| Archival tree: drag and drop to a new parent, Move form kept | [#290](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/290) | March 2027 | From the catalogue roadmap (9 Nov 2026); Added by Dr Pieterse 29 Dec 2026 |
| Search: regular expressions and a documented query syntax | [#291](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/291) | March 2027 | From the catalogue roadmap (9 Nov 2026); Added by Dr Pieterse 29 Dec 2026 |
| Search: explainable ranking panel | [#292](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/292) | March 2027 | From the closed #198; Added by Dr Pieterse 29 Dec 2026 |
| Batch edit: roll back as one step | [#293](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/293) | March 2027 | From the closed #198; Added by Dr Pieterse 29 Dec 2026 |
| Outbound HTTP policy | [#294](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/294) | March 2027 | From the closed #198; Added by Dr Pieterse 29 Dec 2026 |
| Named-entity recognition in Afrikaans, isiZulu and Sesotho | [#295](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/295) | March 2027 | Through the AI gateway; Added by Dr Pieterse 29 Dec 2026 |
| Discussion threads on records | [#296](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/296) | March 2027 | Added by Dr Pieterse 29 Dec 2026 |
| Self-service hosted platform | catalogue [#338](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/338) | March 2027 | Needs the multi-tenant or one-instance-per-client decision first; Added by Dr Pieterse 29 Dec 2026 |
| JSON-LD export | [#297](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/297) | March 2027 | Was parked; Added by Dr Pieterse 29 Dec 2026 |
| Library interchange: Z39.50 server, BIBFRAME import, FRBR | catalogue [#337](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/337) | March 2027 | Z39.50 server (v3.48.0) and FRBR grouping exist and need proving; BIBFRAME import to build; added by Dr Pieterse 29 Dec 2026 |
| Archivematica integration | catalogue [#42](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/42) | March 2027 | Was parked; Added by Dr Pieterse 29 Dec 2026 |
| Mobile PWA | catalogue [#47](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/47) | March 2027 | Merged into #307 (29 Dec 2026) |
| Standalone Preservica converter tool | catalogue [#77](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/77) | March 2027 | Was parked; Added by Dr Pieterse 29 Dec 2026 |
| Scan into AtoM with Active Directory | catalogue [#124](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/124) | March 2027 | Was parked; Added by Dr Pieterse 29 Dec 2026 |
| HTR vital records extraction | catalogue [#168](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/168) | March 2027 | Was parked; Added by Dr Pieterse 29 Dec 2026 |
| Site names: authority records that identify the site | catalogue [#310](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/310) | March 2027 | Needs the client decision; defect side on `main`; Added by Dr Pieterse 29 Dec 2026 |
| WCAG 2.1 AA screen-reader pass by a person | [#249](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/249) | March 2027 | Conformance, released on `main` as found; Added by Dr Pieterse 29 Dec 2026 |
| Deprecation warnings on admin pages | [2.4](#24-proposed-deprecated-notice-from-now-removed-no-earlier-than-50) | March 2027 | Not started |
| Release readiness: cut-off 12 March, clean installs, role tests, upgrade rehearsal, help, notes | [section 3.2](#32-monthly-objectives) | March 2027 | Not started |

: Outstanding for the March 2027 release (plugins 4.0.0, framework 3.0.0)

## Issues in this roadmap

Every issue the roadmap names, with a link to it on GitHub. The Status badge is read live from GitHub each time this page is shown, so it always says whether the issue is open or closed. Work column as of 23 December 2026.

### In scope for the March 2027 release (plugins 4.0.0, framework 3.0.0)

| Issue | Title | Repository | Status | Work |
|---|---|---|---|---|
| [#239](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/239) | Museum procedures: insurance and indemnity form (twin of heratio#1822) | plugins | [![#239 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/239)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/239) | Built on atom-plugins-4; closed 24 Dec 2026; ships in 4.0.0 |
| [#240](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/240) | Museum procedures: conservation treatment form (twin of heratio#1823) | plugins | [![#240 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/240)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/240) | Built on atom-plugins-4; closed 24 Dec 2026; ships in 4.0.0 |
| [#241](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/241) | Museum procedures: emergency plan (twin of heratio#1824) | plugins | [![#241 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/241)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/241) | Built on atom-plugins-4; closed 24 Dec 2026; ships in 4.0.0 |
| [#242](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/242) | Museum procedures: loss and damage report (twin of heratio#1825) | plugins | [![#242 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/242)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/242) | Built on atom-plugins-4; closed 24 Dec 2026; ships in 4.0.0 |
| [#243](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/243) | Museum procedures: documentation planning record (twin of heratio#1826) | plugins | [![#243 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/243)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/243) | Built on atom-plugins-4; closed 24 Dec 2026; ships in 4.0.0 |
| [#244](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/244) | Museum procedures: collections review (twin of heratio#1827) | plugins | [![#244 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/244)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/244) | Built on atom-plugins-4; closed 24 Dec 2026; ships in 4.0.0 |
| [#245](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/245) | Museum procedures: object exit record | plugins | [![#245 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/245)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/245) | Built on atom-plugins-4; closed 24 Dec 2026; ships in 4.0.0 |
| [#246](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/246) | Museum procedures: inventory not-found flag and inventory round | plugins | [![#246 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/246)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/246) | Built on atom-plugins-4; closed 24 Dec 2026; ships in 4.0.0 |
| [#247](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/247) | Museum procedures: use of collections workflow and record | plugins | [![#247 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/247)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/247) | Built on atom-plugins-4; closed 24 Dec 2026; ships in 4.0.0 |
| [#248](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/248) | Museum procedures plugin: automated tests | plugins | [![#248 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/248)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/248) | Built on atom-plugins-4; closed 24 Dec 2026; ships in 4.0.0 |
| [#316](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/316) | AtoM 2.11 readiness: Elasticsearch 8, imagick, MySQL and the base patches | catalogue | [![#316 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/316)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/316) | In progress |
| [#317](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/317) | Upstream AtoM 2.11 fixes to port into our overrides | catalogue | [![#317 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/317)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/317) | In progress |
| [#200](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/200) | Single sign-on: SAML / OIDC login (LDAP already exists) | plugins | [![#200 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/200)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/200) | Built; live test with a real identity provider waiting |
| [#218](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/218) | GLAM MCP: PSIS API readiness (parity twin of Heratio GLAM MCP issue) | plugins | [![#218 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/218)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/218) | Built on atom-plugins-4 (24 Dec 2026); the access-rule fixes released on main in v3.121.337 |
| [#235](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/235) | Restrict language/culture lists to the 12 official South African languages | catalogue | [![#235 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/235)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/235) | Not started |
| [#194](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/194) | ahgAIPlugin: vision-model OCR engine via the AI gateway, Tesseract as cross-check (parity twin of heratio#1522) | plugins | [![#194 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/194)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/194) | Built on atom-plugins-4 (24 Dec 2026); live test through the AI gateway still to do |
| [#196](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/196) | Collection cross-referencing: same-story detection, grounded entities, gazetteer check, offline explorer export, duplicate-leaf QA (parity twin of heratio#1524) | plugins | [![#196 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/196)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/196) | Steps 1 to 3 released in v3.121.144; the rest built on atom-plugins-4 (24 Dec 2026) |
| [#193](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/193) | AtoM Foundation AGM 2026 wish list - gap review (parity twin of heratio#1514): nested storage locations, CAAIS, SSO, accessibility | plugins | [![#193 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/193)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/193) | Storage and CAAIS released (v3.111.0 to v3.118.0); closed 24 Dec 2026; #200 and #213 continue on their own |
| [#236](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/236) | CDKR: Contextual Lens (parity twin of heratio#1798) | plugins | [![#236 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/236)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/236) | Approved by Dr Pieterse 24 Dec 2026; being built on atom-plugins-4 (started 24 Dec 2026) |
| [#259](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/259) | Accession provenance carried into the description: propose ISAD(G) 3.2.3 and 3.2.4, archivist confirms (parity twin of heratio#1846) | plugins | [![#259 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/259)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/259) | Approved by Dr Pieterse 26 Dec 2026; being built on atom-plugins-4 (started 26 Dec 2026) |
| [#262](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/262) | Record declined offers and appraisal-out decisions (non-acquisition) as records (parity twin of heratio#1849) | plugins | [![#262 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/262)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/262) | Approved by Dr Pieterse 26 Dec 2026; being built on atom-plugins-4 (started 26 Dec 2026) |
| [#274](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/274) | Reparative description review: harmful-language scan, review queue, original kept, decisions recorded (parity twin of heratio#1862) | plugins | [![#274 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/274)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/274) | Approved by Dr Pieterse 27 Dec 2026; to be built on atom-plugins-4 |
| [#263](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/263) | Provable archive: record AI history panel, portable evidence bundle and stand-alone verifier (parity twin of heratio#1850), later enhancement | plugins | [![#263 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/263)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/263) | Approved by Dr Pieterse 27 Dec 2026; planned for atom-plugins-4 |
| [#264](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/264) | Decision records: capture, classify and keep the records of automated decisions made by other systems (parity twin of heratio#1851), later enhancement | plugins | [![#264 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/264)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/264) | Approved by Dr Pieterse 27 Dec 2026; planned for atom-plugins-4 |
| [#265](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/265) | Africa first: cross-language search and reviewed translations of descriptions in African languages (parity twin of heratio#1852), later enhancement | plugins | [![#265 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/265)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/265) | Approved by Dr Pieterse 27 Dec 2026; planned for atom-plugins-4 |
| [#266](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/266) | Africa first: listen to descriptions and transcriptions (text-to-speech in African languages) (parity twin of heratio#1853), later enhancement | plugins | [![#266 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/266)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/266) | Approved by Dr Pieterse 27 Dec 2026; planned for atom-plugins-4 |
| [#267](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/267) | Africa first: community and Indigenous vocabularies alongside standard subject headings, ICIP-aware (parity twin of heratio#1854), later enhancement | plugins | [![#267 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/267)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/267) | Approved by Dr Pieterse 27 Dec 2026; planned for atom-plugins-4 |
| [#268](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/268) | Transfer offer and selection: department manifest, archive ticks items to take on, transfer and ingest (parity twin of heratio#1855), later enhancement | plugins | [![#268 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/268)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/268) | Approved by Dr Pieterse 27 Dec 2026; planned for atom-plugins-4 |
| [#269](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/269) | 3D: floating presentation mode, scroll-in, and View in your room (AR) on desktop via QR code (parity twin of heratio#1856), later enhancement | plugins | [![#269 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/269)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/269) | Approved by Dr Pieterse 27 Dec 2026; planned for 4.x minor after 4.0.0 |
| [#270](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/270) | Depth pop-out for photographs: AI depth maps and a 2.5D parallax view (parity twin of heratio#1857), later enhancement | plugins | [![#270 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/270)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/270) | Approved by Dr Pieterse 27 Dec 2026; planned for 4.x minor after 4.0.0 |
| [#271](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/271) | 3D kiosk window mode: head-tracked view so objects appear to come out of the screen (parity twin of heratio#1858), later enhancement | plugins | [![#271 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/271)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/271) | Approved by Dr Pieterse 27 Dec 2026; planned for 4.x minor after 4.0.0 |
| [#272](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/272) | Hologram export: Pepper's ghost, pyramid and LED fan turntable videos, light-field display export (parity twin of heratio#1859), later enhancement | plugins | [![#272 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/272)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/272) | Approved by Dr Pieterse 27 Dec 2026; planned for 4.x minor after 4.0.0 |
| [#273](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/273) | Immersive headset mode (WebXR) for 3D models and Gaussian splats at true scale (parity twin of heratio#1860), later enhancement | plugins | [![#273 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/273)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/273) | Approved by Dr Pieterse 27 Dec 2026; planned for 4.x minor after 4.0.0 |
| [#261](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/261) | Mandates as linked entities (RiC Mandate) instead of free text (parity twin of heratio#1848) | plugins | [![#261 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/261)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/261) | Approved by Dr Pieterse 26 Dec 2026; being built on atom-plugins-4 (started 26 Dec 2026) |
| [#260](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/260) | Places: one model with dated name history, GeoNames link and coordinates (parity twin of heratio#1847) | plugins | [![#260 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/260)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/260) | Approved by Dr Pieterse 26 Dec 2026; being built on atom-plugins-4 (started 26 Dec 2026) |
| [#258](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/258) | Functions as one entity: file plan class, ISDF function and RiC Activity type (parity twin of heratio#1845) | plugins | [![#258 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/258)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/258) | Approved by Dr Pieterse 26 Dec 2026; being built on atom-plugins-4 (started 26 Dec 2026) |
| [#307](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/307) | Mobile field cataloguing: photo capture on site, attach to artifact/context, upload with phone GPS | catalogue | [![#307 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/307)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/307) | Not started |
| [#308](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/308) | Native mobile app for archaeological and rock art field work | catalogue | [![#308 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/308)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/308) | Not started |
| [#252](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/252) | Full embargo enforcement | catalogue | [![#252 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/252)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/252) | Not started |
| [#253](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/253) | Heratio standalone full-page rendering (WP7) | catalogue | [![#253 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/253)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/253) | Not started |
| [#276](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/276) | Redaction: prove ahgRedactionPlugin and install it on the reference instance | plugins | [![#276 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/276)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/276) | Not started |
| [#310](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/310) | Site catalogue: 31% of named sites share a name with another site, so the authority record does not identify the site | catalogue | [![#310 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/310)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/310) | Not started |
| [#42](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/42) | Archivematica Integration | catalogue | [![#42 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/42)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/42) | Not started |
| [#47](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/47) | Mobile PWA | catalogue | [![#47 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/47)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/47) | Not started |
| [#77](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/77) | Standalone Preservica Converter Tool | catalogue | [![#77 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/77)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/77) | Not started |
| [#124](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/124) | Scan into AtoM with Active Directory Integration | catalogue | [![#124 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/124)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/124) | Not started |
| [#168](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/168) | HTR Vital Records Extraction POC | catalogue | [![#168 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-extensions-catalog/168)](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/168) | Not started |

: Issues - in scope for the March 2027 release (plugins 4.0.0, framework 3.0.0)

### Stays on main (defect and conformance work)

| Issue | Title | Repository | Status | Work |
|---|---|---|---|---|
| [#213](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/213) | WCAG 2.1 AA: findings from the 8 Oct 2026 audit (F-02 to F-30) | plugins | [![#213 status](https://img.shields.io/github/issues/detail/state/ArchiveHeritageGroup/atom-ahg-plugins/213)](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/213) | All 29 fixed on main; closed 24 Dec 2026; screen-reader pass in #249 |

: Issues - stays on main (defect and conformance work)

### Out of scope (needs a separate yes)

| Issue | Title | Repository | Status | Work |
|---|---|---|---|---|
| - | None: everything was added to 4.0.0 on 29 Dec 2026 | - | - | - |

: Issues - out of scope (needs a separate yes)

### Parked

| Issue | Title | Repository | Status | Work |
|---|---|---|---|---|
| - | None: everything was added to 4.0.0 on 29 Dec 2026 | - | - | - |

: Issues - parked

## 1. Decisions this follows

Dr Pieterse decided on 23 December 2026, as relayed by the Heratio session:

1. `main` is the stable line. Production (PSIS) and the client sites (WDB, Archaeology, RARI) run it. Only defect, security, hardening and conformance fixes go there, under the existing freeze gate.
2. All new work goes on `next`, which releases at the end of March 2027 as plugins 4.0.0 with framework 3.0.0. Nothing from `next` reaches production or a client before then. Every fix on `main` is merged forward into `next`.
3. Hide, don't remove: shipped features are sorted into Stable, Preview (off by default, switched on per site) and Deprecated (removed in the next major, with notice). Nothing a site uses is marked Preview or Deprecated.
5. Added on approval (Dr Pieterse, 23 Dec 2026): the repositories are public, so we do not know who else has pulled and installed these plugins. A usage check on our own sites cannot prove a feature is unused, and no further site checks are run. See 2.5.
4. Once this roadmap is approved, features inside it are built on `next` without a separate yes for each. Anything outside it still needs his yes.

### 1.1 Branch names (23 Dec 2026)

Approved by Dr Pieterse the same day: the development branch is named after the product and its major version instead of `next`. Plugins `atom-plugins-4`, framework `atom-framework-3`, catalogue `atom-catalogue-1.14`. Pre-releases are tagged `v4.0.0-dev.N`, `v3.0.0-dev.N` and `v1.14.0-dev.N`. Below, "next" means the major branch. Only `main` and the major branch exist on GitHub; feature and fix branches stay local. Feature issues belong to the major branch; defect issues are fixed on `main` and copied forward.

### 1.2 Version numbers, release name and release rhythm (24 Dec 2026)

Decided by Dr Pieterse on 24 December 2026.

**The number stays 4.0.0.** The plugins went from 1.0.0 to 3.0.0 in their first five weeks (28 December 2025 to 31 January 2026), and since then 3.x has been the only line, over about 1,470 releases. So 4.0.0 is really the first planned major. The number is not lowered: client sites, `bin/auto-update` and the release tooling treat a higher number as newer, and the 3.121 tags are public. A version number says whether an upgrade may break something. It does not say how mature the product is.

**Release name.** For users, the March 2027 release is called **AHG Extensions for AtoM, March 2027 release**: the first planned release, built to an approved roadmap. Plugins 4.0.0, framework 3.0.0 and catalogue 1.14.0 are its technical numbers. Release notes, the help and the landing page lead with the name and give the numbers underneath. Each plugin keeps its own version in `extension.json` (most are at 1.x).

**Release rhythm: a minor every three months, a major for a big new add-on.**

1. **Minor release every three months.** New features ship in a minor version once a quarter. After 4.0.0 at the end of March 2027, the plan is 4.1.0 at the end of June, 4.2.0 at the end of September and 4.3.0 at the end of December 2027, and so on. A minor must not break a running site: an upgrade from 4.0 to any 4.x needs no manual step beyond the usual update.
2. **Major release only for a big new add-on.** The major number goes up when a big new add-on arrives (a new sector module, a new standard, or a new subsystem on the scale of the museum procedures), not on a calendar date. Dr Pieterse decides when that is.
3. **Breaking changes wait for a major.** Removing a Deprecated feature, changing a default, dropping support for an AtoM base version, or a database change an upgrade must handle go only into a major release.
4. **Patches in between.** Between minors, `main` takes patch releases (4.0.1, 4.0.2 ...): defect, security, hardening and conformance fixes, under the freeze gate.
5. **Notice before removal.** A Deprecated feature is announced at least two minor releases (six months) before the major that removes it.
6. **Exception.** A security fix that cannot be made compatibly may cause an out-of-turn release with Dr Pieterse's yes; the release note says why.

### 1.3 Branches for the quarterly release rhythm (24 Dec 2026)

Decided by Dr Pieterse on 24 December 2026. This applies to the PSIS products only (plugins, framework, catalogue). It changes points 1 and 2 of section 1: features now reach `main` once a quarter instead of only at a major.

1. **`main` stays the stable line.** PSIS and the client sites run it. Between quarterly releases it takes patch releases only (defect, security, hardening and conformance), under the freeze gate. New features reach `main` only through a quarterly minor release.
2. **One development branch per major.** Features for the coming minor releases are built on the major branch: `atom-plugins-4` and `atom-framework-3` serve the whole 4.x / 3.x line, so 4.1.0, 4.2.0 and 4.3.0 are all built there. Pre-releases are tagged `v4.1.0-dev.N`, and so on.
3. **The quarterly release.** Two weeks before the end of each quarter, feature work for that minor stops (as with the 12 March cut-off for 4.0.0). `main` is merged forward one last time, the release checks run on the major branch (clean install, role tests, upgrade rehearsal from the previous minor, help, release notes), and the major branch is merged into `main` and released as x.y.0 with Dr Pieterse's 1/Y/y. Anything not ready moves to the next quarter.
4. **Merge forward is unchanged.** Every release on `main` is merged into the major branch within one working day (section 4).
5. **A new major branch only for a big new add-on.** When Dr Pieterse decides a big new add-on is coming, a new major branch is made (`atom-plugins-5`, `atom-framework-4`). The add-on and any change that can break a site are built there, never on the current major branch. Quarterly minors continue from the current major branch until the major is released.
6. **Catalogue.** The help catalogue follows the same quarters; its development branch is named for its next version (now `atom-catalogue-1.14`).
7. **Client sites** take each quarterly minor as one batch, after it has run on PSIS. When to roll out stays a separate decision by Dr Pieterse.
8. **Branches on GitHub** remain `main` and the major branches only; feature and fix branches stay local.

## 2. Stable-line statement

### 2.1 Version

The freeze point was relayed as plugins v3.121.325 with framework v2.19.79. Dr Pieterse asked on 23 December 2026 for the statement to use the current versions. Every release after .325 is a defect or CI fix, which the stable line allows:

| Component | Stable version | Released after the relayed point |
|-----------|----------------|----------------------------------|
| Plugins | v3.121.328 | .326 museum CCO install fix; .327 template-term slugs (DAM, Gallery, Library installs); .328 ingest creation dates |
| Framework | v2.19.80 | .80 release CI gate (`bin/release-ci-check`) |
| Catalogue | v1.13.126 | .126 help for the CI gate |
| Base | stock AtoM 2.10.2 on Archaeology; WDB on 2.9.2; PSIS and RARI per the private upstream security table | unchanged |

: Stable versions

The stable line keeps its version numbers: v3.121.x, v2.19.x and v1.13.x continue as patches.

### 2.2 Stable

Everything shipped and in use stays Stable and on, as it is today. That covers:

- the 15 locked core and browse plugins and the four sector plugins (Library, Museum, Gallery, DAM);
- the descriptive standard editors, ingest, export and import;
- rights, privacy and the regional compliance plugins;
- preservation, integrity and backup;
- research and public access;
- AI with its controls (review before write, opt-out, public marker, energy estimate, gateway-only calls);
- RiC Explorer, IIIF and its viewers;
- reports, workflow, settings and help;
- every other plugin not listed in 2.3 or 2.4.

### 2.3 Proposed Preview

Each is a shipped plugin with no record of use on a production or client site, or one never run against a real outside service. Preview means: new installs leave it off, the Plugin Manager labels it Preview, and an administrator switches it on per site. A site where it is already on keeps it on.

| Plugin | Why Preview | Usage evidence so far |
|--------|-------------|-----------------------|
| ahgSharePointPlugin | Never run against a real Microsoft 365 tenant (4 Nov 2026) | PSIS: see 2.5.1 |
| ahgMultiTenantPlugin | Disabled on PSIS; no tenant in use recorded | PSIS: see 2.5.1 |
| ahgFederationPlugin | OAI-PMH federation; no peer recorded | PSIS: see 2.5.1 |
| ahgGraphQLPlugin | API endpoint; no client recorded | PSIS: see 2.5.1 |
| ahgMarketplacePlugin | Online sales; no site sells through it | PSIS: see 2.5.1 |
| ahgChatbotPlugin | Public assistant; not switched on for a client | PSIS: see 2.5.1 |
| ahgImageArPlugin | Augmented reality view; demo only | PSIS: see 2.5.1 |
| ahgOcflPlugin | OCFL storage root; no site stores in it | PSIS: see 2.5.1 |
| ahgRdmPlugin | Research data deposit; no dataset recorded | PSIS: see 2.5.1 |
| ahgScanPlugin | Watched-folder ingest; no folder recorded | PSIS: see 2.5.1 |
| ahgObservabilityPlugin | Metrics exporter; no scraper recorded | PSIS: see 2.5.1 |
| ahgAiConditionPlugin | Image damage detection; needs a GPU model service not deployed for clients | PSIS: see 2.5.1 |
| ahgRicLensPlugin | New in 4.0.0 (#236). Decided Preview by Dr Pieterse on 24 Dec 2026, kept as its own plugin | New; not on any site |
| ahgPlacePlugin | New in 4.0.0 (#260). Decided Preview by Dr Pieterse on 27 Dec 2026; Stable in 4.1 after one real site has used it | New; not on any site |
| ahgMandatePlugin | New in 4.0.0 (#258, #261). Decided Preview by Dr Pieterse on 27 Dec 2026; Stable in 4.1 after one real site has used it | New; not on any site |

: Proposed Preview plugins

### 2.4 Proposed Deprecated (notice from now, removed no earlier than 5.0)

| Feature | Why | Replacement | Usage evidence so far |
|---------|-----|-------------|-----------------------|
| ahgFtpPlugin (browser FTP/SFTP upload) | Duplicates Data Ingest's upload and server-folder steps; it was the subject of a critical finding in the 4 Dec 2026 audit | Data Ingest (upload, ZIP or server directory) | PSIS: see 2.5.1 |
| Heratio standalone page rendering in the framework (`.heratio_enabled`, WP7) | Parked since 2026; Heratio is now its own product and AtoM pages are served by AtoM | none needed | PSIS: see 2.5.1 |

: Proposed Deprecated features

### 2.5 Usage: what we can and cannot know

The plugins are public on GitHub, so other institutions may have pulled and installed them without telling us. Usage on our own sites therefore cannot show that a feature is unused anywhere. The rules follow from that:

- **Preview never switches anything off.** It changes only what a new install enables. On upgrade, every plugin that is on stays on, and its data and settings are kept.
- **Deprecated is a notice, not a removal in 4.0.0.** A Deprecated feature is announced in the help and in every release note from now on, stays in 4.x with a warning on its admin page, and is removed no earlier than 5.0. That gives unknown users at least one major version of notice.
- **No further site checks.** The read-only check was run once on PSIS (results below). It is not run on the client sites.

### 2.5.1 PSIS check (23 Dec 2026)
**PSIS (theahg), 23 Dec 2026.** Database `archive`; PSIS site nginx logs from 10 Dec 2026 only (13 days).

| Plugin | Enabled | Rows | Page requests | Verdict |
|--------|---------|------|---------------|---------|
| ahgSharePointPlugin | yes | 5 | 4 | used |
| ahgMultiTenantPlugin | no | 2 | 0 | used |
| ahgFederationPlugin | yes | 14 | 0 | used |
| ahgGraphQLPlugin | yes | 24 | 1 | used |
| ahgMarketplacePlugin | yes | 0 | 5 | used |
| ahgChatbotPlugin | yes | 120 | 0 | used |
| ahgImageArPlugin | yes | 0 | 0 | unused |
| ahgC2paPlugin | yes | 740 | 4629 | used |
| ahgOcflPlugin | yes | 3 | 0 | used |
| ahgRdmPlugin | yes | 7 | 0 | used |
| ahgScanPlugin | yes | 6 | 0 | used |
| ahgObservabilityPlugin | yes | 0 | 0 | unused |
| ahgAiConditionPlugin | yes | 11 | 7 | used |
| ahgFtpPlugin | yes | 0 | 0 | unused |
| Heratio standalone mode | - | - | - | not present |

: Usage check, PSIS

Reading: PSIS is the feature demonstration site, so most rows are showcase and test records, not production use. Every Preview candidate stays on at PSIS whatever its mark, because a site where a plugin is on keeps it on. C2PA is different in kind: 740 manifests and 4,629 requests in 13 days show it working in normal page traffic, so it moves to Stable. Neither Deprecated candidate is in use at PSIS.

### 2.6 What changes on the stable line

Nothing for a running site. The marks are recorded on `main` only as metadata and documentation (see tooling item T6). The install default for Preview plugins changes on `next`, not on `main`. Deprecation notices go into the help and the release notes on `main`; nothing is removed in 4.0.0.

## 3. Roadmap for next, to end March 2027

### 3.1 What makes it a major version

- Framework 3.0.0 and plugins 4.0.0 support stock AtoM 2.10.2 and, if it ships in time, 2.11 (Elasticsearch 8, MySQL 8.4) with no base patches. The older base patches are not carried forward.
- Preview plugins are off on new installs (upgrades keep what is on); Deprecated features carry warnings.
- New features from the approved scope below.

### 3.2 Monthly objectives

**Late December 2026 (from approval)**

- Create `next` from `main` in all three repositories; set the version to 4.0.0-dev, 3.0.0-dev and 1.14.0-dev.
- Tooling T1 to T5 (section 5) in place before the first feature commit.
- Finalise 2.3 and 2.4 (no further site checks, see 2.5).
- Merge the finished dcterms import (`ingest-dcterms-20261223`) into `next`.

**January 2027: foundations and museum procedures**

- 2.11 readiness on a test VM: [#316](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/316) (Elasticsearch 8, imagick, MySQL, base patches) and [#317](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/317) (2.11 fixes that touch our overrides).
- Museum collection procedures, first half: [#239](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/239) insurance and indemnity, [#240](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/240) conservation treatment, [#242](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/242) loss and damage, [#245](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/245) object exit. These close gaps found in the 23 Dec 2026 museum assessment.
- Preview mechanics (T6): Preview label in the Plugin Manager; new installs leave Preview plugins off.

**February 2027: procedures, sign-on, platform**

- Museum collection procedures, second half: [#241](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/241) emergency plan, [#243](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/243) documentation planning, [#244](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/244) collections review, [#246](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/246) inventory not-found flag, [#247](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/247) use of collections, and [#248](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/248) automated tests for the procedures plugin.
- Single sign-on, SAML and OIDC ([#200](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/200)), tested against a real test identity provider.
- GLAM MCP: PSIS API readiness ([#218](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/218)).
- Language lists limited to the 12 official South African languages, as a site setting ([#235](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/235)).

**March 2027: AI, discovery and release**

- Vision-model OCR through the AI gateway, Tesseract as cross-check ([#194](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/194)).
- Collection cross-referencing ([#196](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/196)). The AGM wish list gaps ([#193](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/193)) turned out to be released already (storage v3.111.0 to v3.115.0, CAAIS v3.118.0).
- Deprecation warnings on the admin pages of Deprecated features.
- Release readiness, from mid March:
  - feature cut-off on 12 March;
  - two clean installs on stock 2.10.2 (and 2.11 if out);
  - role tests for every plugin;
  - upgrade rehearsal from v3.121.x on the training VM and a copy of each client site;
  - help complete in md and docx, and release notes.
- Release plugins 4.0.0, framework 3.0.0 and catalogue 1.14.0 at the end of March 2027, with Dr Pieterse's 1/Y/y. Client rollout after that is a separate decision.

### 3.3 In scope (approved with this roadmap)

[#194](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/194), [#196](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/196), [#200](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/200), [#218](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/218), [#235](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/235), [#239](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/239) to [#248](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/248), [#316](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/316), [#317](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/317), the dcterms import, the Preview and Deprecated work, and the [#193](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/193) items listed above.

Added 24 Dec 2026 with Dr Pieterse's yes: [#236](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/236) Contextual Lens.

Added 26 Dec 2026 with Dr Pieterse's yes: [#258](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/258), [#259](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/259), [#260](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/260), [#261](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/261), [#262](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/262) (functions, accession provenance proposals, places, mandates, offers and non-acquisition decisions; parity twins of heratio#1845 to #1849).

Added 27 Dec 2026 with Dr Pieterse's yes: [#274](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/274) (reparative description review; parity twin of heratio#1862).

Also added 27 Dec 2026 with Dr Pieterse's yes, in this priority order: priority 1 finishes what is built (Preview mechanics T6 first, then #258-#262, #236, #196, #194, #200 and release readiness); priority 2 builds #274, [#268](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/268), [#264](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/264), [#263](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/263), [#265](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/265), [#267](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/267), [#266](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/266); priority 3, the 3D and immersive set [#269](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/269), [#270](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/270), [#271](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/271), [#272](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/272), [#273](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/273), follows in a 4.x minor after 4.0.0.

Added 29 Dec 2026 with Dr Pieterse's yes: [#307](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/307) and [#308](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/308) mobile field work (offline web app first, native app on the same API), [#252](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/252) full embargo enforcement and [#253](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/253) Heratio standalone full-page rendering (both were parked).

Also added 29 Dec 2026 with Dr Pieterse's yes ("add all of them to 4.0.0"): every item outside the roadmap. That covers the gaps from the #275 plugin assessment, the open items of the catalogue roadmap, the formerly parked catalogue issues #42, #47, #77, #124 and #168, catalogue #310 and #337, and #249. They are listed in the outstanding table under Progress. Defect and conformance parts still release on `main` first.

### 3.4 Out of scope (needs a separate yes)

[#310](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/310) site catalogue names (needs a client decision), and every parked issue ([#42](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/42), [#47](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/47), [#77](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/77), [#124](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/124), [#168](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/168)).

### 3.5 Stays on main (defect and conformance work)

- [#213](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/213), the WCAG 2.1 AA findings: all 29 fixed, closed 24 Dec 2026. The screen-reader pass by a person continues in [#249](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/issues/249).
- The Dublin Core standard's extra fields that the ingest offers at the Map step but never saves (found 23 Dec 2026).
- Anything found by the clean-install, role and function tests.

Each is fixed on `main` and merged forward.

### 3.6 Risks

| Risk | Effect | Mitigation |
|------|--------|------------|
| AtoM 2.11 not released by March | No 2.11 target to test | 4.0.0 targets stock 2.10.2; 2.11 support follows as a 4.x patch |
| Main and next drift apart | Hard merges; fixes lost | Merge forward after every main release (section 4) |
| PSIS runs from the live checkout | A `next` checkout on PSIS would put unreleased work into production | `next` only in worktrees and on VMs; T4 refuses a next release from a live checkout |
| Scope is large for three months | Late release | Monthly review; items not ready by 12 March move to 4.1 |
| A Preview mark hides a feature a client uses | Lost function | Usage check first; existing sites keep their setting |
| Removing the base patches reopens a hole | Security regression on upgrade | Each patched item covered from the plugin or framework side and shown in the private security table before 4.0.0 |
| Shared NAS with Heratio | Test data or clean-up touching PSIS files | No next work writes to `/mnt/nas/heratio/archive` |

: Risks

## 4. Rule for merging main into next

1. After every release on `main` (plugins, framework or catalogue), merge `main` into `next` within one working day, as a merge commit (no rebase, no squash), and run the tests on `next`.
2. Conflicts are resolved on `next`. The fix on `main` is the reference; `next` adapts to it.
3. `next` is never merged into `main`. If a defect found while working on `next` also affects `main`, it is fixed on `main` first (released under the freeze gate) and then merged forward.
4. A merge forward is not a release: it is committed and pushed to `next` without a version bump. `version.json` always keeps the `next` version when it conflicts.
5. At the 4.0.0 release, `next` becomes `main` by a fast-forward merge after the last merge forward. The v3.121.x line then gets security fixes only, for 90 days, on a `release-3.121` branch.

## 5. Tooling changes needed

Shared workbench tooling is not changed without Dr Pieterse's yes; the item marked shared needs it.

| No | Tool | Change | Owner |
|----|------|--------|-------|
| T1 | `workbench/bin/release-freeze-check` (shared) | Optional fourth argument, the branch. On `main` (or no branch): as before, block features. On `next`: a release must name its roadmap item (#issue or "roadmap"). | DONE 23 Dec 2026 (workbench 36a182c4), approved by Dr Pieterse; callers pass the branch once T2 is done |
| T2 | `bin/release` in plugins, framework and catalogue | Push the current branch instead of `main`; on `next` make pre-release tags (4.0.0-next.N) and no GitHub "latest" release | DONE 23 Dec 2026 (framework v2.19.81, catalogue v1.13.128, plugins script in place) |
| T3 | `atom-framework/bin/release-ci-check` | Check CI for the branch being released, not only `main` | DONE: the CI check runs from worktrees and judges the last tag on the branch |
| T4 | `bin/release` guard | Refuse a `next` release from a live checkout (PSIS `/usr/share/nginx/archive`) | DONE: `bin/release-branch-check` (framework v2.19.81) |
| T5 | GitHub workflows (`tests.yml`, `security.yml`) | Run on `next` as well as `main` | DONE: plugins v3.121.329, framework v2.19.81, catalogue v1.13.128 |
| T6 | Plugin metadata and Plugin Manager | `"maturity": "stable"`, `"preview"` or `"deprecated"` in `extension.json` (the existing `"status"` key already records packaging: source, packaged, tested; ahgRicLensPlugin is the first with `"maturity": "preview"`); a label in the Plugin Manager; install leaves Preview off (install default on `next` only) | DONE 28 Dec 2026 (atom-plugins-4, atom-framework-3) |
| T7 | Client rollout scripts and `bin/auto-update` | Refuse any 4.x or 3.x tag and the `next` branch until the release | this session |
| T8 | `bin/release` and `release-freeze-check` (shared) | Allow a quarterly minor (x.y.0) on `main` when it is the merge of the major branch; keep blocking features in patch releases | this session; the shared part needs Dr Pieterse's yes |

: Tooling changes

## 6. Wish list: how new features are asked for

New feature wishes go in GitHub, in the public tracker `ArchiveHeritageGroup/atom-extensions-catalog`, as an issue made with the **Feature wish** form (New issue, then Feature wish). The form asks who needs it, the problem, what would solve it, the sector and the priority, and labels it `wishlist`.

- Anyone can add a wish: staff, clients (through Dr Pieterse) or the community. Defects use a normal issue, not this form.
- The list is the open issues labelled `wishlist`.
- A wish is not approved work. At each monthly review a wish is either added to the roadmap (it then needs Dr Pieterse's yes, since it is outside the approved scope), left on the list, or closed with a reason.
- Wishes added to the roadmap go into section 3.3 with their issue number and are built on `next` only.

## 7. Records

- In KM as "PSIS stable line and roadmap for next" (23 Dec 2026), and in this file on the `next` branch.
- Approved 23 Dec 2026; `next` created in atom-ahg-plugins, atom-framework and atom-extensions-catalog. The 06:15 plan job takes its objectives from section 3.2.
