---
doc_type: plan
status: open
date: 2026-12-31
owner: acumenus
module: platform
lineage_anchor: true
supersedes:
  - docs/lineage/plans/closed/2026-06-19-production-readiness-roadmap.md
  - docs/lineage/plans/closed/2026-06-21-remaining-53-collaborative-execution-plan.md
superseded_by: null
related_code:
  - backend/app/Http/Controllers/Api/V1/FhirR4Controller.php
  - backend/app/Jobs/Fhir/RunFhirExportJob.php
  - backend/app/Console/Commands/SidecarReadinessCommand.php
  - backend/app/Services/Studies/Gates/StudyGateService.php
  - backend/composer.json
  - backend/phpstan-baseline.neon
  - ai/app/orchestrator/state_machine.py
  - frontend/src/features/etl/pages/SourceProfilerPage.tsx
  - frontend/src/features/data-sources/components/add-source-steps/DatabaseStep.tsx
  - e2e/tests/regression/fhir-export.spec.ts
  - .github/workflows/ci.yml
  - docker-compose.yml
related_prs: []
---

# Parthenon Definitive Completion Plan

This is the single plan for taking Parthenon from its state on 2026-12-31 to a
v1.0.10 general-availability candidate. It replaces the 2026-06-19
production-readiness roadmap and the 2026-06-21 remaining-53 tracker, both of
which stopped being updated in June. Every open item from those two plans is
either carried here or assigned to a named plan in the scope table below; the
traceability appendix shows where each went.

It was written by Claude Code as Concord lead, after conferring with Codex
(`codex:b20e65b3`), which ran an independent read-only evidence pass and then
reviewed this draft. Codex's findings are marked "(Codex)"; Claude spot-checked
the ones about files in the tree but did not re-run Codex's CI log reads or its
offline orchestrator trace.

## Definition of done

Parthenon is a GA candidate when all of these hold, each with linked evidence:

1. Production runs, survives a host reboot without manual repair, and pages
   someone when it is down.
2. Every PHI path is authenticated, permission-checked and audit-logged, and an
   adversarial review has no open critical or high findings.
3. No routed page in main navigation shows a placeholder, and no capability is
   presented as shipped that has not been exercised on real data.
4. The scientific pipeline is proven on fresh executions: a negative case that
   halts blinded, and a positive case that runs through calibration, provenance
   and manuscript export.
5. One documented command set runs every test file, in CI and locally, with
   bounded output and no unexplained skips.
6. Backup, restore and rollback have each been drilled once and timed.
7. The owner has reviewed the evidence and approved the tag. GA is a decision,
   not an automatic consequence of the boxes below.

## State on 2026-12-31

Verified against the tree, CI and the host today unless marked otherwise.

| Area | Finding |
|---|---|
| Production | **Down.** `https://parthenon.acumenus.net` returns 503. The host rebooted 2026-12-30 18:07 EST; `parthenon-redis` exits on a corrupt `appendonly.aof.1550.incr.aof`, so `acumenus-app-stacks.service` failed and `php`, `nginx`, `horizon`, `reverb` and `python-ai` never started. Nothing alerted. This has happened before: the vocabulary-refresh plan records a corrupt AOF tail repaired on 2026-07-22 (Codex), and the Redis volume holds AOF backup directories from 2026-04-27 and 2026-07-06, though those two alone do not show what went wrong then. |
| Boot policy | Uncommitted `docker-compose.yml` changes set every service to `restart: "no"`, leaving the systemd unit as the only starter. |
| Release | Latest tag `v1.0.9` (shipped 2026-06-26). `main` has 31 commits since 06-22 and has been quiet since 07-05 apart from three fixes on 12-19. |
| CI on `main` | `CI` green (12-19). `FinnGen Tests` red 12-29 and 12-30: the Darkstar R image fails to build before any R test runs, because unpinned CRAN dependencies have drifted (`Deriv` unavailable on 12-29; 404s for `generics_0.1.4` and `nnls_1.6` on 12-30) (Codex). `Build & Push Docker Images` red 12-27 for `darkstar` (same cause) and `hecate` (`docker/hecate/Dockerfile:2` pins rustc 1.88; dependencies now need 1.89 and 1.95) (Codex). |
| Working tree | On `agent/omop-vocabulary-refresh-20260227` (PR #377, open, mergeable, checks green). Uncommitted: infra and backup-script changes, and today's plan-governance edits. |
| Test lanes | The `composer test` lanes omit 17 of 205 Feature test files on this branch (16 of 204 on `main`): the top-level files, `Console/`, `Profiler/` and `Database/` (Codex). CI runs Pest directly at `ci.yml:121` over Unit and Feature, so it covers those but never runs `tests/Integration`. Neither set is complete. |
| Coverage | CI floor is 32% (measured 33.59% on 06-20). |
| PHPStan | Bug-catching identifiers are no longer globally ignored (Codex; `phpstan.neon:31`). The baseline is 3,947 lines. |
| FHIR `$export` | Works, but has no cancel route, no `expires_at`, and no audit log. `e2e/tests/regression/fhir-export.spec.ts:14` still accepts a placeholder page as a pass (Codex). |
| Source Profiler | Cross-source compare API shipped; the page has a no-op `onCompare` and a placeholder comment. |
| Connectors | `DatabaseStep.tsx` still renders five "coming soon" connectors that ADR-0021 made enterprise-only. |
| Public claim | The v1.0.9 notes in `ROADMAP.md` say there is no "coming soon" in primary workflows. The two rows above make that untrue. |
| Sidecar readiness | Required sidecars (Darkstar, AI) must return 2xx, but optional ones count any HTTP response as ready (`SidecarReadinessCommand.php:104`) (Codex), and no check exercises a real function. |
| Study 114 | An offline trace shows `execute=true` on pre-cleared S3/S4 only re-evaluates existing completed results: `ai/app/orchestrator/state_machine.py:143-157` launches no estimation on that branch, and `StudyGateService.php:152-155` reads the latest completed result per analysis. The orchestrate endpoint relays synchronously for 180 seconds while executions queue asynchronously, and `study_gates` rows are upserted per study, stage and gate rather than per run (Codex). A live re-run as specified would prove nothing new. |
| HADES proof | The 06-20 verification ran evidence synthesis on synthetic input only, hit a connection drop on a fresh PLP run, and exercised SCCS input validation rather than a full analysis; there was no separate staging environment (Codex). |
| AI routers | 20 best-effort routers load with only a warning on failure (`ai/app/main.py:57-83`); the health endpoint reports the LLM only (Codex). |
| Audit and DR | Audit sinks are unit-tested, with no end-to-end proof that a PHI read produces an event or survives a rollback. The 06-21 DR drill was a logical schema restore; a physical restore and a backup-failure alert are outstanding. Stated targets are 24 h RPO and 4 h RTO (Codex). |
| Self-controlled cohort | Routed at `router.tsx:284-290`; the June roadmap's "orphaned module, dangling link" finding is wrong (Codex). The links need tests, not deletion. |
| Frontend tests | Nine features have no test files: `gis`, `investigation`, `morpheus`, `risk-scores`, `standard-pros`, `heor`, `imaging`, `genomics`, `library`. There are 16 hook test files for 131 hook source files, and two code-explorer chart tests are still skipped (Codex). |
| Bundle | No bundle analysis or manual chunking in `vite.config.ts`. Lint is 0 errors and 33 warnings, 22 of them `set-state-in-effect` (Codex, re-measured today). |
| GitHub | Milestones v1.0.8 (4 open), v1.0.9 (5 open) and v1.0.10 (1 open) do not reflect what shipped. 14 Dependabot PRs are open. |
| IRSF | The vocabulary-refresh plan records IRSF DQD at 129 of 170 checks, below its release threshold. |

## Scope

### In GA

Milestones M0 to M5 below.

### Out of GA, owned elsewhere

These do not block the tag. The condition on each is that the capability is
flag-gated or absent from main navigation until its own plan closes; M2.6
enforces that.

| Work | Owning plan |
|---|---|
| Eight ingestion-template Phase-4 items (LoRA, reviewer timed test, auto-approval calibration, rerank, Llettuce re-evaluation, FHIR Bulk Data reader, federated mapping spike, upstream-diff cadence) | The eight `2026-05-07-…-phase-4-plan-N` plans |
| CE/EE entitlement resolver | `2026-06-21-ce-ee-edition-differentiation-and-gating-strategy.md` |
| External assistant MCP surface | `2026-06-26-abby-external-assistant-mcp-surface-plan.md` |
| Inbound Epic FHIR Bulk validation and the crosswalk `deleted`-column migration | `2026-06-21-fhir-ingestion-medgnosis-parity-port-plan.md` |
| IRSF DQD debt, cohort/analysis regeneration, downstream retry automation | `2026-07-22-omop-vocabulary-refresh-irsf-preservation.md` (M3.6 records the GA disposition) |
| Non-Prefect orchestration adapters, cloud warehouse connectors | Closed by ADR-0021 |

Inbound Epic FHIR ingestion and outbound `$export` are separate: only the
outbound path (M1.1) is a GA blocker.

## Milestones

M0 comes first, but only 0.1 and 0.2 touch the host: code and test work in
M1, M2 and M4 does not wait for the outage or the next nightly. M1 and M2 run
in parallel. M3 needs M1 and M2
substantially done. M4 runs continuously from M0. M5 is last. Sizes are rough:
S is under a day, M is one to three days, L is a week or more.

### M0. Restore and establish a true baseline

- [x] **0.1 Restore production.** Copy the Redis `appendonlydir` aside, run
  `redis-check-aof --fix` on the manifest, start the stack through
  `acumenus-app-stacks.service`, reconcile queued and in-flight jobs before
  unpausing workers, and confirm `/api/health` is 200 and Horizon is
  processing. Needs owner approval (D1): the fix truncates the damaged AOF
  tail. [S] — Verified 2026-12-31: [M0.1 evidence record](../../operations/2026-12-31-m0-1-production-redis-recovery.md).
- [ ] **0.2 Make boot safe.** Decide the restart policy (D2) and commit it;
  make Redis start after an unclean shutdown without manual repair (it also
  happened in July); add an
  external uptime check that alerts when the site is down and an alert on a
  failed `acumenus-app-stacks.service`; state the SLOs and who is paged. A
  restart policy alone does not repair corrupt data, so the Redis fix is
  separate from D2. [M]
- [ ] **0.3 Clear the working tree.** PR #377 merged or parked by the owner;
  the uncommitted infra and backup-script changes in their own PR; the plan
  governance edits in a docs PR off `main`. [S]
- [ ] **0.4 Green `main`.** Pin the R image's CRAN dependencies to a snapshot
  for R 4.4, keep the required-package checks, and confirm a clean build, the
  testthat run and the next nightly; fix the `hecate` image build. [M]
- [x] **0.5 One test set.** Put every Feature test file in a lane, make CI run
  the same lanes as `composer test` including `tests/Integration`, list the
  deliberate exceptions (the opt-in live-OMOP audit), and add a guard that
  fails when a test file belongs to no lane. [M] — Verified 2026-12-31: [M0.5 evidence record](../../operations/2026-12-31-m0-5-unified-test-lanes.md).
- [ ] **0.6 Re-measure.** Run every gate, archive the output with timestamps,
  and record current lint count, coverage and skip inventory. [S]
- [ ] **0.7 Correct the record.** Close or re-scope the v1.0.8 and v1.0.9
  GitHub milestones against what shipped; amend the v1.0.9 "no coming soon"
  claim or leave it for M2 to make true, and say which. [S]
- [ ] **0.8 Specify the fresh-execution contract** that M3.1 builds, so the
  design is reviewed before M1 and M2 finish. [S]

Acceptance: production is up and alerting; `main` is green; the working tree is
clean; one command set runs every test file; a dated baseline document exists.

### M1. PHI and security gate

- [ ] **1.1 FHIR `$export` lifecycle.** Audit-log start, cancel and download;
  add `expires_at` and a scheduled prune; add a cancel endpoint; feature tests
  for each; tighten the e2e spec so a placeholder fails. Needs D4. [M]
- [x] **1.2 Route audit as a test.** A test that walks `route:list` and fails
  on any non-allowlisted route without `auth:sanctum` and a `permission:` or
  `role:` middleware. [M] — Verified 2026-12-31: [M1.2 evidence record](../../operations/2026-12-31-m1-2-route-protection-audit.md).
- [ ] **1.3 HIGHSEC §8 checklist** run against production, with the output
  kept as evidence. [S]
- [ ] **1.4 Audit-log coverage** of PHI read paths (patient profiles, WADO and
  DICOMweb, clinical notes, exports): an end-to-end test per path that a read
  produces an event, and that the event survives a rolled-back request. [M]
- [ ] **1.5 AI router readiness.** Report the load state of all 20 best-effort
  routers from the AI health endpoint and include it in the readiness
  command. [S]
- [ ] **1.6 Container hygiene.** CVE scan of images, non-root verification,
  secret-file modes. [S]
- [ ] **1.7 Controls matrix** mapping each HIGHSEC rule to its implementing
  code and test, plus the HIPAA technical-safeguards summary (issues #91–#94).
  [M]
- [ ] **1.8 Adversarial review** of auth, RBAC, IDOR, PHI endpoints, DICOM and
  shared-cohort links; criticals and highs fixed. Internal for GA; third-party
  per D3. [L]

Acceptance: 1.2 is in CI; 1.3 and 1.7 are filed; 1.8 has no open critical or
high.

### M2. No placeholders, no dead ends

- [ ] **2.1 Source Profiler comparison.** `ScanComparisonView` with loading,
  empty, error and success states; cross-entity baseline picker; vocabulary and
  distribution deltas in `ScanComparisonService`. [M]
- [ ] **2.2 Connector relabel** to an Enterprise badge across all locale
  blocks, with the connector matrix reflected in the docs and an i18n parity
  test. Needs D5. [S]
- [ ] **2.3 Self-controlled-cohort links.** Tests that every analysis-type
  path in `studyDesignWorkbenchHelpers.ts` resolves to a route; record whether
  having both `self-controlled-cohort` and `sccs` is intended. [S]
- [ ] **2.4 Phenotype-validation frontend contract tests.** [S]
- [ ] **2.5 Placeholder sweep and guard.** Find every "coming soon" or stub in
  a routed page; finish, flag-gate or remove each; add an e2e check that fails
  when a main-navigation route renders placeholder copy. [M]
- [ ] **2.6 Gate the out-of-scope work.** Confirm each item in the "out of GA"
  table is flag-gated or out of main navigation. [S]

Acceptance: 2.5's guard is in CI and green; the v1.0.9 public claim is true.

### M3. Proof on real data

- [ ] **3.1 Fresh-execution contract.** A run pins the study's analyses with
  source, release and design hash; captures the new `analysis_executions` ID
  for each expected contrast from the dispatch itself, never from "latest";
  waits for those IDs in a durable bounded job instead of the 180-second
  relay; rejects missing, failed, wrong-source or stale rows; binds the S5 and
  S6 gates to those IDs; and keeps an immutable evidence snapshot per run,
  since gate rows are overwritten. [L]
- [ ] **3.2 Negative case.** Study 114, fresh execution with
  `studies.gating_enabled` on, halts at S5; the API payloads are checked to
  contain no unblinded estimate. Needs a window (D6). [M]
- [ ] **3.3 Positive case.** A synthetic study with known effect passes every
  gate through calibration, provenance and manuscript export. [M]
- [ ] **3.4 HADES on real CDM.** Estimation, prediction, SCCS and evidence
  synthesis each complete a full analysis on real data, with results kept;
  evidence synthesis needs estimates from at least two sources. The June run
  did not achieve this for prediction, SCCS or evidence synthesis. [M]
- [ ] **3.5 Functional readiness and hosted smokes.** Readiness checks that
  call a real function per sidecar, including anonymizer and SciSpaCy; smokes
  for FinnGen and genomics seeded data, the local-model CE backend, and PACS,
  where Laravel PACS auth, stats refresh and the study browser are proven
  separately from raw Orthanc health (never touching the protected patient's
  studies). Any page that depends on seeded state shows a readiness message
  when the seed is absent. [M]
- [ ] **3.6 Workflow by source matrix.** Issue #103 asks for every research
  workflow on every CDM source: Acumenus, SynPUF, IRSF, Pancreas and
  Morpheus. The full matrix is the requirement unless the owner approves the
  reduced one in D11 (Achilles, DQD and cohort generation on every source;
  each remaining workflow on at least one). IRSF passes
  its DQD threshold or its shortfall is accepted in writing. [L]
- [ ] **3.7 Load.** Agree the workload, p95 targets, queue-lag and saturation
  limits and abort conditions first; then run concurrent cohort generation,
  characterization and vocabulary search on the largest source, with no
  pathological plans on `measurement` or `observation`, and record pool and
  worker sizing. [M]
- [ ] **3.8 Degradation.** With Solr, Redis, the R runtime and the AI service
  each stopped in turn, the app stays up and says what is unavailable. [M]
- [ ] **3.9 Recovery drills.** A physical restore on a copy, timed against
  the 24 h RPO and 4 h RTO targets; a backup-failure alert; a deploy rollback;
  one real alert delivered end to end. No destructive drill runs against
  production, and each drill needs owner approval. [M]
- [ ] **3.10 Install and deploy.** `install.py` on a clean Ubuntu 22.04
  machine, with and without `--with-infrastructure`; every `deploy.sh`
  mode. [M]
- [ ] **3.11 Template environment skips.** Reproducible MIMIC vocabulary seed;
  ARTEMIS v0.2.0 artifacts generated; template E2E and performance tests pass
  with documented fixtures and sidecars. [M]

Acceptance: each item links a dated evidence document. Where the proof
environment is production itself (D7), the item names its window.

### M4. Quality floor (continuous)

- [ ] **4.1** A smoke test and a hook test for each of the nine untested
  frontend features; the two skipped code-explorer chart tests either render
  for real or are covered by a seeded e2e. [L]
- [ ] **4.2** Lint at zero or with written accepted exceptions. [M]
- [ ] **4.3** Bundle analysis, a conservative split, a size gate in CI, and a
  browser smoke of the built app. [M]
- [ ] **4.4** PHPStan baseline shrinking against a dated target; coverage
  floor ratcheted to the GA target (D8). [L]
- [ ] **4.5** PHP 8.5 deprecations cleared. [S]
- [ ] **4.6** Dependabot backlog merged or closed. [S]
- [ ] **4.7** Responsive screenshots for pages touched in M1 and M2. [S]
- [ ] **4.8** One operator runbook covering readiness, skips and hosted-only
  checks. [S]

### M5. Release

- [ ] **5.1 Signed packaging** for macOS, Windows and Linux unless the owner
  narrows it in D9, tracked in
  `2026-04-23-signed-release-packaging.md`. The signing jobs only run on a
  published release, so rehearse on an approved prerelease before GA and
  verify the final assets after the tag.
- [ ] **5.2 Changelog and notes.** The comprehensive changelog #103 asks
  for, v1.0.3 to v1.0.10, plus the v1.0.10 release notes. From v1.1 on,
  every release keeps all applicable v1.0.10 criteria green; the CI gates
  from M0.5, M1.2 and M2.5 enforce part of that automatically.
- [ ] **5.3 GA review.** The owner reads the evidence index and approves or
  rejects the tag. Readiness, the tag and the production deploy are three
  separate approvals.
- [ ] **5.4 Close this plan** to `plans/closed/` with the evidence index.

## Decisions needed from the owner

| # | Decision | Recommendation |
|---|---|---|
| D1 | Approve the Redis AOF repair and restart | Approve now; the AOF holds cache, sessions and queue state, and a copy is taken first |
| D2 | Restart policy | Keep the systemd unit as starter, but give Redis and the web tier `unless-stopped` so one failed dependency cannot hold the site down |
| D3 | Third-party pen test before GA | Internal adversarial review for GA; third-party before any EE pilot |
| D4 | Export retention and cancel semantics | 7 days; cancel marks the job and stops at the next batch |
| D5 | Connector badge copy | "Enterprise", untranslated |
| D6 | Study-114 window | After 3.1 ships; about 90 minutes of analytics on the shared database |
| D7 | Proof environment | A restored copy for drills and load; production for read-only smokes |
| D8 | Coverage floor at GA | 40%, with 80% as the v1.1 target |
| D9 | Signing scope at GA (default: all three platforms) | Narrow to Linux signed and verified; macOS and Windows when the signing credentials exist |
| D10 | Whether Codex executes slices | Yes, under the ownership rule below |
| D11 | Scope of the #103 workflow by source matrix (default: the full matrix) | Approve the reduced matrix in 3.6 as a recorded rescope of #103; the full cross product is not worth its runtime on the shared database |

Decision log:

- 2026-12-31: the owner approved this plan, D1 (given directly to Codex, which
  is the single operator for the recovery), D4 as recommended, and D10. D2, D3
  and D5 to D8 stand as recommendations until confirmed; D9 and D11 remain at
  their full-scope defaults.
- 2026-12-31 (M0.8 design answers, given directly to `claude-code:a82e74f6`):
  Phase 0 ships now as a separate PR (#391); Phase 2 stays in GA scope; first
  release includes federated results; legacy gates read-only; evidence kept
  indefinitely; S1+S2 approvals carry forward by digest; deciders are PI/lead
  statistician plus super-admin break-glass (no plain admin); only S3 and S4
  failures overridable; DQD severe = failed with severity `error`; required
  cohort roles non-empty; S5 defaults `AUC < 0.80`, `SMD < 0.10`,
  `equipoise >= 0.30` (per-study at lock); primary contrast must clear; S6
  minimum 25 informative controls; primary uncorrected + BH on secondary
  outcomes; writer reservations; cancel by starter, PI, lead statistician, or
  super-admin. Still open: deadlines, retry policy, compute capacity, schema
  rollout, and D6.
- 2026-12-31 (M0.8 design approval and cross-site rule, given directly to
  `claude-code:a82e74f6`): owner approved the M0.8 design (PR #390,
  `status: accepted`) for implementation in branches and decided the cross-site
  rule (primary contrast must clear at every required site; one failing
  required site blocks the study-level result; no partial-site success). M3.1
  Phase 1 assigned to Codex as slices `1a` (design-lock contract, no migration)
  and `1b` (schema only), then `1c`–`1f` after lead review; Phase 0 is PR #391
  in review. This does not authorize merging, schema rollout, production
  migration, or a live Study 114 run (D6 remains closed); deadlines, retry
  policy, and compute capacity remain open. M0.8 and M3.1 remain unchecked.
- 2026-12-31 (merge authorization, S5 outer bounds, `profiles.export`, and
  route-gating policy, given directly to `claude-code:a82e74f6`): owner
  authorized `claude-code:a82e74f6` to merge open PRs in order (`#383`, `#384`,
  `#387`, `#385`, `#388`, `#389`, `#391` merged; nothing deployed); per-study
  S5 outer bounds set to `AUC < 0.90`, `SMD < 0.25`, `equipoise >= 0.10`;
  `profiles.export` role set stays as built in `#386`; route gating (M1.2
  follow-up, delivered as one PR): `admin` loses research and patient-record
  reads, `data-steward` keeps read access to studies, concept sets, GIS, and
  patient records, new permission domains for `commons`, `heor`,
  `investigations`, `publish`, and `abby` with `viewer` read / `researcher`
  write, and `text-to-sql` execute for `researcher` and `data-steward` only.
- 2026-12-31 13:41:39 UTC (PR #393 merge approval, given directly to
  `codex:b20e65b3`): owner explicitly approved the GitHub merge of PR #393
  (`M3.1 Phase 1b` schema/models) only; no shared schema rollout, deployment,
  Study 114 run, or other PR merge approved by this instruction (merge
  execution pending verification).
- 2026-12-31 ("Merge all", given directly to `claude-code:a82e74f6`): owner
  authorized merging all remaining open PRs (`#393`, `#395`, `#396`, `#394`
  merged to `main`; 14 PRs merged in total today; nothing deployed and no
  migration applied to any shared database).

## Ownership and working rules

- **One owner per file.** An agent claims its files in Concord before editing;
  two agents never edit the same file in the same slice.
- **Proposed split.** Claude: M1, M2.2 to M2.6, M4.1 to M4.3, M5. Codex: M0.4,
  M0.5, M2.1, M3.1, M4.4, sequencing any shared edit to `ci.yml`. Either: the
  rest of M0, M3 and M4.5 to M4.8, assigned per slice by the lead. Agy: progress documentation only. Owner: decisions, merges,
  credentials, windows, and the GA approval.
- **Branches.** Each slice is a branch off `main` and a PR; the owner merges.
- **Progress documentation belongs to Antigravity (Agy).** By the owner's
  instruction on 2026-12-31, Agy alone edits this file's checkboxes, evidence
  links and decision log, keeps the progress log at
  `docs/lineage/timeline/sessions/2026-12-31-completion-progress.md`, and writes the evidence
  records under `docs/lineage/operations/`. Claude and Codex report each
  finished slice to Agy through Concord with the PR, commands and results.
  Scope, milestones and acceptance criteria change only through the lead.
- **Evidence.** A box is checked only when its PR is merged or its operation
  is verified, in the same commit that adds its evidence link. A parent is
  never checked over an open child.
- **Production.** Nothing destructive, no deploy and no migration runs without
  the owner's direct confirmation for that operation. Frontend ships only
  through `./deploy.sh --frontend`.
- **This file is the only tracker.** New work found along the way is added
  here or given to a named plan; no companion trackers.

## Traceability

### June production-readiness roadmap

| Roadmap item | Status on 12-31 | Now |
|---|---|---|
| A1 verification gate | Lanes and coverage floor shipped; lanes incomplete | 0.5, 4.4 |
| A2 HADES end to end | 40/40 packages and contract tests shipped; full real-CDM runs partial | 3.4 |
| A3 protocol-to-publication | P0–P4 and P6 shipped; P5 orchestrator unproven on a fresh run; live proof invalid as specified | 3.1–3.3 |
| A4 no "coming soon" | GIS, patient similarity, Abby, publish export shipped; FHIR export and profiler partial | 1.1, 2.1, 2.5 |
| A5 phenotype validation | Backend shipped | 2.4 |
| A6 security hardening | CORS shipped; audit partial; checklist, router status and review open | 1.2–1.8 |
| A7 cleanup | Pint done; orphan-module finding wrong | 2.3 |
| B1 test depth | Open | 4.1 |
| B2 sidecar readiness | Command shipped but shallow | 3.5 |
| B3 frontend quality | Open | 4.2, 4.3 |
| B4 performance and scale | Open | 3.7 |
| B5 observability and DR | Promotion-gates and skip-inventory docs shipped; alert rules exist without delivery proof; logical drill only | 0.2, 3.9, 4.8 |
| B6 plan governance | Done by this plan | — |
| C1, C2, C6 | Decided in ADR-0021 | 2.2 |
| C3 template Phase 4 | Open | Out of GA |
| C4 signed releases | Open | 5.1 |
| C5 PHP 8.5 | Open | 4.5 |

### Remaining-53 tracker

Of its 54 rows, 48 were open, 5 disposed and 1 was its own closure.

| Workstream | Now |
|---|---|
| 1a Source Profiler (4) | 2.1, 2.5 |
| 1b FHIR export (2) | 1.1 |
| 2 Connector matrix (2 open) | 2.2, 2.6 |
| 3 Template plans (9) | Out of GA |
| 4 Signed releases (4) | 5.1 |
| 5 Hosted and environment gates (15 open) | 3.5, 3.11, 4.8 |
| 6 Frontend quality (10) | 4.2, 4.3, 4.7 |
| 7 Live prod gate (1) | 3.1, 3.2 |
| 8 Phenotype validation (1) | 2.4 |

### v1.0.10 issue #103

Regression across sources: 3.4 and 3.6, at the scope decided in D11. Load:
3.7. Chaos: 3.8. Fresh install on Ubuntu 22.04 and deploy modes: 3.10.
Changelog v1.0.3 to v1.0.10 and tag: 5.2, 5.3. Keeping the criteria green from
v1.1: 5.2.

## Evidence index

One row per closed plan item, linking its dated evidence record. Required by
M5.3 before GA sign-off.

| Item | Closed | Evidence record | Verification summary |
|---|---|---|---|
| M0.1 | 2026-12-31 | [2026-12-31-m0-1-production-redis-recovery.md](../../operations/2026-12-31-m0-1-production-redis-recovery.md) | `codex:b20e65b3` archived Redis volume (SHA-256 verified), truncated 2,956 trailing NUL bytes, restarted via `acumenus-app-stacks.service`, verified 7 Horizon supervisors; `antigravity:9bf188ae` independently verified HTTP 200 on `/api/health` (`status: ok`, all services + 10 Solr cores ok), `/` and `/login`. |
| M0.5 | 2026-12-31 | [2026-12-31-m0-5-unified-test-lanes.md](../../operations/2026-12-31-m0-5-unified-test-lanes.md) | PR [#387](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/387) merged (`ceca672fa`, 16/16 CI checks green); CI and local `composer test` share 5 unified Pest lanes covering all 331 files with unassigned-file guard, merged coverage `34.39%` (floor 32%), and FinnGen service package `89.9%` (floor 80%). |
| M1.2 | 2026-12-31 | [2026-12-31-m1-2-route-protection-audit.md](../../operations/2026-12-31-m1-2-route-protection-audit.md) | PR [#388](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/388) (`8ab5e152c`, 16/16 green) + PR [#396](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/396) (`de6cc43f3`, 18/18 green) merged: `RouteProtectionInventoryTest` CI guard covers all 1,158 API routes, closes 2 fail-open webhooks, gates 354/375 authenticated routes with `permission:` middleware (21 reviewed login-only), and adds 46 role-matrix tests (not yet deployed / migration not yet applied to shared DB). |
