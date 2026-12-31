---
doc_type: lineage
status: active
date: 2026-12-31
owner: acumenus
module: studies
lineage_anchor: true
supersedes: []
superseded_by: null
related_prs: [390, 392]
related_code:
  - backend/database/migrations/2026_12_31_120000_create_study_run_evidence.php
  - backend/app/Models/App/StudyRun.php
  - backend/app/Models/App/StudyRunItem.php
  - backend/app/Models/App/StudyGate.php
  - backend/app/Models/App/StudyResult.php
  - backend/tests/Feature/Studies/StudyRunEvidenceSchemaTest.php
---

# Study run evidence schema

This migration provides the storage for [M3.1](../../plans/open/2026-12-31-parthenon-definitive-completion-plan.md) and the [fresh execution design](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/390). Phase 1b adds tables, constraints and Eloquent mappings. It leaves run creation and dispatch disabled. A schema rollout still requires separate approval.

## How evidence is identified

| Record | Identity and retention |
| --- | --- |
| `study_runs` | A UUID identifies a run. A study, actor and idempotency key identify a request. The design session must belong to the study and the version must belong to that session. Inputs, the execution contract digest and the manifest are fixed. The final snapshot can be written once. |
| `study_run_items` | Stage, scope, site when present, and item key identify one expected piece of work per run. An execution, cohort generation or DQD run can be reserved once. The source, study analysis and site must match their referenced records. Local and federated execution identifiers refer to separate tables. |
| `study_gates` | Every run decision adds a revision for its stage, key, scope and site. The existing thresholds and metrics stay with the decision. Evidence references belong in `evidence_json`. |
| `study_results` | Results reference the exact run, version and item. Each contrast, outcome and result type has its own revisions. An output without an outcome uses the item as its identity. A site row requires its site and submission. A local row requires its analysis execution. A pooled row has no site or submission. |

PostgreSQL foreign keys prevent parent removal or reassignment. Triggers retain the run and its items, keep reservations from being reused and protect gate and result revisions against updates, deletion and existing cascading actions. The DQD UUID identifies a set of checks in `dqd_results`. There is no unique parent for that set. The execution service must verify the exact checks, source and completeness and retain their evidence.

## Compatibility and rollout

Historical rows keep a null `study_run_id`. The prior gate and local projection keys keep their names and semantics for that population. The migration leaves historical site duplicates intact. It infers no run membership from timestamps. Separate partial indexes distinguish site rows from local or pooled rows, where PostgreSQL would otherwise admit multiple null site keys.

Before enabling writers, scope historical queries and projectors explicitly to null run IDs and update readers and blinding together. The existing legacy writers look up a study-wide key. The [lock contract](https://github.com/Acumenus-Data-Sciences/Parthenon/pull/392) provides inputs for a future run. No reader or writer switches to the new tables here.

The transactional migration builds indexes on existing parent tables and replaces two uniqueness rules. Assess index build time and locking on a representative copy before rollout. An empty ledger can be rolled back. Once a run exists, rollback refuses to remove the ledger. Disable new starts and preserve evidence.

## Verification

The upgrade fixture on disposable PostgreSQL 16 contained one historical gate, a local result and two results for the same site. Checksums of the historical values matched after upgrade, empty-ledger rollback and reapplication. A second rollback with one synthetic run failed as intended. The run, migration record and historical values remained intact. The schema tests use transactions and savepoints for expected failures.

For local verification use a disposable, pre-migrated PostgreSQL database named `parthenon_<label>_test`. Set `PARTHENON_DISPOSABLE_DB` to its exact name. With both application and test connections isolated there, run the following from `backend/`.

```sh
php artisan migrate --path=database/migrations/2026_12_31_120000_create_study_run_evidence.php --no-interaction
vendor/bin/pest tests/Feature/Studies/StudyRunEvidenceSchemaTest.php
```

The test suite runs on the ephemeral GitHub-hosted test database too. It never invokes migration or teardown commands. The shared test database is outside this procedure.
