# Audit E4 - duplicate bundled libraries

Found by a sha256 scan of every `*.min.js`, `*.min.css` and `vendor/` file across the plugins. 72 duplicate files removed, about 14.6 MB (14,606,735 bytes). The shared copies live in ahgCorePlugin, which is always enabled. No base AtoM or atom-framework file was touched.

## Moved to ahgCorePlugin/web/js/vendor/ (one copy kept, the rest deleted)

| Library | Kept path | Removed |
| --- | --- | --- |
| three.js r128 + OBJLoader, STLLoader, OrbitControls | `threejs/` | ahg3DModelPlugin/web/vendor/threejs (4 files), ahgIiifPlugin/web/js/vendor (4), ahgRicExplorerPlugin/web/js/three.min.js |
| three.js 0.160.0 ESM | `three-esm/three.module.js` | ahgGalleryPlugin/web/vendor/threejs-esm/three.module.js, ahgImageArPlugin/web/vendor/npm/three@0.160.0 |
| PDF.js 3.11.174 + worker | `pdfjs/` | ahgIiifPlugin/web/js/vendor, ahgRedactionPlugin/web/js/vendor |
| Mirador 3.4.3 (+ placeholder css) | `mirador/` | ahgIiifPlugin/web/public/mirador/mirador.min.{js,css}, ahgMiradorPlugin/web/mirador |
| OpenSeadragon 4.1.0 + images | `openseadragon/` | ahgIiifPlugin/web/public/openseadragon/{min.js,images}, ahgSeadragonPlugin/web/openseadragon |
| TipTap 2.27.2 bundle | `tiptap/` | ahgReportBuilderPlugin/web/js, ahgResearchPlugin/web/js |

## Already in ahgCorePlugin - duplicates deleted

fabric.min.js (ahgRedactionPlugin), model-viewer.min.js (ahgIiifPlugin), Sortable.min.js (ahgReportBuilderPlugin), tom-select.bootstrap5.min.css (ahgThemeB5Plugin), Chart.js 4.4.1 `chart.min.js` (ahgThemeB5Plugin and ahgResearchPlugin `chart.umd.min.js`; ahgReportBuilderPlugin 4.4.0 unified to 4.4.1 as a drop-in patch update).

## ahgResearchPlugin/web/vendor deleted, repointed to ahgThemeB5Plugin

Bootstrap 5.3.3 css+js, Font Awesome css + webfonts, Leaflet, d3 v7, Mermaid, vis-timeline: all byte-identical to the ahgThemeB5Plugin copies, which other plugins already load and which is core and DB-locked (always enabled).

## References changed

Templates and PHP in ahgUiOverrides, ahgThemeB5 (_show3D, _3dFullscreenModal, two sortable tags), ahgRicExplorer, ahgRedaction, ahgPrivacy (template + configuration class), ahgExhibition, ahgAI, ahgIiif (viewerSuccess, compareSuccess, viewer.html, compare.html, openseadragon/viewer.html), ahgMirador and ahgSeadragon (renderer `data-assets`, boot.js fallback, viewer.html), ahgReportBuilder, ahgResearch, ahgGallery and ahgImageAr import maps, ahgDisplay, and 15 Chart.js tags across ahgAiCondition, ahgRdm, ahgExhibition, ahgIntegrity, ahgStatistics, ahgHeritage, ahgReportBuilder, ahgResearch.

Cache: `iiif-viewer-manager.js` changed in place, so its import is bumped to `?v=294.3`; viewer `boot.js` tags get `?v=e4` (ViewerInjector). The renderers also pass the new path in `data-assets`, so a stale cached boot.js still works.

`extension.json` vendor manifests (version, source, sha256) moved into ahgCorePlugin with a `path`; READMEs updated.

Three references that were already broken now resolve: ahgLandingPagePlugin map block pointed at a Core leaflet that never existed, and two ahgThemeB5Plugin tags pointed at `/plugins/ahgThemeB5Plugin/js/sortable.min.js`, which does not exist.

## Verification

Every `/plugins/<Plugin>/...` asset path in the tree was checked for existence before and after. No new missing path; the three above went from missing to present. PHP lint, JSON parse and `node --check` pass on all edited files.

## Left alone, and why

- ahgPortableExportPlugin viewer/lib (Bootstrap 5.3.0, bootstrap-icons, flexsearch): copied into offline export packages by ViewerPackager.
- ahgHelpPlugin flexsearch: only other copy is the PortableExport one above.
- ahgExhibitionPlugin three 0.137.5: different release line from r128 (three.js breaks between r-releases), with its own loaders.
- ahgRicExplorerPlugin cytoscape (copied to disk by ricExplorerExportTask for USB export), 3d-force-graph 1.73.3, three-spritetext 1.8.2: versions differ from ahgThemeB5Plugin (1.73.0, 1.6.5, cytoscape differs). The ThemeB5 3d-force-graph and three-spritetext copies have no references and could be removed later.
- JsBarcode: ahgLibraryPlugin 3.11.6 is used; ahgSpectrumPlugin 3.11.5 has no reference (dead copy, not a duplicate).
- ahg3DModelPlugin GLTFLoader.js (no reference) and gaussian-splats (unique).
- ahgIiifPlugin mirador-annotations build (unique).
- Leaflet css references `images/` that exist in neither copy (marker icons were already missing; unchanged).

Risk: any site-local template still pointing at a deleted path (for example `ahgThemeB5Plugin/web/js/chart.umd.min.js`) will 404 until repointed.
