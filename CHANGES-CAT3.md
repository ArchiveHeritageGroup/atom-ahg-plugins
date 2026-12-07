# CAT3 - SharePoint push fixes (audit 2026-12-06, section 8)

Branches: `audit-cat3-sharepoint` (atom-ahg-plugins, ahgSharePointPlugin) and `audit-cat3-spfx` (atom-extensions-catalog, spfx/ and the SharePoint guide). Not pushed, not released. The push API stays **off** (`sharepoint_push_enabled`, default off, 503) until an end-to-end tenant test passes; see ahgSharePointPlugin/README.md.

## Backend (ahgSharePointPlugin)

- **X05** GraphClientService gains delegated `getAsUser()` and `downloadDriveItemAsUser()` that never fall back to the app token. The app-only `request()` now refuses a caller Authorization header, so an OBO token can no longer be swapped for the app token on 401. The push service reads library, item, fields and file content as the user; an OBO or delegated failure is refused (403 `delegated_access_unavailable` / `sharepoint_access_denied`).
- **X06** Job status: the job's ingest session must be `sharepoint_push`, in the caller's tenant, and owned by the same AtoM user and Entra oid (or the caller is an administrator); otherwise 404. Push: tenant bound once (query/body must agree, token `tid` checked); drive resolved on the server from site + list as the user and must be a registered, ingest-enabled drive of that tenant (`findEnabledForTenant`); items must be files in that drive; the drive's default repository is binding; the parent must sit in that repository; base AtoM ACL `create` on the parent is checked for the mapped user. Unmapped or inactive users are refused (auto-create was unimplemented and is no longer reachable).
- **X07** Validator: correct repository import; constructed inside the try (fails closed); RS256 only; exp required, nbf via library; v1/v2 issuer by `ver`; audience `api://<client_id>` or `<client_id>` (or setting); delegated scope required (`sharepoint_push_required_scope`, default `user_impersonation`); app-only tokens refused; calling client app allow-list; oid GUID; disabled tenant refused; JWKS through HttpClientService with timeout, no redirects, rate-limited refetch on unknown kid. Errors to the client are generic.
- **X08** Status contract: projection 200, push 202 `{ingest_job_id, ingest_session_id, status_url}`, job 200; 400/401/403/404/405/409/413/422/429/502/503 with `{error, message}`; no internal exception text. Optional `Idempotency-Key` (file lock per tenant+user+key) returns the first job on retry.
- **X09** Items keyed by list item id and Graph item id, never by position; eTag mismatch is 409; metadata limited to ingest target fields, scalar, bounded; server sets provenance and disposition.
- **X10** Batch limits (50 items, 100 MB each, 500 MB total); files staged first under unique names (index + item-id hash) with SHA-256; any failure removes staging; a failure after the session exists marks `push_state=failed` and removes files; parsed row count must match; refused or failed pushes are audited.
- **X12** CORS only for origins in `sharepoint_push_allowed_origins` (no wildcard, no credentials; others 403), OPTIONS handled. Graph calls no longer follow redirects; `/content` redirects are followed one hop to an allow-listed https host without the Authorization header.
- `testing/token-validator-check.php`: offline check of X07 (15 cases, all pass). `php -l` clean on every changed file.

## Client (spfx/atom-archive-push)

- **X01** Valid UUIDs for solution, feature and component; `sharepoint/assets/elements.xml` and `ClientSideInstance.xml`; inline icon (no missing file); generator files (`.yo-rc.json`, `write-manifests.json`, `serve.json`, `.eslintrc.js`, `.gitignore`); built-only `loaderConfig` removed.
- **X02** Engines Node 18 only (`>=18.17.1 <19`), `.nvmrc` 18.20.8, `@types/webpack-env` added, lint script.
- **X03** Separate `atomApiResource` (token audience) and validated https `atomBaseUrl` (path prefix kept); permission request is the AtoM API `user_impersonation`, not Graph.
- **X04** Sends Graph site id (`host,siteId,webId`), list id and list item ids; no drive placeholder; folders excluded.
- **X08-X11** Expects 202, idempotency key per dialog, server messages only; per-document review keyed by list item id with explicit "apply to all"; strict integer pickers that block submit when invalid; fixed repository shown read-only; polling with back-off, transient-error tolerance, 10-minute timeout with Check again, cancellation on close, focus restored, strings localised.
- Type-checked under `strict` against stubbed SPFx types only. **Still needed:** `npm install` on Node 18, lockfile, `npm audit`, lint, `gulp bundle/package-solution`, app-catalog test.

## Open

- HttpClientService (atom-framework) resends all headers, including Authorization, on cross-host redirects; worked around in the plugin, framework fix still due.
- No repository list or parent search for the dialog; typed field controls; streaming for files over 100 MB; refusals before the drive is resolved are logged, not audited.
- `docs/sharepoint-user-guide.md` and `docs/technical/ahgSharePointPlugin.md` updated for operators.
