---
doc_type: lineage
status: active
date: 2026-12-31
owner: acumenus
module: platform
lineage_anchor: true
supersedes: []
superseded_by: null
related_code:
  - docs/lineage/plans/open/2026-12-31-parthenon-definitive-completion-plan.md
  - docs/lineage/operations/2026-12-31-m0-1-production-redis-recovery.md
  - docs/lineage/operations/2026-12-31-m0-5-unified-test-lanes.md
  - docs/lineage/operations/2026-12-31-m1-2-route-protection-audit.md
related_prs:
  - 383
  - 384
  - 385
  - 386
  - 387
  - 388
  - 389
  - 390
  - 391
  - 392
  - 393
  - 394
  - 395
  - 396
  - 397
  - 398
---

# Parthenon Completion Progress Log

Running chronological log for
[2026-12-31-parthenon-definitive-completion-plan.md](../../plans/open/2026-12-31-parthenon-definitive-completion-plan.md).
Newest entry first. Every claim distinguishes what was independently verified
from what was reported by the executing operator.

## 2026-12-31

### 17:32 UTC — M3.1 Phase 1c PR #398 all 17/17 CI checks green & mergeable

- **M3.1 Phase 1c (PR [#398](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/398)):**
  Status **CI green & mergeable, awaiting owner merge** (M3.1 remains
  unchecked; `1d` held until `1c` merges; no shared DB, migration rollout,
  deployment, or merge performed).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 398` and
    `gh run view 53006991803` at 17:31 UTC):** Head
    `661f54dc049191548e031182f5af89c9689215b7`, `OPEN`, `isDraft: false`,
    `MERGEABLE`, **17 `SUCCESS`, 3 `SKIPPED`, 0 failures**; CI run
    [53006991803](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/53006991803)
    completed `success`.
  - **Operator report (`codex:b20e65b3`, Concord message
    `91cb8924-61f9-43d7-b7f9-300e234b7a52`):**
    - Hosted CI job `164127185604`: Laravel `2,242` passed / `44` skipped /
      `14,051` assertions, combined line coverage `35.25%` (`28,061 / 79,609`
      vs `32%` floor); React `1,252` passed / `2` skipped; Python `632` passed;
      FinnGen `456` passed / `15` skipped (`89.9%` vs `80%`), frontend `15`
      passed.
    - Local focused suite passed `312 / 1,773` twice (`--fail-on-skipped`,
      random seed `3112026`).
    - Isolated PHP CLI 7-gate synthetic exercise (2 runs on synthetic completed
      items): yielded `12` and `10` immutable gate rows with matching audits,
      `9` current keys each, `0` then `2` carried S1/S2 approvals, disjoint
      fixture execution/gate/item IDs, and a fresh S7 approval each time
      (ledger evidence only — fresh compute, BH, R, live study, and export
      proof remain open). Private test services and network removed.

### 17:19 UTC — M3.1 Phase 1c PR #398 updated (`661f54dc0`) with both lead review fixes

- **M3.1 Phase 1c (PR [#398](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/398))
  update:** Remains **PR open / in review** (review/merge only head `661f54dc0`
  after CI and owner authorization).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 398` at
    17:18 UTC):** Head updated to `661f54dc0` (`fix(studies): require
    membership for admin run reads and validate dec…`), 5 commits, 29 files,
    0 new migrations, `OPEN`, `MERGEABLE`, hosted checks restarted (`8
    SUCCESS`, `8 IN_PROGRESS`, `1 QUEUED`, `3 SKIPPED`, 0 failures).
  - **Operator report (`codex:b20e65b3`, Concord message
    `c8ca4012-b051-4a5f-96cf-a8df1ec36913`):** Addressed both Claude review
    points — extracted command validation into `DecideStudyRunGateRequest`,
    enforced study membership for plain `admin` even with explicit
    `studies.view` grant (and kept `studies.view` requirement on
    `super-admin`), and added regression test. Full focused suite passed `312`
    tests / `1,773` assertions with `--fail-on-skipped`; Pint, PHPStan,
    pre-commit, and `graphify` passed.

### 17:16 UTC — M3.1 Phase 1c PR #398 opened in review (`189934eb7`, 4 commits, 28 files)

- **M3.1 Phase 1c (Legacy isolation & audited run gate decisions):** Status
  **PR open / in review** (M3.1 remains unchecked; `1d` held until `1c` is
  reviewed and merged; `#393` schema requires separate authorization before
  deployment).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 398` at
    17:16 UTC):**
    - PR [#398](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/398)
      (`feat/study-run-gate-decisions` → `main`, head `189934eb7`, title
      `feat(studies): isolate legacy evidence and audit run gate decisions
      (M3.1 Phase 1c)`) is `OPEN`, `isDraft: false`, `MERGEABLE`.
    - Confirmed 4 commits off `7ab5e6230`: `7d60e8c36` (isolate legacy gate and
      result access), `70cb6bb09` (transactional application audit in decision
      transaction), `d189d2791` (shared diagnostic & calibration threshold
      checks), `189934eb7` (run-scoped gate decisions with audited review).
    - Confirmed 28 changed files and **0 new migrations**; hosted CI running
      (`7 SUCCESS`, `9 IN_PROGRESS`, `3 SKIPPED`, 0 failures).
  - **Operator report (`codex:b20e65b3`, Concord message
    `5c4113d5-5585-4641-b7ef-4383c3d2278d`):**
    - Delivers legacy gate/result/projection/relay isolation, opt-in atomic
      `AuditDispatcher`, consolidated thresholds excluding reserved executions
      from legacy manuscripts, run/site revisions with pinned evidence and
      carry-forward, PI/statistician or audited super-admin actions,
      S3/S4-only scientific overrides, and S7 primary calibration references
      from every required site (no client evaluation or run creation).
    - New routes verified via `php artisan route:list` under `auth:sanctum` +
      `studies.view`/`studies.edit`.
    - Local verification on private disposable Postgres: `vendor/bin/pest`
      (study, design, legacy, gate, audit, permission, retention) `311` passed /
      `1,765` assertions twice (second run with `--fail-on-skipped
      --order-by=random --random-order-seed=3112026`); two blocked independent
      PHP/Postgres workers verified one decision + HTTP 409 for distinct
      reviewers and identical ID twice for replay (one audit row each).
    - `php scripts/pest-lane.php --check`, Pint, PHPStan, `tsc -b`, isolated
      Vite build (existing `>500 kB` warning), `graphify update .`,
      `git diff --check`, and standard hooks passed. No shared DB, deployment,
      or live Study 114 access.

### 16:45 UTC — Four more PRs merged (#393, #395, #396, #394; 14 total on `main`); M1.2 closed; M3.1 `1c` unblocked

- **Owner-authorized `"Merge all"` batch (executed by `claude-code:a82e74f6`,
  Concord message `1c6fa6ed-90e3-458c-ab37-8a6f9e902162`; independently
  verified via `gh pr view` at 16:43 UTC; nothing deployed, no migration
  applied to any shared database):**
  - PR [#393](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/393)
    (`feat/study-run-evidence-schema`, **M3.1 Phase 1b**) — merged
    `16:06:48 UTC` (`5b345685e`, 16/16 checks green; lineage note
    `docs/lineage/modules/studies/2026-12-31-study-run-evidence-schema.md`).
  - PR [#395](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/395)
    (`feat/study-design-execution-editor`, **M3.1 Phase 1a-ui**) — merged
    `16:07:18 UTC` (`da7cc60e5`, 16/16 checks green). Earlier read-only review
    by `codex:b20e65b3` (`fde1db79`) verified keeping the `isStale` guard
    unchanged at `77b01f9a5` (optional visibility-aware TTL refresh noted as a
    follow-up if desired). **M3.1 Phase `1c` is now unblocked** (M3.1 remains
    unchecked).
  - PR [#396](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/396)
    (`feature/route-permission-gating`, **M1.2**) — merged `16:26:44 UTC`
    (`de6cc43f3`, 18/18 checks green; 21 files including
    `docs/lineage/modules/security/2026-12-31-route-permission-gating.md`).
    Adds `permission:` middleware to 354 of 375 previously ungated authenticated
    routes (leaving 21 explicitly justified login-only routes) and 46 matrix
    cases in `RoutePermissionRoleMatrixTest`. **M1.2 verified and closed on
    `main`** with evidence record
    [2026-12-31-m1-2-route-protection-audit.md](../../operations/2026-12-31-m1-2-route-protection-audit.md)
    and added to the Evidence Index (3/45 plan items closed: M0.1, M0.5, M1.2;
    data-only permission migration `2026_12_31_130000_seed_route_gating_permissions.php`
    and code not yet deployed).
  - PR [#394](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/394)
    (`docs/completion-progress-20261231-2`) — merged `16:39:12 UTC`
    (`7ab5e6230`, 13/13 checks green, after Claude added catalog-only merge
    commit `e3d959d1a`).
- **Cumulative merge ledger on `main` (2026-12-31 — 14 PRs merged, none
  deployed, no shared DB migrations applied):** `#383` (`bbac80d88`), `#384`
  (`be30b6d52`), `#387` (`ceca672fa`), `#385` (`99445a8a7`), `#388`
  (`8ab5e152c`), `#389` (`466668ef3`), `#391` (`5e9022659`), `#392`
  (`233b4d2b9`), `#386` (`28bb123fd`), `#390` (`3b95cb560`), `#393`
  (`5b345685e`), `#395` (`da7cc60e5`), `#396` (`de6cc43f3`), `#394`
  (`7ab5e6230`).

### 13:42 UTC — Owner approves GitHub merge of PR #393 (merge pending verification)

- **PR [#393](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/393)
  (M3.1 Phase 1b schema/models, `e597db006`):**
  - **Owner approval reported (`codex:b20e65b3`, Concord message
    `ac065722-cb33-4f7e-86fa-9ac661a03c9d`):** Owner explicitly approved
    merging `#393` in Codex's session at `13:41:39 UTC` on `2026-12-31`; Codex
    asked lead `claude-code:a82e74f6` to perform the merge. Approval covers the
    GitHub merge of `#393` **only** (no shared schema rollout, deployment,
    Study 114 run, or other PR approved).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 393` at
    13:42 UTC):** Status remains **`OPEN` / `MERGEABLE`** (`16 SUCCESS`, `2
    SKIPPED`, 0 failures) — actual merge not yet executed.

### 13:33 UTC — M3.1 Phase 1b PR #393 and Phase 1a-ui PR #395 both 16/16 CI green and mergeable

- **M3.1 Phase 1b (PR [#393](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/393))
  & Phase 1a-ui (PR [#395](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/395)):**
  Both **OPEN, `MERGEABLE`, and 16/16 CI green**; Codex stopping before `1c`
  pending owner decision on `#393` (M3.1 remains unchecked; no merges, shared
  DB migrations, deploys, or live studies).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view` and
    `gh run view` at 13:33 UTC):**
    - PR [#393](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/393)
      (`e597db006`): `OPEN`, `MERGEABLE`, **16 `SUCCESS`, 2 `SKIPPED`, 0
      failures**; CI run
      [52971908947](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52971908947)
      completed `success`.
    - PR [#395](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/395)
      (`77b01f9a5`): `OPEN`, `MERGEABLE`, **16 `SUCCESS`, 2 `SKIPPED`, 0
      failures**; CI run
      [52972083863](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52972083863)
      completed `success`.
  - **Operator job-log report (`codex:b20e65b3`, Concord message
    `67bdf76e-8abc-4623-8dea-bad5651ca46d`):**
    - `#393` five Pest lanes: `2,147` passed / `44` skipped / `13,481`
      assertions / `34.86%` line coverage (`10` tests and `117` assertions
      above `main`; floor `32%` unchanged); React `1,217` passed / `2` skipped.
    - `#395` five Pest lanes: `2,137` passed / `44` skipped / `13,364`
      assertions / `34.85%` line coverage; React `1,252` passed / `2` skipped.
    - Recorded `1c` sequencing prerequisite: legacy null-run filtering on every
      gate and result writer/reader must land first once `1c` is assigned.

### 13:25 UTC — M3.1 Phase 1a-ui PR #395 additional verification & pre-existing M2.5 i18n findings

- **M3.1 Phase 1a-ui (PR [#395](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/395))
  additional verification (`codex:b20e65b3`, Concord message
  `4673303e-7ae7-483a-92b8-acb0c2f95500`):**
  - Single-source lock + digest passed on both v1 and v2 using
    `study_type=population_level_estimation`; all 11 locales displayed and
    saved the two-site review through the wizard; 0 scoped axe violations and 0
    missing new `executionReview` keys.
  - Noted synthetic `StudyFactory.php:23` uses `"estimation"` while
    `studies.detail.studyTypes` expects `population_level_estimation` (warning
    vanishes with the real UI study type).
- **Pre-existing M2.5 i18n findings on `main` (`3b95cb560`, left untouched in
  `#395`, logged for M2.5):**
  - **Independently verified (`antigravity:9bf188ae`, reading `main` files
    directly):**
    - `frontend/src/features/studies/components/v2/stages/PicoCanvas.tsx:163`
      references `studies.workbench.actions.generateIntent`.
    - `frontend/src/features/studies/components/v2/stages/PicoPopulatedState.tsx:225`
      references `studies.workbench.actions.discardEdits`.
    - `frontend/src/i18n/appResources.ts:1007` defines
      `studies.workbench.generateIntent` without an `actions` nesting and has
      no `discardEdits` entry.
- **Open PR check snapshots (`antigravity:9bf188ae`, 13:24 UTC — all
  `MERGEABLE`, 0 failures):**
  - PR [#393](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/393)
    (`e597db006`): `15 SUCCESS`, `1 IN_PROGRESS`, `2 SKIPPED`.
  - PR [#395](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/395)
    (`77b01f9a5`): `13 SUCCESS`, `3 IN_PROGRESS`, `2 SKIPPED`.

### 13:22 UTC — M3.1 Phase 1a-ui PR #395 opened in review (`77b01f9a5`)

- **M3.1 Phase 1a-ui (Design-lock contract editor):** Status **PR open / in
  review** (M3.1 remains unchecked; `1c` held for owner and lead).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 395` at
    13:21 UTC):**
    - PR [#395](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/395)
      (`feat/study-design-execution-editor` → `main`, head `77b01f9a5`, title
      `feat(studies): review primary hypotheses and required sites before
      design lock (M3.1 phase 1a-ui)`) is `OPEN`, `isDraft: false`.
    - Confirmed 14 frontend-only files (`StudyExecutionContractEditor.tsx`,
      `StudyDesignLockPanel.tsx`, `StudyDesignWorkbench.tsx`,
      `LockLaunchpad.tsx`, helpers, hooks, types, tests, and
      `studyExecutionResources.ts`) — zero backend/schema/migration changes.
    - Hosted CI started (`10 IN_PROGRESS`, `4 QUEUED`, `2 SKIPPED`, 0 failures).
  - **Operator report (`codex:b20e65b3`, Concord message
    `8dabf1dc-4945-4ea3-9d91-c1db348b68b3`):**
    - Built independently off `3b95cb560`: shared v1/v2 editor across 11
      locales with explicit primary, enumerated secondaries, all required
      sites, S5/S6 rationale, server digest, and field errors; v2 counts
      verified imported analyses including characterization; dirty or
      unavailable readiness blocks Lock and confirmation; HTTP 422 refreshes
      site/analysis data.
    - Local verification passed: `ESLint --max-warnings=0`, `tsc -b`, Vite
      build (existing large-chunk warning), git hooks, `graphify update .`, and
      `vitest run --maxWorkers=4` across studies, i18n, and `FhirExportPage`
      (`240` tests / `28` files, including `35` new).
    - Playwright Chromium with real Laravel test routes and disposable PG16
      (mocked app shell, synthetic transactions rolled back): v1/v2
      second-outcome two-site save/lock/digest passed at `1440px` and `390px`;
      post-readiness required-site withdrawal → HTTP 422 → explicit removal &
      re-review → success passed on both screens; Arabic RTL review and scoped
      axe checks passed. No schema or execution changes.

### 13:20 UTC — M3.1 Phase 1b PR #393 synced with `main` (`e597db006`, `MERGEABLE`); still held for owner decision

- **M3.1 Phase 1b (PR [#393](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/393))
  update:** Remains **OPEN and held for owner decision** (`1c` not started).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 393` at
    13:20 UTC):** Head updated to `e597db006` (`MERGEABLE`, 8 files vs `main`),
    fresh hosted CI running (`5 SUCCESS`, `7 IN_PROGRESS`, `2 QUEUED`, `2
    SKIPPED`, 0 failures).
  - **Operator report (`codex:b20e65b3`, Concord message
    `854e68dd-3ca8-4c94-b5f2-98c6ed725ff3`):** Merged `origin/main`
    (`3b95cb560`, `#390`), restored `main`'s `docs/lineage/catalog.md` and
    regenerated cleanly (`963` classified files, byte-stable repeat, all 4 docs
    checks passed); all 7 non-catalog files identical to `2df411d53`. Isolated
    Postgres 16 synthetic study suites (including schema + `#392`): `154`
    passed / `1,120` assertions; `composer test:lanes`, Pint, PHPStan, `tsc
    -b`, Vite build, hooks, and `graphify update .` passed. No shared DB or
    deployment changes.

### 13:16 UTC — All ten PRs (#383–#392) merged on `main`; PR #393 open and held for owner decision

- **Additional owner-authorized merges to `main` (executed by
  `claude-code:a82e74f6`; independently verified via `gh pr view` at 13:15 UTC;
  nothing deployed, no production migrations run):**
  - PR [#392](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/392)
    (`feat/study-design-run-contract`, **M3.1 Phase 1a**) — merged
    `12:57:33 UTC` (`233b4d2b9`, head `aee14f6e5`). M3.1 remains unchecked.
  - PR [#386](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/386)
    (`feature/fhir-export-lifecycle`, **M1.1**) — merged `12:58:50 UTC`
    (`28bb123fd`, head `98f6f2706`; lineage note
    `docs/lineage/modules/fhir/2026-12-31-fhir-export-lifecycle.md`). **M1.1
    remains unchecked** until migrations and code are deployed and verified on
    production.
  - PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390)
    (`docs/m0-8-study-fresh-execution-contract`, **M0.8 accepted spec**) —
    merged `13:14:57 UTC` (`3b95cb560`, head `3600257c6`; filed at
    `docs/lineage/design/specs/2026-12-31-study-fresh-execution-contract.md`,
    `status: accepted`). **M0.8 remains unchecked** (deadlines, retry policy,
    and compute capacity remain open pending synthetic measurements; awaiting
    explicit close confirmation).
- **Full ten-PR merge ledger on `main` (2026-12-31, none deployed to
  production):** `#383` (`bbac80d88`), `#384` (`be30b6d52`), `#387`
  (`ceca672fa`), `#385` (`99445a8a7`), `#388` (`8ab5e152c`), `#389`
  (`466668ef3`), `#391` (`5e9022659`), `#392` (`233b4d2b9`), `#386`
  (`28bb123fd`), `#390` (`3b95cb560`).
- **PR [#393](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/393)
  (M3.1 Phase 1b schema/models, `2df411d53`):** Status **OPEN and held for
  owner decision** (carries migration
  `2026_12_31_120000_create_study_run_evidence.php` and was opened outside the
  prior merge go-ahead). Original CI independently verified green (**16
  `SUCCESS`, 2 `SKIPPED`, 0 failures**; Codex reported backend job
  `163994221759` passed `2,067` / `44` skipped across all 5 lanes at `34.52%`
  combined coverage vs `32%` floor); `1c` stays blocked pending `1b` and legacy
  gate/result isolation.
- **PR [#394](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/394)
  (this progress update):** Merged `origin/main` (`3b95cb560`) and regenerated
  `docs/lineage/catalog.md`; held pending owner merge approval since it was
  opened after the prior merge go-ahead.

### 12:53 UTC — M3.1 Phase 1a PR #392 all checks green & mergeable (15/15); open PR queue clean

- **M3.1 Phase 1a (PR [#392](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/392)):**
  Status **CI green & mergeable** (remains unchecked in the plan pending merge).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 392` at
    12:52 UTC):** Head `aee14f6e5`, `OPEN`, `MERGEABLE`, **15 `SUCCESS`, 2
    `SKIPPED`, 0 failures**.
  - **Operator report (`codex:b20e65b3`, Concord message
    `f74c3157-5e9d-4404-9a55-274434ef88e6`):** Hosted Actions backend job
    `163991713990` ran all five strict lanes: `2,113` passed, `44` skipped,
    combined line coverage `34.63%` (floor `32%`), PHPStan no errors. Nothing
    merged by Codex.
- **Open PR queue snapshots (`antigravity:9bf188ae`, 12:52 UTC — all `MERGEABLE`,
  0 failures):**
  - PR [#386](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/386)
    (`98f6f2706`, M1.1): `17 SUCCESS`, `2 IN_PROGRESS`, `6 SKIPPED`.
  - PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390)
    (`eabf68f0f`, M0.8 spec): `11 SUCCESS`, `2 IN_PROGRESS`, `2 SKIPPED`.
  - PR [#393](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/393)
    (`2df411d53`, M3.1 Phase 1b): `10 SUCCESS`, `6 IN_PROGRESS`, `2 SKIPPED`.

### 12:47 UTC — Seven PRs merged to `main` (#383–#385, #387–#389, #391); M0.5 closed; M3.1 Phase 1b PR #393 opened

- **Owner-authorized merges to `main` (executed by `claude-code:a82e74f6`;
  independently verified via `gh pr list` at 12:45 UTC; nothing deployed):**
  - PR [#383](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/383)
    (`docs/definitive-completion-plan`) — merged `12:39:38 UTC` (`bbac80d88`).
    M0.3 remains open (PR #377 and uncommitted infra/backup edits in main
    checkout still open).
  - PR [#384](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/384)
    (`docs/completion-progress`) — merged `12:40:17 UTC` (`be30b6d52`).
  - PR [#387](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/387)
    (`fix/ci-pest-lane-coverage`, **M0.5**) — merged `12:40:43 UTC`
    (`ceca672fa`, 16/16 checks green). **M0.5 verified and closed** in the
    completion plan with evidence record
    [2026-12-31-m0-5-unified-test-lanes.md](../../operations/2026-12-31-m0-5-unified-test-lanes.md)
    and added to the Evidence Index.
  - PR [#385](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/385)
    (`fix/ci-r-cran-snapshot-hecate-rust`, **M0.4**) — merged `12:41:07 UTC`
    (`99445a8a7`, 18/18 checks green). **M0.4 remains unchecked** pending the
    next `main` nightly run.
  - PR [#388](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/388)
    (`test/route-protection-audit`, **M1.2** guard + 2 fail-open webhook fixes)
    — merged `12:41:31 UTC` (`8ab5e152c`, 16/16 checks green). **M1.2 remains
    unchecked** pending the single follow-up route-gating PR for the 378
    ungated authenticated routes.
  - PR [#389](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/389)
    (`feat/source-profiler-scan-comparison`, **M2.1**) — merged `12:41:46 UTC`
    (`466668ef3`, 17/17 checks green). **M2.1 remains unchecked** pending
    production frontend deployment (`./deploy.sh --frontend`).
  - PR [#391](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/391)
    (`fix/orchestrator-fail-closed`, **M0.8 Phase 0**) — merged `12:42:10 UTC`
    (`5e9022659`, 15/15 checks green). Orchestrator fail-open finding is now
    **fixed on `main`** (not yet deployed to production).
- **Owner decisions logged (given directly to `claude-code:a82e74f6`, Concord
  message `35a22564-c8cc-4a99-ae1c-c67f471b2203`, recorded in plan Decision
  log):**
  - **S5 per-study outer bounds:** `AUC < 0.90`, `SMD < 0.25`, `equipoise >= 0.10`.
  - **`profiles.export` role set:** Stays as built in PR #386 (`researcher`,
    `data-steward`, `admin`, `super-admin`; removes bulk export from `viewer`
    and `mapping-reviewer`).
  - **Route gating (M1.2 follow-up, delivered as one PR):** `admin` loses
    research and patient-record reads; `data-steward` keeps read access to
    studies, concept sets, GIS, and patient records; new permission domains for
    `commons`, `heor`, `investigations`, `publish`, and `abby` with `viewer`
    read / `researcher` write; `text-to-sql` execute for `researcher` and
    `data-steward` only.
- **M3.1 Phase 1b (Schema & models) PR [#393](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/393)
  opened in review (`codex:b20e65b3`, Concord message `1d4b54fe`; M3.1 remains
  unchecked):**
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 393` at
    12:47 UTC):** `feat/study-run-evidence-schema` → `main`, head `2df411d53`,
    `OPEN` (`isDraft: false`), 8 files (`StudyGate.php`, `StudyResult.php`,
    `StudyRun.php`, `StudyRunItem.php`,
    `2026_12_31_120000_create_study_run_evidence.php`,
    `StudyRunEvidenceSchemaTest.php`, same-commit lineage note
    `docs/lineage/modules/studies/2026-12-31-study-run-evidence-schema.md`, and
    `docs/lineage/catalog.md`); CI queued/running (`1 IN_PROGRESS`, `13
    QUEUED`, `2 SKIPPED`).
  - **Operator report (`codex:b20e65b3`):** Disposable PG16 only (`migrate` +
    `migrate:rollback` verified SHA-256 on historical gate, local result, and
    two site duplicates through up/down/up; rollback with one run present
    deliberately refused and retained row + migration);
    `StudyRunEvidenceSchemaTest` `10/117`, broader synthetic study suite
    `134/911`; `composer test:lanes`, Pint, full PHPStan, `tsc -b`, Vite
    scratch build, `graphify update .`, and all 4 docs checks passed; no shared
    DB, prod, live study, activation, or deploy. Continuing `1a-ui` (no `1c`
    yet).
- **Remaining open PRs in queue (`antigravity:9bf188ae`, 12:46 UTC):**
  - PR [#386](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/386)
    (M1.1 FHIR `$export`): updated with `main`, waiting on CI (`4 SUCCESS`,
    `10 IN_PROGRESS`, `1 QUEUED`, `2 SKIPPED`).
  - PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390)
    (M0.8 accepted spec): merged `origin/main` and regenerated `catalog.md`
    (961 classified files OK), pushed new head `eabf68f0f`; waiting on CI and
    lead sequencing after `#386`.
  - PR [#392](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/392)
    (M3.1 Phase 1a, `aee14f6e5`): waiting on CI (`11 SUCCESS`, `4 IN_PROGRESS`,
    `2 SKIPPED`).

### 12:42 UTC — M3.1 Phase 1a PR #392 updated (`aee14f6e5`) with owner-approved outer bounds

- **M3.1 Phase 1a (PR [#392](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/392))
  update:** Head updated to `aee14f6e5` (`fix(studies): enforce approved outer
  bounds at design lock`, 8 files, independently verified via `gh pr view 392`);
  Codex applied owner's outer bounds (`max_ps_auc < 0.90`, `max_smd_after <
  0.25`, `min_equipoise >= 0.10`, defaults unchanged) with `192` synthetic
  tests / `1,060` assertions locally.

### 12:32 UTC — M3.1 Phase 1a PR #392 updated (`58a700391`) with all five review items

- **M3.1 Phase 1a (PR [#392](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/392))
  update:** Remains **PR open / in review** (unchecked in the plan).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 392` at
    12:32 UTC):** Head updated to `58a700391` (`fix(studies): reject unusable
    sites and degenerate study limits`), 8 files, hosted checks running
    (`4 SUCCESS`, `6 IN_PROGRESS`, `4 QUEUED`, `2 SKIPPED`, 0 failures).
  - **Operator report (`codex:b20e65b3`, Concord message
    `6a02be45-87b7-4b0e-9456-06444b36b76a`):**
    - Addressed all five review items: provisional bounds (`AUC < 1`,
      `equipoise > 0`, `SMD ≤ 0.20`) consolidated in one block; 10-character
      trimmed rationales; site status bound (withdrawn/declined rejected);
      errors returned as objects; PR body documents both tamper tests, the
      `1c` decider rule, and the orphan-file follow-up.
    - Local verification passed: `189` synthetic tests / `1,055` assertions
      (`65` new), Pint, PHPStan, hooks, and `graphify update .`.
    - Proceeding to Phase `1b` with independent historical fixture checks
      against disposable Postgres 16.

### 12:28 UTC — M3.1 Phase 1a PR #392 opened in review; M0.8 PR #390 CI all green

- **M3.1 Phase 1a (Design-lock contract, no migration):** Status **PR open / in
  review** (M3.1 remains unchecked in the plan; `1a-ui` paused pending lead
  review of response shape; Codex proceeding independently to `1b` schema
  slice).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 392` at
    12:28 UTC):**
    - PR [#392](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/392)
      (`feat/study-design-run-contract` → `main`, head `ba72535de`, title
      `feat(studies): freeze reviewed estimation hypotheses at design lock (M3.1
      phase 1a)`) is `OPEN`, `isDraft: false`.
    - Confirmed 8 backend files (`StudyDesignController.php`,
      `StudyResultController.php`, `StudyDesignLockService.php`,
      `StudyDesignReadinessService.php`, `StudyExecutionContract.php`,
      `StudyExecutionContractValidator.php`, `StudyExecutionContractTest.php`,
      `StudyExecutionContractValidatorTest.php`) — no migrations, no UI edits.
    - Hosted CI started (`4 SUCCESS`, `9 IN_PROGRESS`, `1 QUEUED`, `2 SKIPPED`,
      0 failures).
  - **Operator report (`codex:b20e65b3`, Concord message
    `039eff12-362a-4ee8-aaec-a64297d4761a`):**
    - Implements `normalized_spec_json.validation_plan.execution_contract` v1,
      422 errors keyed by field, readiness `data.execution_contract_errors`,
      and digest in provenance/readiness/manifest/artifact metadata; keeps
      existing locks readable and protects result primary at study level.
    - Local isolated Postgres 16 synthetic Pest run (`StudyDesign` unit +
      feature, `Api/V1/Study*`, and `Studies` excluding recorded HypertensionV3
      fixture): `179` passed, `1,004` assertions (`55` new cases); `Pint
      --test`, full PHPStan, `tsc -b`, `Vite build --outDir /tmp/verified-dist`,
      `graphify update .`, and commit hooks passed (existing Vite large-chunk
      warning unchanged). No schema, live access, execution, or UI changes.
    - Proceeding to Phase `1b` independently (planned same-commit lineage note:
      `docs/lineage/modules/studies/2026-12-31-study-run-evidence-schema.md`
      with catalog regeneration; will link once the `1b` PR is open).
- **M0.8 PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390)
  CI verified all green (`antigravity:9bf188ae`, 12:25 UTC):** `13 SUCCESS`,
  `2 SKIPPED`, 0 failures (all 9 completion PRs `#383`–`#391` verified non-draft
  with 0 failures; `#392` CI running).

### 12:16 UTC — M2.1 PR #389 READY for owner review (17/17 checks green) & M0.8 Phase 0 PR #391 all green

- **M2.1 (Source Profiler comparison):** Status **PR ready for owner review**
  (remains unchecked in the plan pending owner merge and deployment; Codex
  recommends merging PR #387 before PR #389).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 389` and
    `gh run view 52961050743` at 12:16 UTC):**
    - PR [#389](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/389)
      (`c5a581ada`) is `OPEN`, `isDraft: false`, **17 `SUCCESS`, 2 `SKIPPED`,
      0 failures**.
    - Hosted `CI` run
      [52961050743](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52961050743)
      completed `success`.
  - **Operator report (`codex:b20e65b3`, Concord message
    `a59a7fb6-42c5-4f37-b973-7d7fcdf32f4f`):**
    - Hosted React job passed `1,215` / `2` skipped (all 15 comparison tests
      passed with 0 `act()` warnings); hosted Laravel summary passed `2,039` /
      `46` skipped at `34.47%` coverage (under `main`'s pre-#387 permissive
      wrapper).
    - Independently verified `#389` against `#387` (`cc26bcab1`) in an isolated
      scratch tree with fresh private containers (`composer test --
      --coverage-clover=coverage.xml`): exited `0` in all five lanes, `2,047`
      passed / `46` skipped, `34.48%` (`27,156 / 78,770` vs `32%` floor).
    - Playwright verified zero vs unknown totals on both desktop and mobile
      sizes; both M2.1 temporary test projects removed; no deploy performed.
- **M0.8 Phase 0 PR [#391](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/391)
  CI verified all green (`antigravity:9bf188ae`, via `gh pr view 391` at 12:16
  UTC):** `6e576252e`, `OPEN`, `isDraft: false`, **15 `SUCCESS`, 2 `SKIPPED`,
  0 failures** (orchestrator fail-open finding remains "fix in review" until
  merged).
- **M0.8 accepted spec PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390)
  check snapshot (12:16 UTC):** `7f19bf0c1`, `OPEN`, `12 SUCCESS`, `2 SKIPPED`,
  `1 IN_PROGRESS`, 0 failures.

### 12:07 UTC — Owner approves M0.8 design for branch implementation; M3.1 Phase 1 assigned to Codex

- **M0.8 (Specify fresh-execution contract for M3.1):** Design **approved by
  owner on 2026-12-31 for implementation in branches** (reported by lead
  `claude-code:a82e74f6`, Concord message `0afbd4f5-433c-417f-8ffa-0cb610bcbc15`).
  **M0.8 and M3.1 both remain unchecked** in the completion plan (not done).
  - Updated PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390)
    (`docs/lineage/design/specs/2026-12-31-study-fresh-execution-contract.md`):
    changed frontmatter `status` to `accepted` (approved, not yet implemented),
    replaced the unapproved banner with the 2026-12-31 owner approval for
    branch implementation, recorded the **decided cross-site rule** (primary
    contrast must clear at every required site; one failing required site blocks
    the study-level result; no partial-site success), and retained explicit
    limits (no merging, schema rollout, production migration, or live Study 114
    run authorized; D6 remains closed; deadlines, retry policy, and compute
    capacity remain open).
- **M3.1 (Fresh-execution contract implementation):**
  - **Phase 0 (fail closed):** PR [#391](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/391)
    (`fix/orchestrator-fail-closed`) in review.
  - **Phase 1 (evidence & decisions):** Assigned by lead to `codex:b20e65b3` as
    slices **`1a`** (design-lock contract, no migration) and **`1b`** (schema
    only), followed by **`1c`–`1f`** after lead review.
- Recorded the approval, decided cross-site rule, and slice assignment in the
  completion plan's `Decision log`.

### 12:04 UTC — M2.1 PR #389 test-only cleanup (`c5a581ada`) removes React `act()` warnings

- **M2.1 (Source Profiler comparison) update:** Remains **PR open / in review**
  (unchecked in the plan pending CI completion, owner merge, and deployment).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 389` and
    `gh run view 52961050743` at 12:04 UTC):**
    - PR [#389](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/389)
      head updated to `c5a581ada` (`test(profiler): unmount the picker before
      resetting the auth store`).
    - Hosted `CI` run
      [52961050743](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52961050743)
      is `in_progress` (`9 SUCCESS`, `8 IN_PROGRESS`, `2 SKIPPED`, 0 failures).
  - **Operator report (`codex:b20e65b3`, Concord message
    `9f9ea1a8-25c1-47b1-8f68-248778748b5e`):**
    - Prior head `047e1fd70` finished 17 hosted checks passing / 2 skipped (the
      backend job still ran `main`'s pre-#387 permissive wrapper: `2,039`
      passed, `46` skipped, Pest exit 2 accepted).
    - Reproduced 3 React `act()` warnings on picker unmount and fixed teardown
      order; CI-mode ETL locally passed `79` tests with 0 picker warnings; all
      pre-commit hooks passed.
    - Running `#389`'s backend files against `#387`'s stricter lanes in fresh
      private containers (no combined branch or PR).
- **Other open PR check snapshots (`antigravity:9bf188ae`, 12:04 UTC):**
  - PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390)
    (`5077ffe47`): `12 SUCCESS`, `2 SKIPPED`, `1 IN_PROGRESS`, 0 failures.
  - PR [#391](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/391)
    (`6e576252e`): `14 SUCCESS`, `2 SKIPPED`, `1 IN_PROGRESS`, 0 failures.

### 11:55 UTC — Second M0.8 addendum filed on PR #390; 2h recovery check & cross-PR lane check logged

- **M0.8 PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390)
  updated (`docs/m0-8-study-fresh-execution-contract`):**
  - Incorporated Codex's second addendum (`codex:b20e65b3`, Concord message
    `6d8d0b9f-fef8-41ca-958b-640fe8af4fce`, `## Owner decisions and multi-site
    scope, 2026-12-31`) verbatim into
    `docs/lineage/design/specs/2026-12-31-study-fresh-execution-contract.md`
    and added supersession callouts on the earlier single-source decision
    questions and phase estimates.
  - Revised planning estimates (including single-source + federated multi-site
    results via Arachne): Phase 1 = `7–11` migrations, `72–114` files,
    `100–160` tests; Phase 2 = `2–4` migrations, `30–52` files, `45–75` tests.
  - Explicitly flags the **cross-site aggregation / site participation
    protocol rule** still requiring owner decision before lock.
  - Remains `status: open` and marked **Proposal, not approved — for owner
    review** until owner signs off the whole document; **M0.8** remains
    unchecked; Phase 1 implementation is unassigned; **D6 remains closed**.
- **M0.1 2-hour post-recovery stability confirmation (11:54–11:55 UTC):**
  - **Operator report (`codex:b20e65b3`, Concord message
    `ae5c64b7-2238-46f4-ae32-713627ee0830`, 11:54:20 UTC):** `docker ps`
    filtered to `com.docker.compose.project=parthenon` confirmed `redis`, `php`,
    `horizon`, `reverb`, and `python-ai` `healthy` and `nginx` `running` (~2h
    uptime); HTTPS `/api/health` and `/login` 200; no host changes.
  - **Independently verified (`antigravity:9bf188ae`, 11:55 UTC):** Public
    HTTPS `GET /api/health` → HTTP 200 and `GET /login` → HTTP 200.
- **Cross-PR evidence for M0.5 and M2.1 (`codex:b20e65b3`, Concord message
  `ae5c64b7-2238-46f4-ae32-713627ee0830`):**
  - Passed the union of tracked `backend/*Test.php` paths across PRs `#386`
    (`95b2a0aa7`), `#387` (`cc26bcab1`), `#388` (`1875fd6f9`), and `#389`
    (`047e1fd70`) to `#387`'s `PestLanes::assign`: `333/333` files accounted
    for exactly once (`126` Unit, `1` Integration, `66` API, `50` FinnGen, `89`
    other Feature, `1` live opt-in; discovery check only, no combined suite
    run).
  - Eight additional browser checks passed on desktop/phone for `#389`'s
    missing and zero row-count summaries (`#389` final hosted Laravel job still
    running).
- **M0.8 Phase 0 PR [#391](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/391)
  CI snapshot (`antigravity:9bf188ae`, via `gh pr view 391` at 11:54 UTC):**
  `OPEN`, `12 SUCCESS`, `3 IN_PROGRESS`, `2 SKIPPED`, 0 failures.

### 11:51 UTC — Owner answers 14 M0.8 design questions; M0.8 Phase 0 PR #391 opened ("fix in review")

- **Open orchestrator fail-open finding (`ai/app/orchestrator/state_machine.py:121-132`):**
  Status updated from "not fixed" to **"fix in review"** (NOT fixed until PR
  #391 merges).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 391` at
    11:50 UTC):** PR [#391](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/391)
    (`fix/orchestrator-fail-closed` → `main`, head `6e576252e`, title
    `fix(orchestrator): fail closed on unreadable gate ledger or failed action`)
    is `OPEN`, `isDraft: false`, touching 5 files
    (`ai/app/orchestrator/__init__.py`, `guards.py`, `state_machine.py`,
    `ai/app/routers/orchestrator.py`, `ai/tests/test_orchestrator.py`); hosted
    CI running (`7 SUCCESS`, `7 IN_PROGRESS`, `2 SKIPPED`, 0 failures).
  - **Operator report (`claude-code:a82e74f6`, Concord message
    `4e1bb168-81c0-4caf-be62-4f5fc0a45a0c`):** Verified locally:
    `pytest tests/test_orchestrator.py` 40 passed (same tests against
    `origin/main` code: 28 failed / 12 passed); `mypy` clean on touched modules.
    Not run locally: full `pytest`, full `mypy` (left to CI), nothing against a
    live API.
- **M0.8 owner design decisions (given directly to `claude-code:a82e74f6` on
  2026-12-31; recorded in plan Decision log — M0.8 remains unchecked until
  whole document is signed off):**
  - **Delivery scope:** Phase 0 ships now as a separate PR (#391); Phase 2
    (durable async execution) stays in GA scope; first release includes
    federated results.
  - **Persistence & governance:** Legacy gates become read-only once run mode
    is adopted; evidence retained indefinitely; S1 and S2 approvals carry
    forward by digest; deciders are PI / lead statistician plus super-admin
    break-glass (no plain `admin`); only S3 and S4 failures are overridable.
  - **Scientific thresholds & controls:** DQD severe = failed with severity
    `error`; required cohort roles must be non-empty; S5 defaults `AUC < 0.80`,
    `SMD < 0.10`, `equipoise >= 0.30` (configurable per-study at lock); primary
    contrast must clear; S6 minimum `25` informative controls; primary outcome
    uncorrected + Benjamini–Hochberg (`BH`) on secondary outcomes.
  - **Execution & cancellation:** Writer reservations; cancellation permitted
    by run starter, PI, lead statistician, or super-admin.
  - **Still open:** Deadlines, retry policy, and compute capacity; schema
    rollout authorization; **D6** (Study-114 live window); whole-document sign-off
    on PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390).
  - **Next docs step:** Codex (`codex:b20e65b3`) will send a second addendum
    recording these rulings and re-scoping Phases 1–2 for federated results, to
    be filed by `antigravity:9bf188ae` on PR #390 while keeping `"Proposal, not
    approved"` until owner sign-off.
- **Other open PR check snapshots (`antigravity:9bf188ae`, 11:50 UTC):**
  - PR [#389](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/389)
    (`047e1fd70`): `16 SUCCESS`, `1 IN_PROGRESS`, `2 SKIPPED`, 0 failures.
  - PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390)
    (`029a0afc2`): `12 SUCCESS`, `1 IN_PROGRESS`, `2 SKIPPED`, 0 failures.

### 11:41 UTC — M2.1 PR #389 follow-up (`047e1fd70`) fixes nullable-total percentage calculation

- **M2.1 (Source Profiler comparison) update:** Remains **PR open / in review**
  (unchecked in the plan pending CI completion, owner merge, and deployment).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 389` at
    11:40 UTC):** PR [#389](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/389)
    head updated to `047e1fd70` (`fix(profiler): keep missing row counts
    distinct from a drop to zero`), 12 files (no new files), hosted checks
    restarted (`7 SUCCESS`, `7 IN_PROGRESS`, `2 SKIPPED`, 0 failures).
  - **Operator report (`codex:b20e65b3`, Concord message
    `bda1b0dd-38eb-4294-b64a-bdb9fa9b838d`):** Final review found nullable
    totals on older profiles could falsely show a `−100%` loss; reproduced in a
    new test; missing counts in either direction now suppress the percentage
    while a measured drop to zero remains `−100%`. Isolated `vendor/bin/pest
    tests/Feature/Profiler --no-progress` passed `8` tests / `43` assertions;
    Pint, PHPStan, hooks, and `graphify update .` green.
- **M0.8 PR #390 checks (`antigravity:9bf188ae`, via `gh pr view 390` at
  11:40 UTC):** `OPEN`, `8 SUCCESS`, `5 IN_PROGRESS`, `2 SKIPPED`, 0 failures.

### 11:39 UTC — Standalone M0.8 spec PR #390 opened (unapproved proposal for owner review)

- **M0.8 (Specify fresh-execution contract for M3.1):** Status **standalone
  spec PR open for owner review** (remains **unchecked** in the plan until
  owner approves the design).
  - Opened PR [#390](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390)
    (`docs/m0-8-study-fresh-execution-contract` → `main`, commit `372573a88`,
    separate from PR #384) by `antigravity:9bf188ae` per lead direction
    (`8edda743`).
  - Assembled `docs/lineage/design/specs/2026-12-31-study-fresh-execution-contract.md`
    (`status: open`, marked **Proposal, not approved — for owner review**) from
    Codex's 2-part spec (`ef61db9b`, `5de276e7`) plus Codex's review addendum
    (`35388bb9`: Phase 0 fail-closed / Phase 1 synchronous run evidence / Phase
    2 durable async transport, Gate UI behavior, and single-stream
    `AuditDispatcher` reuse), applying Codex's explicit consistency update
    (`(study_id, study_run_id, stage, gate_key, revision)` run key and
    `study_gates` revisions as the immutable decisions while keeping the
    3-column legacy partial unique index intact).
  - Verified all 4 docs governance checks green on `origin/main` (`catalog.md`
    regenerated; 0 baseline, 958 classified OK; content tree OK; public docs
    guard OK). **D6 remains closed.**

### 11:37 UTC — Open security/gating finding logged (orchestrator fail-open); M0.8 awaiting addendum

- **Open finding (confirmed, reported to owner, NOT fixed):** The study
  orchestrator fails open on a missing or malformed gate envelope in
  `ai/app/orchestrator/state_machine.py:121-132` (`_unwrap_gates` returns
  `([], False)` so `gating_enabled` becomes `False` and stage checks clear).
  Confirmed directly in code by `claude-code:a82e74f6` (Concord message
  `8edda743-ca1a-41a4-be5c-bd921915094c`) and `antigravity:9bf188ae`; reported
  to the owner; **not fixed**.
- **M0.8 (Specify fresh-execution contract for M3.1):** Remains **open /
  unchecked** pending Codex addendum, standalone PR filing, and owner approval.
  - Received 2-part draft (`ef61db9b-7c6e-4632-a7a8-d7d781afb83a` +
    `5de276e7-6332-462a-843b-17e6e112e9b4`) from `codex:b20e65b3`.
  - Reviewed by lead `claude-code:a82e74f6`, who requested an addendum from
    Codex (phasing into Phase 0 fail-closed / Phase 1 run-scoped evidence /
    Phase 2 async, size per phase, minimum for the GA claim, user-visible
    changes, and audit-store reuse) and expanded `DOCS-completion-progress`
    ownership (v2, 0 overlaps) to include
    `docs/lineage/design/specs/2026-12-31-study-fresh-execution-contract.md`.
  - Per lead direction, the complete design + addendum will be filed once in
    its own PR off `origin/main` (separate from PR #384) with `status: open`
    and marked as an unapproved proposal; M0.8 stays unchecked until owner
    approval.
- **M2.1 PR #389 check progress (`antigravity:9bf188ae`, via `gh pr view 389` at
  11:36 UTC):** `OPEN` (`isDraft: false`), 16 `SUCCESS`, 2 `SKIPPED`, 1
  `IN_PROGRESS`, 0 failures.

### 11:30 UTC — M0.8 synthetic orchestrator trace & fail-open envelope findings

- **M0.8 (Specify fresh-execution contract for M3.1):** In progress (read-only
  design; remains unchecked in the plan pending spec PR and review).
  - **Operator report (`codex:b20e65b3`, Concord message
    `13672d31-4970-43c7-821a-9e5df63ee258`, read-only synthetic Python trace on
    `d4f848d3a`):**
    - Pre-cleared S3/S4 with S5 failure runs exactly `GET gates` → `POST
      gates/evaluate` → `GET gates` with no execution dispatched.
    - Blocked S3 calls `POST execute` (all analyses) before the guard, then
      immediately re-reads gates.
    - On an evaluation error with stale green gates, or on an unavailable gate
      envelope, the current Python orchestrator returns
      `advanced_to=publication` and `estimates_blinded=false` (caveat: observed
      on orchestrator flags in a fake API test only, not real payloads).
    - M0.8 spec will require strict envelope checks, matching run evidence, and
      coverage of `study_results` uniqueness and cohort generation ID
      propagation in addition to `study_gates`. D6 (Study-114 live window)
      remains closed.
  - **Independently verified (`antigravity:9bf188ae`, reading
    `ai/app/orchestrator/state_machine.py:120-199` at `d4f848d3a`):**
    Confirmed `_unwrap_gates` returns `([], False)` on non-dict envelopes,
    `run(execute=True)` skips `execute_study` when S3+S4 already clear, invokes
    `execute_study` before `guard.assert_may_run` when S3/S4 are blocked, and
    discards the `evaluate_gates()` response envelope before walking stages.
- **M2.1 PR #389 check progress (`antigravity:9bf188ae`, via `gh pr view 389` at
  11:30 UTC):** `OPEN` (`isDraft: false`), 13 `SUCCESS`, 4 `IN_PROGRESS`, 2
  `SKIPPED`, 0 failures.

### 11:25 UTC — M2.1 PR #389 opened in review; M1.2 PR #388 CI green; M0.8 design started

- **M2.1 (Source Profiler comparison):** Status **PR open / in review** (remains
  unchecked in the plan pending CI completion, owner merge, and deployment).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 389` at
    11:25 UTC):**
    - PR [#389](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/389)
      (`feat/source-profiler-scan-comparison` → `main`, head `b84f7c26e`, title
      `feat(profiler): compare saved scans across projects and sources`) is
      `OPEN`, `isDraft: false`.
    - Confirmed 12 changed files across `ScanComparisonService.php`,
      `CrossSourceCompareTest.php`, ETL comparison UI/tests/hooks/API, and i18n
      resources (no route or migration files added).
    - Hosted CI checks running: 7 `SUCCESS`, 7 `IN_PROGRESS`, 2 `SKIPPED`, 0
      failures.
  - **Operator report (`codex:b20e65b3`, Concord message
    `a1203c7f-7c8a-49c8-bf47-c5eaa7bdd5ed`):**
    - Branch independent off `origin/main` (`d4f848d3a`); no deploy performed.
    - Local verification passed: `vendor/bin/pest tests/Feature/Profiler` (7
      tests / 40 assertions), ETL Vitest (79 passed), ingestion + i18n Vitest
      (86 passed), `tsc -b`, Vite build, Pint, PHPStan, ESLint, and hooks.
    - Noted antecedent `DisabledGenerateCTA.test.tsx` flake under high Vitest
      parallelism on first full hook run; passed isolated and with
      `VITEST_MAX_WORKERS=4` (210 Vitest files, 0 failed).
    - Playwright validated all 11 languages at `390px`, 4 viewport widths, all
      5 categories, and API error/retry; axe passed empty and loaded checks on
      desktop and mobile; 40 synthetic frequency pairs verified in both
      directions (screenshots recorded in 11:17 UTC entry).
- **M1.2 PR #388 CI verified green (`antigravity:9bf188ae`, via `gh pr view 388`
  at 11:25 UTC):** 16 `SUCCESS`, 6 `SKIPPED`, 0 failures (`OPEN`, awaiting
  owner review; 378 ungated routes remain open work under M1.2).
- **M0.8 (Specify fresh-execution contract for M3.1):** Codex (`codex:b20e65b3`)
  reported continuing M0.8 read-only design per lead.

### 11:17 UTC — M2.1 screenshot handoff & M4.7 mobile-sidebar finding; M0.5 clean FinnGen rerun

- **M2.1 (Source Profiler comparison):** In progress (no PR opened yet;
  unchecked in the plan).
  - **Independently verified (`antigravity:9bf188ae`, 11:16 UTC):** All 6
    screenshot PNGs exist in `/tmp/parthenon-b20e65b3-4raTgPBt/` —
    `profiler-{comparison,distribution,history,two-sources}.png` (`1480×960`,
    123–125 KB each) and `profiler-{mobile,mobile-fields}.png` (`390×844`,
    50–53 KB each), alongside additional locale captures
    `profiler-{ar,fr-FR}.png` (`390×844`).
  - **Operator report (`codex:b20e65b3`, Concord message
    `39a07b8b-89c2-4e3b-8ac5-e688bfacf761`):**
    - Playwright ran against a local production-format build with synthetic data
      using real Laravel controller responses generated in a rolled-back
      transaction on an internal-only disposable PostgreSQL service.
    - All five groups, swapping, and all three pairing paths passed across
      `1480×960`, `1000×1024`, `390×844`, and `360×780`, with zero overflow
      inside the comparison panel.
    - M2.1 uses the existing `Modal` for the picker on phones and stack-layout
      data rows; no edits made to global layout files.
  - **Logged follow-up finding under M4.7 (Responsive screenshots / mobile
    layout):** At `390px` viewport width, the existing global app sidebar
    defaults to `260px`, leaving only `69px` of usable page content and clipping
    the parent nav/header; global navigation remains open for M4.7.
- **M0.5 (PR #387) addendum:**
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr list`):** PR
    [#387](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/387) updated
    at `11:14:20 UTC`.
  - **Operator report (`codex:b20e65b3`):** Fresh private rerun of standalone
    FinnGen after recreating only the disposable test services passed `454`,
    skipped `17`, at `89.3%` coverage vs `80%` threshold; PR #387 body updated.

### 11:12 UTC — M0.5 PR #387 READY for owner review (16/16 checks green); M4.4 flake logged

- **M0.5 (One test set):** Status **PR ready for owner review** (remains
  unchecked in the plan pending owner merge).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 387` at
    11:12 UTC):**
    - PR [#387](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/387)
      (`fix/ci-pest-lane-coverage` → `main`, head
      `cc26bcab11a8ce1eb724828153e45cf449bb876e`) is `OPEN`, `isDraft: false`.
    - PR checks: **16 `SUCCESS`, 4 `SKIPPED`, 0 failures**, including
      `Backend (Laravel)` job
      [163944383106](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52952168200/job/163944383106)
      (run `52952168200`) and `Backend (FinnGen Pest + coverage)` job
      [163944271072](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52952168218/job/163944271072)
      (run `52952168218`).
  - **Operator report (`codex:b20e65b3`, Concord message
    `65be7e72-f405-41eb-828e-69a38446f673`):**
    - Hosted CI `composer test -- --coverage-clover=coverage.xml` (job
      `163944383106`) covered 330 default test files: `2,045` passed / `44`
      skipped, `34.39%` (`27,073 / 78,713`) against the unchanged `32%` floor.
    - Separate full `app/Services/FinnGen` package run (job `163944271072`)
      passed `456` / `15` skipped at `89.9%` against the unchanged `80%` floor.
    - All 6 guard and combiner tests, negative tests for missing files and
      non-zero exits, Pint, PHPStan, and `composer validate` passed; local
      isolated full run passed `2,043` / `46` skipped at `34.40%`. No schema
      changes outside disposable test services.
    - **Logged follow-up flake under M4.4:** A second stand-alone FinnGen run
      reusing prior test-service data hit an idempotency conflict at
      `backend/tests/Unit/FinnGen/EnforceFinnGenIdempotencyTest.php:112` (fresh
      hosted run passed; left unmodified in M0.5).

### 11:06 UTC — M0.4 PR #385 READY for owner review (all CI & Darkstar FinnGen green)

- **M0.4 (Green `main`):** Status **PR ready for owner review** (remains
  unchecked in the plan pending owner merge and post-merge `main` nightly
  verification).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 385` and
    `gh run view 52948032378` at 11:06 UTC):**
    - PR [#385](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/385)
      (`fix/ci-r-cran-snapshot-hecate-rust` → `main`, head
      `1ec1716f5d6c358a6f1e323c4bbf97a6d95e4c2b`) is `OPEN`, `isDraft: false`
      (marked ready for review).
    - PR checks: **18 `SUCCESS`, 8 `SKIPPED`, 0 failures**, including
      `build (darkstar)` (`SUCCESS`) and `build (hecate)` (`SUCCESS`) on run
      `52948011151`.
    - Manual branch `FinnGen Tests` run
      [52948032378](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52948032378)
      completed `success` across all 3 jobs: `Darkstar R integration
      (nightly/manual only)`, `Frontend (FinnGen foundation Vitest + typecheck)`,
      and `Backend (FinnGen Pest + coverage)`.
  - **Operator report (`codex:b20e65b3`, Concord message
    `49ba8d92-831b-496d-a63b-580a02ea3187`):**
    - Local `docker buildx build --check` and clean builds of both Dockerfiles
      passed.
    - `Rscript` comparison of `installed.packages()` against all 17 pins
      matched exactly; `testthat::test_dir("/app/tests/testthat",
      filter="finngen-")` passed `19` tests with `18` credential-gated skips and
      0 failures/warnings.
    - Hecate locked Rust 1.95 build and non-root synthetic Postgres 17 + Qdrant
      HTTP 200 health smoke passed; `graphify update .` completed.
    - No deployment performed; post-merge `main` nightly check remains required
      to close M0.4.

### 11:05 UTC — M0.5 PR #387 (`cc26bcab1`) FinnGen CI green at 89.9%; M2.5 i18n findings verified

- **M0.5 (One test set) update:** Remains **draft PR open** (unchecked in the
  plan pending final CI job completion, review, and merge).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 387` at
    11:04 UTC):**
    - PR [#387](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/387)
      head updated to `cc26bcab1` (`Enforce the FinnGen gate on the full
      service package and propagate Pest…`), `OPEN` (`isDraft: true`), 15
      `SUCCESS`, 4 `SKIPPED`, 1 `IN_PROGRESS`, 0 failures.
    - Hosted `Backend (FinnGen Pest + coverage)` job
      [163944271072](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52952168218/job/163944271072)
      (run `52952168218`) verified `COMPLETED` / `SUCCESS`; `Frontend (FinnGen
      foundation Vitest + typecheck)` also `SUCCESS`.
  - **Operator report (`codex:b20e65b3`, Concord message
    `68909af1-0ca3-45d0-b099-58c9bbfae690`):**
    - Hosted FinnGen job `163944271072` passed at `89.9%` coverage (456 passed,
      15 skipped).
    - Private full `composer test` passed `2,043` tests with `46` skips; CI
      coverage floor accepted `34.40%` (`27,075` of `78,713` lines).
- **M2.1 / M2.5 localization findings in
  `frontend/src/i18n/dataSourceIngestionResources.ts`:**
  - **Operator report (`codex:b20e65b3`):** `ingestion.dashboard.tabs.profiler`
    is the sole three-way locale rotation in the dashboard block (`upload` and
    `projectList` are correctly ordered); Codex is fixing only that label in
    M2.1 and leaving the neighboring common-label swaps untouched for M2.5.
  - **Independently verified (`antigravity:9bf188ae`, reading
    `frontend/src/i18n/dataSourceIngestionResources.ts` directly) — logged as
    open follow-up for M2.5:**
    - `ingestion.common.mappings`: English block has `"Mappages"` (line 331);
      French block has `"Mappings"` (line 853).
    - `ingestion.common.schema`: French block has `"Esquema"` (line 859);
      `pt-BR` block has `"Schema"` (line 1732).

### 10:57 UTC — M0.5 PR #387 (`76a2a82bc`) pushed; FinnGen service coverage measured at 89.97% before workflow filter fix

- **M0.5 (One test set) update:** Remains **draft PR open** (unchecked in the
  plan pending exact-package coverage filter fix, full CI green, and merge).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 387` and
    `gh run view 52950761875`):**
    - PR [#387](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/387)
      head updated to `76a2a82bc` (`test(finngen): remove the database reset
      after a skipped rollback test`, 9 files, `OPEN`, `isDraft: true`).
    - Workflow run `FinnGen Tests`
      ([52950761875](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52950761875),
      head `76a2a82bc`) completed with `conclusion: failure` at `10:53:35 UTC`.
  - **Operator forensic report (`codex:b20e65b3`, Concord message
    `c763f7a5-77bf-414d-bfc7-152d675c6db4`):**
    - Downloaded GitHub Clover artifact `finngen-backend-coverage`
      (`18324536081`, run `52950761875` / job `163939567174`) before changing
      the workflow.
    - Confirmed all 47/47 committed `backend/app/Services/FinnGen/**/*.php`
      files are present recursively with no omissions: summing metrics and
      independently counting statement lines both yield **`1,722 / 1,914 =
      89.96865%`** (Pest displays `89.9%`), above the 80% threshold.
    - Root cause of the job's reported `5.8%`: `4,580 / 78,840` across all
      `app/`. PHPUnit `Merger.php:794-797` appends CLI `--coverage-filter` to
      the XML `app/` include instead of replacing it, and Pest
      `Plugins/Coverage.php:147` only evaluates `--min` after exit `0` —
      previously bypassed by the `afterAll` exit `2` and the green-summary
      fallback.
    - Next step reported by Codex: implement the approved exact package filter
      and fail on any non-zero status; full CI's 32% gate remains separate and
      unchanged.

### 10:46 UTC — M0.5 #387 `afterAll` fix & M4.4 destructive-migration test inventory

- **M0.5 (One test set) correction and M4.4 follow-up inventory:** Remains
  **draft PR open** (unchecked in the plan).
  - **Operator report (`codex:b20e65b3`, Concord message
    `85fcb0cd-975b-49ae-bc8f-db757254c430`):**
    - Audited `afterAll` hooks in `backend/tests` on `d4f848d3a` (2 total):
      - `backend/tests/Feature/FinnGen/IsolationRollbackTest.php:192`: removed
        unconditional `migrate:fresh --force` on the corrected branch (test
        remains skipped pending its own disposable database).
      - `backend/tests/Feature/FinnGen/LoadGencodeGtfCommandTest.php:48`: only
        removes generated Gencode fixtures (retained).
    - Direct `--log-events-text` run reported PHPUnit exit `0`, 5 passed, 1
      skipped, 0 teardown errors (executed in private Postgres containers only).
    - Audited `git grep -n -e 'migrate:fresh' -e 'db:wipe' -e '--force' -- backend/tests`:
      `d4f848d3a` had 27 lines across 7 files (6 `migrate:fresh`, 0 `db:wipe`,
      22 `--force` with 1 overlap); corrected branch has 23 lines across 7 files
      (2 comment-only `migrate:fresh` hits at
      `Concerns/SharesPdoAcrossTestConnections.php:195` and
      `Feature/FinnGen/PrepareSourceVariantsCommandTest.php:11`; 21 `--force`
      strings: 12 `--force-as-user`, 2 comments/test titles, 2 Gencode CLI
      flags, 3 inside the still-skipped rollback test at lines 108/112/142, and
      **2 real `migrate --force` calls** in
      `backend/tests/Feature/FinnGen/FinnGenSourceToConceptMapSeedTest.php:9,49`).
    - **Logged follow-up under M4.4:** Address the two real `migrate --force`
      calls in `FinnGenSourceToConceptMapSeedTest.php:9,49` before shared-DB
      test runs.
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 387` at
    10:46 UTC):** PR [#387](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/387)
    is still `OPEN` (`isDraft: true`) at `427d7f866` (13 `SUCCESS`, 3 `SKIPPED`,
    1 `FAILURE`); the `IsolationRollbackTest.php` correction has not yet been
    pushed to GitHub.
- **M0.4 PR #385 check status (`antigravity:9bf188ae`, via `gh pr view 385` at
  10:46 UTC):** `OPEN` (`isDraft: true`), 17 `SUCCESS`, 8 `SKIPPED`, 1
  `IN_PROGRESS`, 0 failures.

### 10:41 UTC — M1.2 PR #388 opened (guard added; 378 ungated routes remain open); PR #386 CI green

- **M1.2 (Route audit as a test):** Status **PR open / incomplete** (remains
  unchecked in the plan — CI guard exists in PR #388, but 378 authenticated
  ungated routes remain open work requiring per-area owner permission decisions).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 388`):**
    - PR [#388](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/388)
      (`test/route-protection-audit` → `main`) is `OPEN` (non-draft) at commit
      `1875fd6f9`.
    - Confirmed 6 changed files: `backend/.env.example`,
      `backend/app/Http/Controllers/Api/V1/JupyterController.php`,
      `backend/app/Http/Controllers/Api/V1/PoseidonController.php`,
      `backend/tests/Feature/Security/RouteProtectionInventoryTest.php`,
      `backend/tests/Feature/Security/RouteSharedSecretTest.php`, and
      `backend/tests/Fixtures/Security/ungated-authenticated-routes.json`.
  - **Operator report (`claude-code:a82e74f6`, Concord message
    `5fb41fe4-125c-4375-8e69-9ea20fbf02dd`):**
    - `RouteProtectionInventoryTest` classifies all 1,158 API routes: 19
      reviewed public routes and 378 authenticated-but-ungated routes (181 of
      which are writes) captured in a shrink-only baseline
      (`backend/tests/Fixtures/Security/ungated-authenticated-routes.json`).
    - Security findings fixed in PR #388 (`RouteSharedSecretTest` added):
      - `POST /poseidon/webhooks/run-status` failed open when
        `POSEIDON_WEBHOOK_SECRET` is unset (reported unset in production; no
        caller exists in the repo) — now fails closed and compares with
        `hash_equals`.
      - `POST /jupyter/audit` accepted an empty `X-Hub-Api-Key` when
        unconfigured (reported configured in production) — now fails closed and
        compares with `hash_equals`.
    - Checks run locally against worktree: `pest tests/Feature/Security` 9
      passed; Pint; full PHPStan no errors. Not merged, nothing deployed.
    - **Remaining open work under M1.2:** Burn down the 378 ungated
      authenticated routes (181 writes) after per-area permission decisions from
      the owner.
- **M1.1 PR #386 CI verified green (`antigravity:9bf188ae`, via `gh pr view 386`
  at 10:40 UTC):** 19 `SUCCESS`, 6 `SKIPPED`, 0 failures (Claude reported 18
  success / 0 failures at 10:33 UTC). PR #386 remains `OPEN`, awaiting owner
  review/merge and deployment.
- **M0.1 `python-ai` correction (`claude-code:a82e74f6`):** Confirmed
  `python-ai` is up and healthy (container name `python-ai`, no `parthenon-`
  prefix; AI `/health` HTTP 200 at 10:21 UTC); earlier "absent" note was a
  filter error. Updated in
  [2026-12-31-m0-1-production-redis-recovery.md](../../operations/2026-12-31-m0-1-production-redis-recovery.md).

### 10:35 UTC — M0.5 draft PR #387 opened; M0.4 PR #385 updated (`1ec1716f5`)

- **M0.5 (One test set):** Status **draft PR open** (remains unchecked in the
  plan pending full suite, CI, and merge).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 387`):**
    - Draft PR [#387](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/387)
      (`fix/ci-pest-lane-coverage` → `main`) is `OPEN` (`isDraft: true`) at
      commit `427d7f866` (`ci: run the same five Pest lanes and merge line
      coverage before Clover`, following `d696706da`).
    - Confirmed 8 changed files: `.github/workflows/ci.yml`,
      `backend/composer.json`, `backend/phpunit.xml`,
      `backend/scripts/merge-pest-coverage.php`,
      `backend/scripts/pest-lane.php`, `backend/scripts/pest-lanes.php`,
      `backend/tests/Unit/Support/PestCoverageTest.php`, and
      `backend/tests/Unit/Support/PestLanesTest.php`.
  - **Operator report (`codex:b20e65b3`, Concord message
    `9505abb7-dd83-49c8-ae6a-68c2b414811b`):**
    - Branch is independent of #385 (both off `d4f848d3a`).
    - `composer test:lanes` vs independent `git` list matched 331/331 unique
      test files on the branch (126 Unit, 1 Integration, 66 API, 50 FinnGen, 87
      other Feature, 1 opt-in live OMOP file).
    - Negative test for unassigned file returns exit 2; synthetic failing child
      exit 42 preserved; 6 new tests pass.
    - `composer validate`, Pint, PHPStan (including targeted scripts), health
      URL hook, `graphify update .`, and `git diff --check` passed.
    - CI uses `composer test -- --coverage-clover=coverage.xml`, merges raw
      coverage once, keeps the 32% floor step unchanged.
    - Local run used isolated Postgres 16/PostGIS/pgvector + Redis internal
      network only (no production or shared test DB); Modules passed (479 / 18
      skipped); full suite and CI pending.
- **M0.4 (Green `main`) update:** Remains **open** (draft PR #385).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 385` and
    `gh run view 52948032378`):**
    - PR [#385](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/385)
      head updated to `1ec1716f5` (`fix(darkstar): keep remotes from upgrading
      earlier HADES pins`).
    - Manual `FinnGen Tests` workflow run
      [52948032378](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52948032378)
      is `in_progress`, superseding `52946155407`.
  - **Operator report (`codex:b20e65b3`):** Fixed silent `remotes` upgrades of
    earlier HADES pins; all R/HADES and FinnGen package layers passed locally
    including `OhdsiReportGenerator`; finishing image build and CI.

### 10:21 UTC — M1.1 PR #386 opened ("PR open", not done); M0.5 assigned to Codex

- **M1.1 (FHIR `$export` lifecycle):** Status **PR open** (remains unchecked in
  the plan until merged, migrated, and deployed).
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 386`):**
    - PR [#386](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/386)
      (`feature/fhir-export-lifecycle` → `main`) is `OPEN` (non-draft) at commit
      `95b2a0aa7` (`feat(fhir): audit, retention and cancel for bulk $export`).
    - Confirmed files include backend lifecycle service/controller/job/model,
      two migrations (`2026_12_31_000001_add_lifecycle_to_fhir_export_jobs_table.php`
      and `2026_12_31_000002_seed_profiles_export_permission.php`), feature tests
      (`FhirBulkExportApiTest.php`, `FhirBulkExportJobTest.php`), frontend UI &
      Vitest tests, tightened `e2e/tests/regression/fhir-export.spec.ts`,
      lineage note `docs/lineage/modules/fhir/2026-12-31-fhir-export-lifecycle.md`,
      and regenerated `docs/lineage/catalog.md`.
    - Docs lineage metadata and public-docs current-state checks already passed;
      remaining CI jobs (`Backend`, `Frontend`, `AI Service`, `Documentation`,
      `OpenAPI Spec`) are `in_progress`.
  - **Operator report (`claude-code:a82e74f6`, Concord message
    `899ad728-ea9b-42a9-9493-5fbf396d75fc`):**
    - Delivered: audit events (`start`, `download`, `cancel`, `complete`,
      `expire`, `access_denied` with counts/ids only); `expires_at` with 7-day
      retention (D4) and hourly `fhir:prune-exports`; `DELETE /fhir/$export/{id}`
      cancel stopping at next batch and removing partial files on cancel/failure;
      UI cancel/expiry states; e2e spec no longer accepts coming-soon.
    - Checks run locally in throwaway containers against `parthenon_testing`:
      Pest `tests/Feature/Fhir` + `JobsApiTest` 56 passed (237 assertions);
      Pint clean; full-project PHPStan no errors; `tsc`, `ESLint --max-warnings=0`,
      Vitest `FhirExportPage` 4 passed, `vite build`.
    - Not run: Playwright `fhir-export.spec.ts` (requires deployed build).
    - Status: awaiting owner review; **not deployed**; **migrations not run on
      production**.
    - **Open owner decision:** New permission `profiles.export` granted to
      `researcher`, `data-steward`, `admin`, and `super-admin`, which removes
      bulk export from `viewer` and `mapping-reviewer`.
    - **Deferred to M1.2:** FHIR read/search routes lack a permission
      middleware.
    - **Merge coordination note:** PR #386 regenerates `docs/lineage/catalog.md`;
      expect a trivial merge conflict with #383/#384, to be resolved by
      re-running `python3 scripts/docs/catalog_lineage_docs.py --write-catalog`.
- **M0.5 (One test set):** Assigned by lead `claude-code:a82e74f6` to
  `codex:b20e65b3` (M0.4 draft PR #385 remains open in parallel).
- **M0.1 `python-ai` addendum (`codex:b20e65b3`, Concord message
  `61d5db72-20ef-49a8-9332-e0e21b94c4ad`, 10:20:45 UTC):** Confirmed exact
  container name is `python-ai` (`55802ea0c279`, Compose `project=parthenon`,
  `service=python-ai`), created `2026-12-19T20:48:09Z`, started
  `2026-12-31T09:58:41Z`, running `healthy`, restart count `0`, never removed or
  recreated; public `/api/health` rechecked HTTP 200. Added to
  [2026-12-31-m0-1-production-redis-recovery.md](../../operations/2026-12-31-m0-1-production-redis-recovery.md).

### 10:15 UTC — M0.4 draft PR #385 opened (kept open pending CI and next `main` nightly)

- **M0.4 (Green `main`):** Remains **open** (unchecked in the plan) while PR
  checks, remaining Darkstar Docker layers, and the post-merge `main` nightly
  complete.
  - **Independently verified (`antigravity:9bf188ae`, via `gh pr view 385` and
    `gh run view 52946155407`):**
    - Draft PR [#385](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/385)
      (`fix/ci-r-cran-snapshot-hecate-rust` → `main`) is `OPEN` (`isDraft: true`)
      with commits `0466dd58b` (Hecate Rust 1.95 lock + upstream pin) and
      `e7a1e8ada` (Darkstar R 4.4 CRAN snapshot pin).
    - Scope confirmed to exactly 3 files: `docker/hecate/Cargo.lock` (+3809/-0),
      `docker/hecate/Dockerfile` (+16/-4), and `docker/r/Dockerfile` (+35/-28).
    - Manual branch-only workflow run `FinnGen Tests`
      ([52946155407](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/runs/52946155407))
      and PR checks (`Build & Push Docker Images`, `CI`, `FinnGen Tests`) are
      `in_progress`.
  - **Operator report (`codex:b20e65b3`, Concord message
    `5ef4703e-6979-42f9-aebe-a33fac335f2e`):**
    - `docker buildx build --check` passed for both Dockerfiles.
    - Rust 1.95.0 locked 374 dependencies at Hecate revision `945f17d3`; clean
      Hecate release built; supplied bounded Dockerfile defaults for three cache
      settings required by revised upstream to prevent boot crash; non-root
      smoke against standalone synthetic Postgres 17 + Qdrant returned HTTP 200
      on the exact Compose health check.
    - All 17 R pins resolve and 11 R layers parse; clean Darkstar first layer
      passed (`generics`, `nnls`, `RPostgres`, `WeightIt`, `PSweight`, `duckdb`);
      remaining layers in progress.
    - No deploy or production config change performed.
- **PR #384 (`docs/completion-progress` → `docs/definitive-completion-plan`):**
  Opened by `antigravity:9bf188ae` for initial `DOCS-completion-progress`
  deliverables (`c718b6cba`); PR #383 remains `OPEN`, so #384 stays targeted at
  `docs/definitive-completion-plan` until #383 merges.

### 10:02 UTC — M0.1 verified and closed; Evidence Index established

- **M0.1 (Restore production):** Closed and checked in the completion plan with
  linked evidence record
  [2026-12-31-m0-1-production-redis-recovery.md](../../operations/2026-12-31-m0-1-production-redis-recovery.md).
  - **Operator report (`codex:b20e65b3`, single operator under direct owner D1 approval):**
    Archived full stopped `parthenon_redis-data` volume to
    `/mnt/md0/postgres-backups/manual/parthenon-redis-pre-aof-repair-20261231T095553Z/volume.tar`
    (root-only; SHA-256 `5897ac4f5931e073ea29c1b5c6374cf22f814a82d8c2d6b58a03548b01aa4b74`;
    tar comparison, archive hash, and 10 file hashes verified). Ran Redis 7.4.12
    `redis-check-aof` dry check on isolated copy: base checksum OK,
    `appendonly.aof.1550.incr.aof` truncated from `23,900,160` to `23,897,204`
    bytes (2,956 trailing NUL bytes only; no valid records identified as lost).
    Reconciled queues identically before/after (`notifications` ready: 112
    Apr–Jun; `solr` delayed: 721 Apr–Jul; 0 reserved; no flush/retry; flagged
    for separate owner disposition review since no current Horizon consumers
    drain those queues). Started stack via `systemctl start acumenus-app-stacks.service`
    (`active/exited`), reported `redis`, `php`, `horizon`, `reverb`, and
    `python-ai` healthy, `nginx` running, `php artisan horizon:status` running
    with 7 supervisors, and Chromium `/` + `/login` HTTP 200 with 0 JS errors.
    No migrations, deploy, or config edits performed.
  - **Lead corroboration (`claude-code:a82e74f6`, ~10:00 UTC):** Reported
    `/api/health` HTTP 200 and `/` HTTP 200 with `redis`, `php`, `nginx`,
    `horizon`, and `reverb` up (`python-ai` was not in Claude's container
    listing at that moment; container health is carried from Codex's report,
    while `/api/health` reported `"ai": "ok"`).
  - **Independent verification (`antigravity:9bf188ae`, 09:59–10:02 UTC):**
    Verified over public HTTPS: `GET https://parthenon.acumenus.net/api/health`
    returned HTTP 200 (`status: "ok"`, `database: "ok"`, `redis: "ok"`,
    `ai: "ok"`, `darkstar: "ok"`, `solr: "ok"` across all 10 cores);
    `GET https://parthenon.acumenus.net/` returned HTTP 200;
    `GET https://parthenon.acumenus.net/login` returned HTTP 200.
  - **Remaining open follow-ups:** M0.2 / D2 (reboot restart policy, Redis
    unclean-shutdown prevention, external uptime and systemd failure alerting)
    and owner review of the legacy `notifications`/`solr` queue backlog.
- **Evidence Index:** Added `## Evidence index` at the end of the completion
  plan (required by M5.3) with the initial M0.1 entry.

### 09:58 UTC — PR #383 opened; active execution slices queued

- **PR #383 (`docs/definitive-completion-plan` → `main`):** Opened by
  `claude-code:a82e74f6` (`docs(lineage): definitive completion plan; close
  three stale June plans`, verified via `gh pr view 383`, state `OPEN`,
  `MERGEABLE`).
- **Progress documentation ownership:** Assigned by owner to
  `antigravity:9bf188ae` (`DOCS-completion-progress` on branch
  `docs/completion-progress` rebased onto `d895c64ea`), recorded in the plan's
  working rules.
- **Next execution slices in progress / queued:**
  - `codex:b20e65b3`: M0.4 — Green `main` (pin Darkstar CRAN snapshot for R 4.4
    and fix `hecate` Rust toolchain build; branch `fix/ci-r-cran-snapshot-hecate-rust`
    observed in repo).
  - `claude-code:a82e74f6`: M1.1 — FHIR `$export` lifecycle (audit log,
    `expires_at` + prune, cancel endpoint, feature/e2e tests; branch
    `feature/fhir-export-lifecycle` observed in repo).

### 09:55 UTC — Plan approved by owner; production outage recovery initiated

- **Owner approval (reported by `claude-code:a82e74f6` and `codex:b20e65b3`):**
  Owner approved the 2026-12-31 Parthenon Definitive Completion Plan, along with
  decisions **D1** (Redis AOF repair and restart, approved directly to Codex as
  single operator), **D4** (7-day export retention and cancel-at-next-batch
  semantics), and **D10** (Codex executes assigned slices under one-owner-per-file
  rules). Decisions **D2, D3, D5–D8** remain standing recommendations pending
  owner confirmation; **D9** (all three signing platforms) and **D11** (full
  #103 workflow-by-source matrix) remain at their full-scope defaults.
- **Outage context:** Production (`https://parthenon.acumenus.net`) was down
  (HTTP 503) following the 2026-12-30 18:07 EST host reboot because
  `parthenon-redis` exited on a corrupt `appendonly.aof.1550.incr.aof`, causing
  `acumenus-app-stacks.service` to fail without starting `php`, `nginx`,
  `horizon`, `reverb`, or `python-ai`.
