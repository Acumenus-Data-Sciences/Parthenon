---
doc_type: plan
status: superseded
date: 2026-06-21
owner: acumenus
module: platform
lineage_anchor: true
supersedes:
  - docs/lineage/plans/closed/2026-06-18-application-completion-plan.md
superseded_by: docs/lineage/plans/open/2026-12-31-parthenon-definitive-completion-plan.md
related_prs: []
related_code:
  - docs/lineage/plans/closed/2026-06-18-application-completion-plan.md
  - backend/app/Http/Controllers/Api/V1/FhirR4Controller.php
  - backend/app/Http/Controllers/Api/V1/SourceProfilerController.php
---

# Remaining-53 Collaborative Execution Plan

> **Closed 2026-12-31 — superseded** by
> `docs/lineage/plans/open/2026-12-31-parthenon-definitive-completion-plan.md`.
> Its 48 open items are carried by workstream in the new plan's traceability
> table. Its Workstream 7 (a live study-114 `execute=true` re-run) is replaced:
> that run would only re-evaluate existing results, so the new plan requires a
> fresh-execution contract first.

Successor to `../closed/2026-06-18-application-completion-plan.md`, which was
closed as superseded on 2026-12-31 at 125 of 178 items. **This plan is now the
single tracker** for the 53 items that plan left open: the workstreams below say
how each is worked, and the [carried-forward checklist](#carried-forward-checklist)
at the end is where each is checked off. Each
workstream states what exists, the concrete work, an explicit **[USER]** vs
**[CLAUDE]** split, the files/commands, the acceptance gate, and a recommended
order. Legend: **[USER]** = a decision, credential, hosted run, or visual sign-off
only you can give; **[CLAUDE]** = implementation I can do once unblocked.

> How we work each item: (1) you confirm the **[USER]** inputs at the top of a
> workstream; (2) I implement the **[CLAUDE]** steps with tests; (3) we verify
> against the acceptance gate; (4) I commit + check the box in the carried-forward
> checklist below.
> Every code change runs the pre-commit gate (Pint, PHPStan L8, tsc, ESLint,
> Vitest, vite build) before it lands.

> **State check 2026-12-31.** No item in this plan has been closed since it was
> written. Spot-checked against the tree: `SourceProfilerPage.tsx` still has the
> no-op `onCompare` and the placeholder comment, and no `ScanComparisonView`
> exists; the FHIR `$export` path has no cancel route and no `expires_at` column;
> `DatabaseStep.tsx` still renders the "coming soon" connector group;
> `vite.config.ts` has no visualizer or manual chunking; all eight template
> Phase-4 plans and the signed-release plan are still in `plans/open/`. The lint
> count (33 on 2026-06-21) and the hosted-smoke items were not re-measured.

---

## Workstream 1 — Finish the two shipped-backend features (highest value, low risk)

Both backends shipped this session; only the UI / engine extension remains.

### 1a. Source Profiler comparison UI + delta extension (Phase 4)
- **State:** cross-source API `GET /scan-profiles/compare` + `CompareProfilesRequest`
  + `CrossSourceCompareTest` shipped (`a7b741ec9`). The diff engine
  (`ScanComparisonService`) already emits schema / row-count / null-rate / distinct
  deltas. Frontend placeholder at `SourceProfilerPage.tsx:481` is still empty.
- **[CLAUDE]** Build `frontend/src/features/etl/components/ScanComparisonView.tsx`
  (summary band + regressions/improvements/schema-changes tables + loading/empty/
  error states), `fetchCrossComparison` in `etl/api.ts`, `useCrossComparison` hook,
  and wire `SourceProfilerPage.tsx` (replace the no-op `onCompare`, add a
  "Compare against…" baseline selector for cross-entity picks). Add Vitest +
  i18n in `etlAqueductResources.ts`.
- **[CLAUDE]** Extend `ScanComparisonService` with **vocabulary** + **distribution**
  deltas (the two delta dimensions the audit found missing).
- **[USER]** Sign off on the comparison UX (the cross-entity baseline-picker
  interaction) after I post a screenshot/build.
- **Acceptance:** `SourceProfilerPage` shows a real diff for two profiles from
  different sources; `npm run build` + Vitest green; checklist items 1a checked.

### 1b. FHIR export hardening: cancel + audit logging + retention (Phase 4)
- **State:** the export page + `$export` backend ship (`ba395805a`); the page
  polls + downloads. Three backend gaps remain.
- **Priority:** `$export` is a bulk PHI egress path. Audit logging and download
  retention are HIGHSEC §7 compliance gaps, not optional hardening, so this item
  goes first in the sequence.
- **[USER]** Decide the **download-retention window** (e.g. 7 days) and whether
  cancellation should hard-stop the job or mark it `cancelled` and let it finish.
- **[CLAUDE]** Add `DELETE /fhir/$export/{id}` (cancel) → new `cancelled` status +
  a mid-run check in `RunFhirExportJob`; emit an **audit-log** entry on
  start/cancel/download (the app's audit-logging middleware/service); a scheduled
  **retention prune** of expired export files + a `expires_at` column. Add the
  cancellation + retention feature tests (`FhirBulkExportApiTest`).
- **Acceptance:** cancel/audit/retention tested; checklist items 1b checked.

---

## Workstream 2 — Connector "Enterprise" UI relabel (Phase 4/9, decided, i18n-gated)

- **State:** ADR-0021 decided **enterprise-only**; the wizard still shows
  "Coming Soon" because the `dataSourceIngestionResources.ts` strings recur across
  ~11 locale blocks and a blind sweep is risky.
- **[USER]** Confirm the badge copy ("Enterprise" / "Enterprise tier") and whether
  to localize it or keep the English tier name in all locales.
- **[CLAUDE]** Add `enterprise` / `enterpriseShort` keys to all locale blocks
  (carefully, block-by-block) and switch `DatabaseStep.tsx` from the coming-soon
  group to an Enterprise-tier badge.
- **Acceptance:** wizard shows an Enterprise tier (not "coming soon"); i18n parity
  test green; checklist items 2 checked.

---

## Workstream 3 — The 8 ingestion-template Phase-4 plans (separate committed plans)

Each is its own `plans/open/2026-05-07-…` plan; most are ML/research efforts, not
quick slices. Recommend tackling in this order; **[USER]** picks scope per item.

| Plan | Nature | First step |
|---|---|---|
| Cross-encoder rerank ship/hold | **decision** | [USER] ship vs hold → [CLAUDE] record + wire/remove |
| Quarterly upstream-diff workflows | small | [CLAUDE] adjust the existing weekly crons to the quarterly spec |
| Reviewer UI timed test | medium | [CLAUDE] add the timed reviewer test against seeded data |
| Auto-approval calibration | medium | [USER] threshold policy → [CLAUDE] calibration + tests |
| Llettuce reevaluation | research | [USER]+[CLAUDE] run the eval harness (sidecar) |
| FHIR Bulk Data reader | feature | [CLAUDE] `FhirBulkClaimsReader` + streaming manifest |
| BGE-base per-vocabulary LoRA | **ML training** | [USER] GPU/time budget → [CLAUDE] training run |
| Federated mapping spike | **hold-final** | blocked on Hive Networks (ADR-0021) |

- **Acceptance:** each plan moves to `plans/closed/` with its own closeout, or is
  explicitly re-scoped; checklist items 3 checked as they close.

---

## Workstream 4 — Signed release packaging (Phase 8, needs release infra)

- **State:** the signing CI (`build-rust-installer-gui.yml`) exists (macOS
  notarize, Windows trusted-signing, Linux deb/rpm/AppImage, SLSA) but has never
  produced attached signed assets — it only runs on `release` events with secrets.
- **[USER]** Provide/confirm the signing secrets (Apple notarization creds, Windows
  trusted-signing, GPG) in repo secrets, and cut a tagged release.
- **[CLAUDE]** Verify the release workflow end-to-end on a pre-release tag, capture
  signature-verification output, and write the release-evidence closeout.
- **Acceptance:** a release has signed, independently-verifiable macOS/Windows/Linux
  assets; checklist items 4 checked.

---

## Workstream 5 — Hosted-smoke / environment-dependent gates (Phase 6/4)

These need a running sidecar or seeded data; best done against hosted staging.

- **FinnGen/genomics E2E readiness** — **[USER]** confirm hosted FinnGen source is
  seeded (`php artisan finngen:setup-source`); **[CLAUDE]** turn the `test.skip`
  readiness gates into seeded fixtures or explicit prerequisites.
- **PACS/Orthanc hosted smoke** — **[USER]** confirm Orthanc creds; **[CLAUDE]** add
  a hosted smoke proving credentials/stats-refresh/study-browser (kept separate
  from the mocked Laravel PACS-auth unit test).
- **Local-model CE validation** — **[USER]** run the local-model agent backend with
  a model loaded; **[CLAUDE]** validate behavior + record a scoped follow-up only
  for remaining work.
- **MIMIC/testcontainer seeding + ARTEMIS v0.2.0 artifacts** — **[CLAUDE]** make the
  testcontainer vocab seed reproducible and run the ARTEMIS workflow to materialize
  the v0.2.0 patterns.
- **Acceptance:** the corresponding env-bound skips become passing fixtures or
  documented hosted-only checks; checklist items 5 checked.

---

## Workstream 6 — Frontend quality (Phase 7, runtime-QA gated)

- **Index chunk reduction** — **[CLAUDE]** add `rollup-plugin-visualizer`, analyze
  the ~5.9 MB eager index chunk, and propose a conservative vendor split + a
  bundle-size gate; **[USER]** browser-smoke-test the built app (a vendor split can
  cause init-order errors invisible to `vite build`).
- **33 lint warnings** — **[CLAUDE]** work them per-case (22 `set-state-in-effect`
  are behavior-sensitive — each needs a focused review + test).
- **Responsive screenshots** — **[USER]+[CLAUDE]** capture/verify key layouts.
- **Acceptance:** `npm run lint` at zero (or documented accepted exceptions);
  documented bundle thresholds; checklist items 6 checked.

---

## Workstream 7 — The live prod gate (Phase 3, operator-scheduled)

- **State:** protocol-to-publication P0–P6 shipped + offline/dry-walk green; the
  only blocker to closing that plan is the live run.
- **[USER]** Schedule a maintenance window for the study-114 `execute=true`
  orchestration (~90 min of prod analytics on the shared PG).
- **[CLAUDE]** Drive the run, confirm the S5 halt with estimates blinded against
  real analytics, then move the protocol-to-publication plan to `plans/closed/`.
- **Acceptance:** study-114 live gated re-run passes; protocol-to-publication plan
  closed.

---

## Workstream 8 — Phenotype-validation contract coverage (Phase 3)

Added 2026-12-31: this open item had no workstream in the original playbook.

- **State:** `PhenotypeValidationTest.php` has 17 passing backend contract cases;
  no frontend test covers the resolved multi-reviewer adjudication behavior.
- **[CLAUDE]** Add Vitest coverage for the phenotype-validation API hooks and the
  adjudication UI states against the shipped response shapes.
- **Acceptance:** frontend tests pin the same contract the backend tests do;
  checklist item 8 checked.

---

## Recommended sequence

1. **Workstream 1**, with **1b first** (PHI export audit logging and retention),
   then 1a's UI and the profiler delta extension.
2. **Workstream 2** (connector relabel — quick once copy is confirmed).
3. **Workstream 6** lint burn-down (incremental, low coordination).
4. **Workstream 5** hosted gates + **Workstream 4** signed releases (need your
   infra/creds).
5. **Workstream 3** template plans (scope each with you).
6. **Workstream 7** live prod gate (schedule when convenient).

Workstream 8 is small and independent; it can ride along with 1a.

## Carried-forward checklist

These are the 53 boxes left open in the closed completion plan, grouped by the
workstream that owns them; the phase in brackets is where each sat in that plan.
An item closes as shipped (with evidence), as not applicable (with the decision
that made it so), or by its owning plan closing.

### 1a. Source Profiler comparison

- [ ] Complete Source Profiler comparison (parent). [P4]
- [ ] Add vocabulary and distribution deltas to `ScanComparisonService`. [P4]
- [ ] Replace the comparison placeholder with real loading, empty, error and
  success states. [P4]
- [ ] No primary ingestion/source page displays a placeholder for committed
  product scope. [P4 acceptance]

### 1b. FHIR export hardening

- [ ] Audit logging and download retention for `$export`. [P4]
- [ ] Cancel endpoint plus cancellation feature tests. [P4]

### 2. Connector matrix

- [ ] The connector matrix is reflected in UI, docs and tests. [P4 acceptance]
- [ ] Optional surfaces no longer look like unfinished core product promises.
  [P9 acceptance]
- [x] Per shipped connector: connection validation, credential storage, schema
  discovery, smoke tests. [P4] Not applicable: ADR-0021 made all five cloud
  connectors enterprise-only, so none ships in this scope.
- [x] Implement one complete non-Prefect orchestration adapter. [P9] Not
  applicable: ADR-0021 decided the adapters are developer-extension examples.

### 3. Ingestion-template Phase-4 plans

Each closes when its own plan in `plans/open/` closes.

- [ ] Finish the existing ingestion-template Phase-4 plans (parent). [P4]
- [ ] BGE-base per-vocabulary LoRA. [P4]
- [ ] Reviewer UI timed test. [P4]
- [ ] Auto-approval calibration. [P4]
- [ ] Cross-encoder rerank ship/hold decision. [P4]
- [ ] Llettuce reevaluation. [P4]
- [ ] FHIR Bulk Data reader. [P4]
- [ ] Federated mapping spike (hold-final per ADR-0021; Hive Networks gate). [P4]
- [ ] Quarterly upstream-diff workflows. [P4]

### 4. Signed release packaging

Closes with `2026-04-23-signed-release-packaging.md`.

- [ ] Complete signed release packaging (parent). [P8]
- [ ] Produce verified signed macOS, Windows and Linux release assets. [P8]
- [ ] Record signature verification, notarization/trusted signing and release-note
  evidence. [P8]
- [ ] Release artifacts are signed and independently verifiable. [P8 acceptance]

### 5. Hosted-smoke and environment-dependent gates

- [ ] Close environment-bound ingestion test skips (parent). [P4]
- [ ] Make MIMIC-IV/testcontainers vocabulary seeding reproducible. [P4]
- [x] Provide anonymizer and SciSpaCy sidecar readiness checks. [P4] Shipped:
  `SidecarReadinessCommand` probes both; the closed plan's Phase 8 already
  recorded this and the Phase 4 box was never reconciled.
- [ ] Generate ARTEMIS v0.2.0 pattern artifacts in the documented workflow. [P4]
- [ ] Template E2E and performance tests pass with documented fixtures and
  sidecars. [P4 acceptance]
- [ ] Validate local-model CE behavior; open a follow-up only for remaining
  work. [P5]
- [ ] Stabilize FinnGen and genomics E2E readiness (parent). [P6]
- [ ] Provide seeded data/readiness checks for code explorer and gallery smoke
  tests. [P6]
- [ ] Turn environment skips into explicit prerequisites or passing fixtures. [P6]
- [ ] Preserve PACS/Orthanc runtime verification (parent). [P6]
- [ ] Keep raw Orthanc REST/DICOMweb health separate from Laravel PACS auth
  checks. [P6]
- [ ] Maintain a hosted smoke proving current credentials, stats refresh and
  study-browser access. [P6]
- [ ] Genomics, PACS and CDM tests have clear local-vs-hosted ownership.
  [P6 acceptance]
- [ ] No clinical-workbench page depends on hidden seeded state without a
  readiness message. [P6 acceptance]
- [ ] Runtime smoke gates prove the configured environment, not only local source
  behavior. [P8 acceptance]
- [ ] Operators have a single runbook for service readiness and test skips.
  [P8 acceptance] The skip inventory and the promotion-gates doc exist as two
  files; decide whether to merge them or accept the pair.

### 6. Frontend quality

- [ ] Split map/GIS, Commons, DimensionToggle, lucide icon usage and other large
  surfaces where route-level loading is practical. [P7]
- [ ] Keep generated chunk names stable enough for regression tracking. [P7]
- [ ] Add bundle-size reporting to the normal frontend gate. [P7]
- [ ] Burn down the lint warnings (parent; 33 at last count). [P7]
- [ ] Fix React hook purity, immutability, set-state-in-effect and static
  component warnings. [P7]
- [ ] Remove or justify Fast Refresh boundary violations. [P7]
- [ ] Remove unused variables and dead code in tested files. [P7]
- [ ] Verify important responsive layouts with screenshots. [P7]
- [ ] `npm run lint` passes with zero warnings or documented accepted
  exceptions. [P7 acceptance]
- [ ] `npm run build` passes with documented bundle thresholds. [P7 acceptance]

### 7. Live prod gate

- [ ] Study-114 `execute=true` gated re-run passes and the
  protocol-to-publication plan closes. This is the last blocker under "all P0/P1
  tasks shipped, de-scoped or superseded". [Closeout]

### 8. Phenotype validation

- [ ] Add frontend/API contract coverage for the resolved phenotype-validation
  behavior. [P3]

### Closeout

- [x] Move the completion plan to `plans/closed/` with `status: superseded` and a
  link to its successor. [Closeout] Done 2026-12-31.
- [x] Regenerate `docs/lineage/catalog.md` and run the docs checks after the
  move. [Closeout] Done 2026-12-31.
- [ ] When every item above is closed, move this plan to `plans/closed/` with
  closeout evidence.
