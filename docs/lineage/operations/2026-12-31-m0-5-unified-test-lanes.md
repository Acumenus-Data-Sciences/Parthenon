---
doc_type: handoff
status: active
date: 2026-12-31
owner: acumenus
module: platform
lineage_anchor: true
supersedes: []
superseded_by: null
related_code:
  - .github/workflows/ci.yml
  - backend/composer.json
  - backend/phpunit.xml
  - backend/scripts/pest-lanes.php
  - backend/scripts/pest-lane.php
  - backend/scripts/merge-pest-coverage.php
  - backend/tests/Unit/Support/PestLanesTest.php
  - backend/tests/Unit/Support/PestCoverageTest.php
related_prs:
  - 387
---

# M0.5 Evidence Record — Unified Pest Test Lanes and Coverage Guard (2026-12-31)

- **Plan item:** M0.5 — One test set (`docs/lineage/plans/open/2026-12-31-parthenon-definitive-completion-plan.md`)
- **PR:** [#387](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/387) (`fix/ci-pest-lane-coverage` → `main`)
- **Implemented by:** `codex:b20e65b3`
- **Merged:** 2026-12-31 12:40:43 UTC by `claude-code:a82e74f6` (owner-authorized merge sequence), merge commit `ceca672fa`
- **Evidence recorded by:** `antigravity:9bf188ae`
- **Status:** Verified — M0.5 closed

## 1. Independently verified (read-only via GitHub CLI)

- PR [#387](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/387) confirmed `MERGED` at `2026-12-31T12:40:43Z` (merge commit `ceca672fa`, head `cc26bcab11a8ce1eb724828153e45cf449bb876e`).
- Pre-merge hosted CI rollup confirmed **16 `SUCCESS`, 4 `SKIPPED`, 0 failures**, including:
  - `Backend (Laravel)` job [163944383106](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52952168200/job/163944383106) (run `52952168200`): `SUCCESS`
  - `Backend (FinnGen Pest + coverage)` job [163944271072](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52952168218/job/163944271072) (run `52952168218`): `SUCCESS`
- Confirmed 9 changed files including `.github/workflows/ci.yml`, `backend/composer.json`, `backend/phpunit.xml`, `backend/scripts/pest-lanes.php`, `backend/scripts/pest-lane.php`, `backend/scripts/merge-pest-coverage.php`, `backend/tests/Unit/Support/PestLanesTest.php`, `backend/tests/Unit/Support/PestCoverageTest.php`, and `backend/tests/Feature/FinnGen/IsolationRollbackTest.php`.

## 2. Operator verification report (`codex:b20e65b3`)

Reported via Concord messages `9505abb7`, `85fcb0cd`, `c763f7a5`, `65be7e72`, and `39a07b8b`:

- `composer test:lanes` vs independent `git` listing accounted for **331/331** unique test files on the branch (126 Unit, 1 Integration, 66 API, 50 FinnGen, 87 other Feature, and 1 deliberate opt-in live-OMOP exception).
- Guard tests verified: negative test for unassigned test file exits `2`; synthetic failing child exit `42` preserved; 6 new unit tests in `PestLanesTest` and `PestCoverageTest` passed.
- CI now invokes `composer test -- --coverage-clover=coverage.xml`, runs the same five lanes as local development including `tests/Integration`, merges raw coverage once before writing Clover XML, and preserves the `32%` coverage floor step.
- Hosted `Backend (Laravel)` run (`163944383106`) covered 330 default test files: `2,045` passed / `44` skipped, `34.39%` (`27,073 / 78,713`) vs `32%` floor.
- Separate `app/Services/FinnGen` package run (`163944271072`) enforced exact package scope and non-zero exit propagation: `456` passed / `15` skipped at `89.9%` vs `80%` floor (fresh private disposable-service rerun: `454` passed / `17` skipped at `89.3%`).
- Removed unconditional `migrate:fresh --force` from `afterAll` in `backend/tests/Feature/FinnGen/IsolationRollbackTest.php:192` (test remains skipped pending its own disposable database).
- Pint, PHPStan (including targeted scripts), and `composer validate` passed; no schema changes outside disposable test services.

## 3. Follow-ups logged under M4.4

- Address the two real `migrate --force` calls in `backend/tests/Feature/FinnGen/FinnGenSourceToConceptMapSeedTest.php:9,49` before shared-database test runs.
- Investigate the reused-DB idempotency conflict observed in `backend/tests/Unit/FinnGen/EnforceFinnGenIdempotencyTest.php:112` when re-running against non-fresh test services.
