---
doc_type: lineage
status: active
date: 2026-12-31
owner: acumenus
module: fhir
lineage_anchor: true
supersedes: []
superseded_by: null
related_code:
  - backend/app/Services/Fhir/Export/FhirExportLifecycle.php
  - backend/app/Http/Controllers/Api/V1/FhirR4Controller.php
  - backend/app/Jobs/Fhir/RunFhirExportJob.php
  - backend/app/Console/Commands/PruneFhirExportsCommand.php
  - backend/routes/fhir.php
related_prs: []
---
# FHIR bulk `$export` lifecycle: audit, retention, cancel

Completion plan item M1.1 (`docs/lineage/plans/open/2026-12-31-parthenon-definitive-completion-plan.md`),
owner decision D4: 7-day retention; cancel stops the job at its next batch.

## Why

A bulk export writes patient-level NDJSON to `storage/app/fhir-exports/{job}/`.
Before this change nothing recorded who exported or downloaded, the files were
never deleted, and a running export could not be stopped.

## Behaviour

| Event | Result |
|---|---|
| `POST /fhir/$export` | Audit `fhir.export.start` (resource types, patient-id count). |
| Job completes | `expires_at = finished_at + FHIR_EXPORT_RETENTION_DAYS` (default 7). Audit `fhir.export.complete`. |
| Download | Audit `fhir.export.download`. `410` once expired. |
| `DELETE /fhir/$export/{id}` on a queued or running job | Status `cancelled`. The job checks between pages and resource types, stops, and deletes anything written. Audit `fhir.export.cancel`. |
| `DELETE` on a completed job | Files deleted at once, status `expired`. Audit `fhir.export.expire`. |
| `fhir:prune-exports` (hourly) | Deletes files past retention, marks the job `expired`. Rows are kept as the record. `--dry-run` lists without deleting. |
| Another user's job | `403` and audit `fhir.export.access_denied`. |
| Job fails | Partial files are removed. |

Audit metadata holds ids and counts only, never resource content.

## Access change

The four export routes now require `profiles.export`, granted to researcher,
data-steward, admin and super-admin. `viewer` and `mapping-reviewer` could
start a bulk export before (any authenticated user could) and no longer can.
Source visibility and job ownership checks are unchanged.

The single-resource FHIR read and search routes still carry `auth:sanctum`
only; adding `permission:profiles.view` there changes access for admin,
data-steward and mapping-reviewer and is left to the M1.2 route audit.

## Migrations

| Migration | Change | Reversible |
|---|---|---|
| `2026_12_31_000001_add_lifecycle_to_fhir_export_jobs_table` | Adds nullable `expires_at`, `cancelled_at`, `cancelled_by` and an index on `expires_at`. | Yes |
| `2026_12_31_000002_seed_profiles_export_permission` | Creates `profiles.export` and grants it to the four roles above. Idempotent. | Yes |

Both are additive. Until `000002` runs on an environment, only super-admin can
use bulk export there, so run both migrations in the same release step as the
code. Exports completed before `000001` have no `expires_at`; they are treated
as expiring at `finished_at` + retention, so the first prune run after deploy
deletes the files of every export older than the retention window.

## Verification (2026-12-31, worktree `feature/fhir-export-lifecycle`)

- `vendor/bin/pest tests/Feature/Fhir`: 56 passed (237 assertions) with `JobsApiTest`, against `parthenon_testing`.
- Pint clean; full-project PHPStan clean (`[OK] No errors`).
- `tsc --noEmit`, ESLint (`--max-warnings=0`), Vitest `FhirExportPage.test.tsx` (4 passed), `vite build`.
- Not run: Playwright `e2e/tests/regression/fhir-export.spec.ts` (needs the deployed build).
