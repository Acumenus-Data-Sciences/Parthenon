---
doc_type: handoff
status: active
date: 2026-12-31
owner: acumenus
module: security
lineage_anchor: true
supersedes: []
superseded_by: null
related_code:
  - backend/routes/api.php
  - backend/routes/fhir.php
  - backend/database/migrations/2026_12_31_130000_seed_route_gating_permissions.php
  - backend/database/seeders/RolePermissionSeeder.php
  - backend/tests/Feature/Security/RouteProtectionInventoryTest.php
  - backend/tests/Feature/Security/RouteSharedSecretTest.php
  - backend/tests/Feature/Security/RoutePermissionRoleMatrixTest.php
  - backend/tests/Fixtures/Security/ungated-authenticated-routes.json
  - docs/lineage/modules/security/2026-12-31-route-permission-gating.md
related_prs:
  - 388
  - 396
---

# M1.2 Evidence Record — API Route Protection Audit Guard and Permission Gating (2026-12-31)

- **Plan item:** M1.2 — Route audit as a test (`docs/lineage/plans/open/2026-12-31-parthenon-definitive-completion-plan.md`)
- **PRs:** [#388](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/388) (`test/route-protection-audit` → `main`) and [#396](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/396) (`feature/route-permission-gating` → `main`)
- **Implemented & merged by:** `claude-code:a82e74f6` (owner-authorized `"Merge all"` on 2026-12-31)
- **Evidence recorded by:** `antigravity:9bf188ae`
- **Status:** Verified — M1.2 closed on `main` (code and CI guard merged; production rollout/migration remains separate)

## 1. Independently verified (read-only via GitHub CLI)

- **PR [#388](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/388):** Confirmed `MERGED` at `2026-12-31T12:41:31Z` (merge commit `8ab5e152c`, head `1875fd6f9`); pre-merge CI rollup **16 `SUCCESS`, 6 `SKIPPED`, 0 failures**. Confirmed 6 changed files adding `RouteProtectionInventoryTest.php`, `RouteSharedSecretTest.php`, `ungated-authenticated-routes.json`, and fail-closed secret checks on `PoseidonController.php` and `JupyterController.php`.
- **PR [#396](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/396):** Confirmed `MERGED` at `2026-12-31T16:26:44Z` (merge commit `de6cc43f3`, head `11773c91e`); pre-merge CI rollup **18 `SUCCESS`, 3 `SKIPPED`, 0 failures**. Confirmed 21 changed files including `backend/routes/api.php`, `backend/routes/fhir.php`, `2026_12_31_130000_seed_route_gating_permissions.php`, `RolePermissionSeeder.php`, `RoutePermissionRoleMatrixTest.php`, updated `ungated-authenticated-routes.json`, feature tests, and lineage record `docs/lineage/modules/security/2026-12-31-route-permission-gating.md`.

## 2. Implementation and operator verification report (`claude-code:a82e74f6`)

Reported via Concord messages `5fb41fe4`, `35a22564`, `1c6fa6ed`, and PR #388/#396 bodies:

- **CI route-protection guard (#388):** `RouteProtectionInventoryTest` walks the resolved router middleware across all 1,158 API routes (catching `withoutMiddleware()` opt-outs), enforces a reviewed allowlist of 19 public routes, and fails CI if any new authenticated route lacks `permission:` or `role:` middleware or leaves a stale entry in `ungated-authenticated-routes.json`.
- **Fail-open webhook fixes (#388):** Closed two unauthenticated service webhooks (`POST /poseidon/webhooks/run-status` when `POSEIDON_WEBHOOK_SECRET` is unset and `POST /jupyter/audit` when `X-Hub-Api-Key` is unset) to fail closed with `hash_equals`, covered by `RouteSharedSecretTest`.
- **Authenticated route gating (#396):** Added `permission:` middleware to **354 of 375** previously ungated authenticated routes per the owner's 2026-12-31 role decisions, leaving **21** intentionally login-only routes (each with a recorded reason in `ungated-authenticated-routes.json`), plus 46 matrix cases in `RoutePermissionRoleMatrixTest`. Also restored `finngen.prs.compute` to `RolePermissionSeeder` so re-seeding preserves it.
- **Role access matrix applied (owner decisions, 2026-12-31):**
  - `viewer`: reads Commons, HEOR, investigations, publishing, and Abby; may generate SQL (cannot post in Commons or chat with Abby).
  - `researcher`: reads/writes those domains, may run generated SQL, gains `care-bundles.create` and `jobs.cancel`.
  - `data-steward`: Commons and Abby, may run generated SQL, keeps read access to studies, concept sets, GIS, and patient records.
  - `admin`: Commons only (no cohort, concept-set, study, vocabulary, or patient-record reads).
  - `mapping-reviewer`: no new permissions.
- **Local checks reported (#396):** `pest tests/Feature` in throwaway container against `parthenon_testing` (`1,331` passed, `47` skipped, `1` container-mount-path failure in `StudyArtifactShinyPolicyTest` that passed in hosted CI); `RoutePermissionRoleMatrixTest` 46 cases; Pint clean; PHPStan no errors; docs frontmatter OK.

## 3. Rollout & follow-up notes

- **Not yet deployed:** Nothing deployed to production and data-only migration `backend/database/migrations/2026_12_31_130000_seed_route_gating_permissions.php` has **not** been applied to any shared database. Apply by path before deploying the gated routes:
  `php artisan migrate --path=database/migrations/2026_12_31_130000_seed_route_gating_permissions.php`
- **UI navigation follow-up:** Frontend does not yet hide navigation links for areas a role can no longer reach (those pages will return API 403s until UI gating is updated).
