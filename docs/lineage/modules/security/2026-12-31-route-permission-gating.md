---
doc_type: lineage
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
  - backend/database/seeders/RolePermissionSeeder.php
  - backend/database/migrations/2026_12_31_130000_seed_route_gating_permissions.php
  - backend/tests/Feature/Security/RoutePermissionRoleMatrixTest.php
  - backend/tests/Fixtures/Security/ungated-authenticated-routes.json
related_prs: []
---

# Route permission gating (completion plan M1.2)

## What changed

375 authenticated API routes required only a login. 354 now carry a
`permission:` middleware. The remaining 21 are deliberate login-only
exceptions, listed with a reason each in
`backend/tests/Fixtures/Security/ungated-authenticated-routes.json`: the
signed-in user's own profile, session and notifications, static help and
changelog, UI settings, the landing-page counts, the global search box and
websocket channel authorisation.

## Permission mapping

| Area | Read | Write | Run / export |
|---|---|---|---|
| cohort-definitions, phenotype-library, circe, library/cleanup | `cohorts.view` | `cohorts.create` | `cohorts.generate` |
| concept-sets | `concept-sets.view` | `concept-sets.create` | |
| vocabulary, concept-explorer, ariadne | `vocabulary.view` | | |
| studies/{study}/… | `studies.view` | `studies.edit` | |
| sources | `sources.view` | `sources.create`, `sources.edit`, `sources.delete` | |
| gis | `gis.view` | | |
| fhir reads, claims search | `profiles.view` | | |
| care-bundles | `care-bundles.view` | `care-bundles.create` (new) | |
| jobs | `jobs.view` | | `jobs.cancel` (cancel, retry) |
| etl | `etl.view` | `etl.create` | |
| analyses, network, strategus, hades, population-insights, negative-controls | `analyses.view` | `analyses.create` | `analyses.run` |
| commons (new) | `commons.view` | `commons.post` | |
| heor (new) | `heor.view` | `heor.create` | `heor.run` |
| investigations (new) | `investigations.view` | `investigations.create` | |
| publish (new) | `publish.view` | `publish.create` | `publish.export` |
| abby (new) | `abby.view` | `abby.use` | |
| text-to-sql, query-library (new) | `text-to-sql.generate` | | `text-to-sql.execute` |

Controller-level ownership checks are unchanged and still apply after the
route check.

## Role grants (owner decisions, 2026-12-31)

- **viewer** reads the new areas: `commons.view`, `heor.view`,
  `investigations.view`, `publish.view`, `abby.view`, `text-to-sql.generate`.
- **researcher** reads and writes them, may run generated SQL, and gains
  `care-bundles.create` and `jobs.cancel`.
- **data-steward** gets Commons and Abby, may run generated SQL, gains
  `care-bundles.create`, and keeps read access to studies, concept sets, GIS
  and patient records (`studies.view`, `concept-sets.view`, `gis.view`,
  `profiles.view`).
- **admin** gets Commons only. It has no cohort, concept-set, study,
  vocabulary or patient-record read.
- **mapping-reviewer** gets nothing new.

## Behaviour changes to expect on deploy

- viewers can no longer post in Commons or chat with Abby;
- admin and mapping-reviewer lose the research pages listed above;
- mapping-reviewer loses Commons and Abby;
- a user without a permission gets a 403 from the API; the frontend does not
  yet hide the corresponding navigation.

## Rollout

The migration only inserts permissions and grants; it changes no table
structure. Apply it by path before the new routes go live, otherwise the new
areas return 403 for every role except where a grant already exists:

```
php artisan migrate --path=database/migrations/2026_12_31_130000_seed_route_gating_permissions.php
```

`down()` revokes exactly the grants above and deletes the new permissions.

## Also fixed

`finngen.prs.compute` was created by a migration but missing from
`RolePermissionSeeder`, so re-running the seeder removed it from every role.
It is now in the seeder with the same roles as the migration.
