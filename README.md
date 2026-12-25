<div align="center">

<img src="frontend/public/parthenon_icon.png" alt="Parthenon" width="96" />

# Parthenon

### The Unified Outcomes Research Platform for OMOP CDM v5.4

**One login. One stack. From clinical question to calibrated manuscript.**

Parthenon replaces more than a dozen fragmented OHDSI applications — Atlas, WebAPI, Achilles, DataQualityDashboard, WhiteRabbit, Usagi, Circe, CohortMethod, PatientLevelPrediction, Strategus, and SqlRender — with a single, governed Laravel 11 + React 19 platform built for real-world evidence at scale.

[![CI](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/workflows/ci.yml/badge.svg)](https://github.com/Acumenus-Data-Sciences/Parthenon/actions/workflows/ci.yml)
[![Release](https://img.shields.io/badge/Release-v1.0.9-C9A227)](docs/blog/2026-06-26-v1-0-9-release-notes.md)
[![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)](https://php.net)
[![React 19](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black)](https://react.dev)
[![OMOP CDM v5.4](https://img.shields.io/badge/OMOP_CDM-v5.4-2DD4BF)](https://ohdsi.github.io/CommonDataModel/)
[![License](https://img.shields.io/badge/License-AGPLv3-9B1B30.svg)](LICENSE)

[**Live Demo**](https://parthenon.acumenus.net) · [**User Manual**](https://parthenon.acumenus.net/docs) · [**API Reference**](https://parthenon.acumenus.net/docs/api) · [**Interactive Showcase**](website/index.html)

</div>

---

![Parthenon Unified Outcomes Research Dashboard](docs/screenshots/01-dashboard.webp)

> **Parthenon Dashboard** — Live CDM characterization across 1M persons and 143.4M clinical events, with instant source switching, demographic age pyramids, domain completeness, active cohorts, and **Abby AI** always one click away.

---

## The Problem

Running a real-world evidence study with classic OHDSI tooling means juggling 10+ separate applications — Atlas, WebAPI, Achilles, DataQualityDashboard, WhiteRabbit, Usagi, CohortMethod, PatientLevelPrediction, Strategus, and more — each with its own runtime (Java, R, Knockout.js, .NET), its own credentials, its own UI dialect, and its own failure modes. A researcher asking a single clinical question spends more time wrestling infrastructure than advancing science.

**Parthenon collapses the entire lifecycle into one cohesive application.** One login. One Docker Compose topology. One Circe-compatible cohort builder that flows directly into Achilles characterization, DQD validation, incidence rates, treatment pathways, R/HADES causal estimation, patient-level prediction, empirical calibration, and a gate-verified manuscript — without ever changing tools.

---

## Product Tour

| Circe-Compatible Cohort Builder + Abby AI | Semantic Concept Sets + Phoebe Recommendations |
|---|---|
| ![Cohort Builder](docs/screenshots/02-cohort-builder.webp) | ![Concept Set Editor](docs/screenshots/03-concept-set.webp) |
| Drag-and-drop primary, inclusion, and censoring criteria with live SQL preview, diagnostics, overlap, patient lists, and one-click **Abby AI** assistance. | Search 7M+ OMOP concepts via keyword or vector semantic search, toggle descendants/exclusions, and pull **Phoebe** concept recommendations inline. |

| Built-In Data Explorer (Achilles · DQD · Ares) |
|---|
| ![Data Explorer](docs/screenshots/04-data-explorer.webp) |
| Full Achilles characterization (~200 analyses), DataQualityDashboard (~3,500 checks), temporal trends, birth-year density histograms, and multi-source Ares comparisons — **zero R setup required**. |

---

## What Researchers Can Do

### 1. Build & Share Circe-Compatible Cohorts
Define complex clinical phenotypes using the exact Circe expression format used by OHDSI Atlas — with a modern drag-and-drop editor, real-time SQL preview, cohort overlap analysis, missing-cohort diagnostics (index-event breakdown, attrition, orphan concepts), and person-count feedback against any registered CDM source. Import existing Atlas JSON definitions without modification and share cohorts via read-only links.

### 2. Explore 7M+ OMOP Vocabulary Concepts
Search SNOMED, RxNorm, LOINC, ICD-10, and CPT-4 by name, code, synonym, or vector semantic similarity via **Hecate** and **Solr**. Navigate ancestor/descendant hierarchies, inspect source-to-standard mappings, pull **Phoebe** recommendations, and export Atlas-compatible concept sets.

### 3. Characterize Data Quality Without R
Know your data before you analyze it. Parthenon ships a native **Achilles** engine (~200 analyses) and **DataQualityDashboard** (~3,500 checks) directly inside Data Explorer — tracking record counts, demographic pyramids, temporal density, Achilles HEEL violations, and multi-source **Ares** benchmarks across every OMOP domain.

### 4. Execute End-to-End OHDSI & HADES Analyses
Run six integrated study designs and package any combination into a unified Study with single-button execution:
- **Characterizations** — baseline covariate profiles across target and comparator cohorts
- **Incidence Rates** — time-at-risk incidence with age, gender, and calendar-year stratification
- **Treatment Pathways** — real-world therapy sequence Sankey visualizations
- **Population-Level Estimation** — comparative effectiveness via managed **CohortMethod** (`darkstar` R sidecar) with negative-control empirical calibration
- **Patient-Level Prediction** — machine-learning risk models via **PatientLevelPrediction** (`darkstar` R sidecar)
- **Self-Controlled Case Series (SCCS) & Evidence Synthesis** — meta-analysis and multi-site forest plots

### 5. Deterministic Protocol-to-Publication Pipeline (ADR-0020)
Shipped in **v1.0.9**, studies move through a deterministic finite-state machine from protocol to manuscript:
- **Content-addressable provenance spine** tying every draft figure and table to exact input hashes and code versions
- **Empirical calibration & multiplicity correction** wired directly into CohortMethod so uncalibrated estimates never leak into manuscripts
- **Scientific gate ledger & estimate blinding** (`studies.gating_enabled`) preventing premature unblinding
- **Gate-aware Manuscript Composer** generating STROBE/RECORD manuscripts with provenance appendices exportable to **DOCX**, **XLSX**, **PNG**, and **SVG**

### 6. Beyond Classic OHDSI: Genomics, Imaging, Radiogenomics, GIS & HEOR
- **Genomics & Imaging**: Annotate VCF variants, inspect DICOM studies inside an embedded **Orthanc + OHIF / Cornerstone3D** viewer, and bridge radiogenomic features into cohort criteria
- **Care Quality & HEOR**: Evaluate **45 pre-built care bundles** and **438 care gap measures** alongside health-economics analytics
- **Geospatial (GIS)**: Upload regional datasets and map clinical prevalence and social determinants
- **Patient Timelines**: Drill into individual patient histories across conditions, drugs, procedures, labs, and observations

### 7. AI-Powered Ingestion & Live Epic FHIR Interoperability
- **CSV & Source Profiling**: Upload source exports and let **BlackRabbit** + AI ingestion profile schemas, suggest OMOP mappings with confidence scores, and stage uncertain rows in a human review queue
- **FHIR-to-CDM & Bulk `$export`**: Medgnosis-parity FHIR mappers (including `CarePlan`, `Goal`, `CareTeam`, `DocumentReference`, `Coverage`, `ServiceRequest`), soft-delete crosswalks, public **JWKS** for **Epic SMART Backend Services** (validated against the live Epic sandbox), and rate-limited OMOP-to-FHIR Bulk `$export`

### 8. Omnipresent Abby AI Copilot
Grounded across **38 page contexts**, **Abby** (powered by local **MedGemma / Ollama** by default, or any of **8 supported AI providers** including Anthropic, OpenAI, Azure, Gemini, Mistral, Cohere, and Bedrock) translates plain-English clinical criteria into Circe JSON cohorts, explains complex phenotypes, runs read-only data interrogations, and orchestrates studies end-to-end — with HIGHSEC API key masking and cloud-safety gates.

---

## What Parthenon Replaces

| Legacy OHDSI Tool | Parthenon Replacement |
|---|---|
| **Atlas** (Knockout.js UI) | Modern React 19 SPA with full Atlas cohort & concept set import/export parity |
| **WebAPI** (Java / Spring) | Typed Laravel 11 / PHP 8.4 REST API with Sanctum auth, Spatie RBAC & OpenAPI SDK |
| **Achilles** (R) | Native built-in characterization engine (~200 analyses), zero R dependency |
| **DataQualityDashboard** (R) | Built-in DQD engine (~3,500 checks) with interactive violation explorer |
| **Usagi** (Java desktop) | AI-powered concept mapper with confidence scoring and human review queue |
| **WhiteRabbit** (Java) | **BlackRabbit** + AI source profiler with schema & concept mapping suggestions |
| **Circe** (Java) | Built-in Circe JSON-to-SQL compiler with real-time preview |
| **CohortMethod / PLP / SCCS** (R) | Managed **Darkstar** R/HADES sidecar with empirical calibration & structured diagnostics |
| **Strategus** (R) | Built-in protocol-to-publication study orchestrator & scientific gate ledger |
| **SqlRender** (R / Java) | Native PHP SQL dialect layer — zero R or JVM dependency |
| **ETL-CDMBuilder** (.NET) | AI-assisted CSV & FHIR-to-CDM ingestion pipeline with review workflows |

---

## Key Capabilities at a Glance

| Capability | Details |
|---|---|
| **Atlas parity** | Full import/export compatibility with Atlas cohort definitions and concept sets |
| **Protocol-to-Publication** | Provenance hashes, empirical calibration, estimate blinding, DOCX/XLSX/SVG export |
| **FHIR & SMART** | Epic SMART Backend Services JWKS, FHIR-to-CDM ingestion, OMOP-to-FHIR Bulk `$export` |
| **Omnipresent Abby AI** | 38 grounded page contexts, 8 AI providers, local MedGemma/Ollama default for CE |
| **API & TypeScript SDK** | Auto-generated OpenAPI spec (Scramble + Stoplight Elements) — 173+ documented endpoints |
| **Enterprise Security** | HIGHSEC controls, scoped CORS, RBAC on every PHI route, LDAP/OAuth2/OIDC/SAML |
| **Sidecar Readiness Gate** | `php artisan sidecars:readiness --json` probes all 9 sidecars before promotion |
| **Acropolis Infrastructure** | Optional Traefik auto-TLS, Portainer, pgAdmin, Authentik SSO, Wazuh 4.14, Superset, DataHub, n8n |
| **Guided Experience** | 6-step super-admin setup wizard, interactive tours, contextual `?` help on every screen |
| **Full CI Quality Suite** | PHPStan Level 8, Pint, Pest, strict TypeScript, ESLint, Vitest, mypy, pytest |

---

## Getting Started

### Prerequisites
- Docker and Docker Compose v2
- Git
- Python 3.9+ (for the guided installer)

### Recommended: Source Bootstrap

```bash
curl -fsSL https://parthenon.acumenus.net/install.sh | sh
```

Pin a specific release for repeatable deployments:

```bash
curl -fsSL https://parthenon.acumenus.net/install.sh | sh -s -- --version v1.0.9
```

> On Windows, run from a WSL 2 shell with Docker Desktop WSL integration enabled.

### Full Production Stack (Parthenon + Acropolis Infrastructure)

Includes Traefik automatic TLS, Portainer, pgAdmin, plus Enterprise options (n8n, Apache Superset, DataHub, Authentik SSO, Wazuh 4.14 security monitoring):

```bash
git clone https://github.com/Acumenus-Data-Sciences/Parthenon.git
cd Parthenon
python3 install.py --with-infrastructure
```

### Quick Start: Application Only

```bash
git clone https://github.com/Acumenus-Data-Sciences/Parthenon.git
cd Parthenon
python3 install.py
```

The Rich TUI installer guides you through prerequisites, experience tier (`Beginner` / `Experienced`), `UMLS_API_KEY` capture for vocabulary workflows, optional Enterprise Key, container startup, migrations, frontend build, and initial seeding in 9 automated phases.

### Manual Install

```bash
git clone https://github.com/Acumenus-Data-Sciences/Parthenon.git
cd Parthenon

cp .env.example .env
cp backend/.env.example backend/.env
# Configure PARTHENON_INTERNAL_TOKEN and matching DB_PASSWORD in .env and backend/.env

docker network create acumenus 2>/dev/null || true
docker network create acropolis-backend 2>/dev/null || true
mkdir -p data/wiki

docker compose up -d
docker compose exec php php artisan key:generate
docker compose exec php php artisan migrate
docker compose exec php php artisan admin:seed
docker compose --profile dev run --rm node sh -c "cd /app && npm ci --legacy-peer-deps && npx vite build"
```

Open **http://localhost:8082** to launch the setup wizard.

### Safe Server-Side Ref Promotion

```bash
./deploy-ref.sh main
./deploy-ref.sh v1.0.9
./deploy-ref.sh a1b2c3d -- --frontend
```

---

## First Steps After Install

1. **Register a CDM source** — *Administration → Data Sources* → connect PostgreSQL/OMOP CDM v5.4
2. **Verify sidecars** — run `docker compose exec php php artisan sidecars:readiness`
3. **Explore Vocabulary** — confirm concept resolution and `UMLS_API_KEY` readiness for vocabulary refreshes
4. **Run Achilles & DQD** — *Data → Data Explorer* → select source → run characterization
5. **Create or import a Cohort** — *Research → Cohort Definitions* → build visually, import Atlas JSON, or ask Abby AI
6. **Launch a Study** — bundle characterization, incidence, pathways, and HADES estimation into a gated Protocol-to-Publication study

---

## Interactive Mini-Website

Parthenon ships with a standalone Scroll Experience showcase site in [`website/`](website/index.html) featuring parallax storytelling, a pinned product walkthrough, a legacy-to-unified consolidation showcase, and architectural deep dives. Preview it locally with:

```bash
python3 -m http.server 8095 --directory website
# Open http://localhost:8095
```

---

## Documentation

| Resource | Location |
|---|---|
| **User Manual** (26 chapters + 7 appendices) | [parthenon.acumenus.net/docs](https://parthenon.acumenus.net/docs) |
| **API Reference** (173+ OpenAPI endpoints) | [parthenon.acumenus.net/docs/api](https://parthenon.acumenus.net/docs/api) |
| **v1.0.9 Release Notes** | [docs/blog/2026-06-26-v1-0-9-release-notes.md](docs/blog/2026-06-26-v1-0-9-release-notes.md) |
| **Atlas → Parthenon Migration Guide** | [parthenon.acumenus.net/docs/migration](https://parthenon.acumenus.net/docs/migration) |
| **Technical Architecture** | [docs/lineage/design/strategy/SPECS.md](docs/lineage/design/strategy/SPECS.md) |
| **CE / EE Extension Points** | [docs/lineage/design/architecture/extension-points.md](docs/lineage/design/architecture/extension-points.md) |
| **Roadmap (v1.0.9 → v2.5)** | [ROADMAP.md](ROADMAP.md) |
| **SDLC & Development Process** | [docs/lineage/design/strategy/SDLC-plan.md](docs/lineage/design/strategy/SDLC-plan.md) |

---

## Contributing

1. Fork and clone the repository
2. Branch off `main`: `git checkout -b feature/your-feature`
3. Follow the SDLC process in [docs/lineage/design/strategy/SDLC-plan.md](docs/lineage/design/strategy/SDLC-plan.md)
4. Pass all quality gates: PHPStan Level 8, Pint, Pest, TypeScript strict, ESLint, Vitest
5. Open a pull request against `main` with a green CI run

The original OHDSI Atlas codebase is preserved at the `archive/legacy` branch.

---

<!-- AUTO-STATS -->
## Platform Stats

> Auto-updated by the Parthenon docs-sync automation.

| Metric | Count |
|---|---|
| **Frontend features** | 33 modules |
| **Frontend pages** | 65 page components |
| **API controllers** | 81 |
| **API routes** | 434+ registered |
| **Docker services** | 18 containers |
| **Test files** | 2528 (21 PHP, 38 TS, 2444 Python, 25 E2E) |

### Frontend Feature Modules

`abby-ai`, `administration`, `analyses`, `auth`, `care-gaps`, `cohort-definitions`, `concept-sets`, `dashboard`, `data-explorer`, `data-sources`, `estimation`, `etl`, `evidence-synthesis`, `genomics`, `gis`, `help`, `heor`, `imaging`, `ingestion`, `jobs`, `pathways`, `phenotype-library`, `prediction`, `profiles`, `publish`, `radiogenomics`, `sccs`, `settings`, `strategus`, `studies`, `study-agent`, `text-to-sql`, `vocabulary`

### Docker Services

| Service | Ports |
|---|---|
| nginx | ${NGINX_PORT:-8082}:80 |
| php | internal |
| node | ${VITE_PORT:-5175}:5173 |
| postgres | ${POSTGRES_PORT:-5480}:5432 |
| redis | ${REDIS_PORT:-6381}:6379 |
| python-ai | ${AI_PORT:-8002}:8000 |
| chromadb | internal |
| study-agent | ${STUDY_AGENT_PORT:-8765}:8765 |
| qdrant | internal |
| hecate | ${HECATE_PORT:-8080}:8080 |
| solr | ${SOLR_PORT:-8983}:8983 |
| blackrabbit | ${BLACKRABBIT_PORT:-8090}:8090 |
| darkstar | ${R_PORT:-8787}:8787 |
| horizon | internal |
| orthanc | ${ORTHANC_PORT:-8042}:8042 |
| ohif-build | internal |
| docs-build | internal |
| fhir-to-cdm | ${FHIR_TO_CDM_PORT:-8091}:8091 |

<!-- /AUTO-STATS -->

## License

Parthenon Community Edition is licensed under **GNU AGPL-3.0-only** — see [LICENSE](LICENSE) and [LICENSING.md](LICENSING.md) for details.

A commercial **Enterprise Edition** is available with SSO (SAML/SCIM), multi-tenancy, FIPS crypto, signed audit retention, Kubernetes operator, and premium support via [`Acumenus-Data-Sciences/Parthenon-EE`](https://github.com/Acumenus-Data-Sciences/Parthenon-EE). Contact `licensing@acumenus.net` for commercial inquiries.

Built on the [OMOP Common Data Model](https://ohdsi.github.io/CommonDataModel/). "Parthenon", "Acumenus", and "Wellstack.ai" are trademarks of Acumenus Data Sciences, Inc. — see [TRADEMARKS.md](TRADEMARKS.md).
