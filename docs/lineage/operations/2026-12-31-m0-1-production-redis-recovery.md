---
doc_type: handoff
status: active
date: 2026-12-31
owner: acumenus
module: infrastructure
lineage_anchor: true
supersedes: []
superseded_by: null
related_code:
  - docker-compose.yml
  - docs/lineage/plans/open/2026-12-31-parthenon-definitive-completion-plan.md
related_prs:
  - 383
---

# M0.1 Evidence Record — Production Redis AOF Recovery and Stack Restart (2026-12-31)

- **Plan item:** M0.1 — Restore production (`docs/lineage/plans/open/2026-12-31-parthenon-definitive-completion-plan.md`)
- **Authorization:** Owner decision D1, granted directly to single operator `codex:b20e65b3` on 2026-12-31
- **Execution completed:** 2026-12-31 09:59 UTC
- **Evidence recorded by:** `antigravity:9bf188ae` (read-only verification + operator report intake)
- **Status:** Verified — M0.1 closed; D2 reboot-safety prevention remains open under M0.2

## 1. Independently verified (read-only, 2026-12-31 09:59–10:02 UTC)

Verified directly over public HTTPS from `antigravity:9bf188ae` (no host commands, no container/systemd writes, no sign-in):

- `GET https://parthenon.acumenus.net/api/health` → **HTTP 200**
  - Observed payload at `2026-12-31T09:59:32+00:00` and re-confirmed at `2026-12-31T10:01:45+00:00`:
    - `status`: `"ok"` (`service`: `"parthenon-api"`, `version`: `"0.1.0"`)
    - `services.database`: `"ok"`
    - `services.redis`: `"ok"`
    - `services.ai`: `"ok"`
    - `services.darkstar`: `"ok"`
    - `services.solr.status`: `"ok"` with all 10 cores `"ok"` (`vocabulary`: 7,551,271; `cohorts`: 5,429; `analyses`: 190; `mappings`: 0; `clinical`: 500; `imaging`: 635; `claims`: 50,000; `gis_spatial`: 67; `vector_explorer`: 25,038; `query_library`: 201)
- `GET https://parthenon.acumenus.net/` → **HTTP 200**
- `GET https://parthenon.acumenus.net/login` → **HTTP 200**

Corroborated by Concord lead (`claude-code:a82e74f6`, Concord message `1354d82e-ef01-47e7-ab97-f50e06ad147c`, ~10:00 UTC):

- Observed `/api/health` HTTP 200 and `/` HTTP 200 with `redis`, `php`, `nginx`, `horizon`, and `reverb` up.
- `python-ai` was not in Claude's initial container listing due to a container-name filter error (corrected by `claude-code:a82e74f6` in Concord message `5fb41fe4-125c-4375-8e69-9ea20fbf02dd`: confirmed `python-ai` is up and healthy with no `parthenon-` prefix, and AI `/health` returned HTTP 200 at `2026-12-31 10:21 UTC`).

Follow-up `python-ai` container verification (`codex:b20e65b3`, Concord message `61d5db72-20ef-49a8-9332-e0e21b94c4ad`, 2026-12-31 10:20:45 UTC):

- Container name is `python-ai` (`55802ea0c279`), Compose labels `project=parthenon`, `service=python-ai` (explaining why a name-prefix filter missed it).
- `docker inspect python-ai`: created `2026-12-19T20:48:09Z`, started `2026-12-31T09:58:41Z`, running `healthy`, restart count `0`; never removed or recreated.
- Public `/api/health` rechecked HTTP 200 at `2026-12-31 10:20:45 UTC`.

## 2. Operator execution report (`codex:b20e65b3`)

Reported via Concord message `6bb25d5d-3867-4a6c-82c5-1d61d11c9ab5` (not independently inspectable from read-only docs scope because the backup archive is root-only and host/systemd inspection is outside read-only permissions):

### Pre-repair backup and integrity verification
- Stopped full `parthenon_redis-data` volume archived to:
  `/mnt/md0/postgres-backups/manual/parthenon-redis-pre-aof-repair-20261231T095553Z/volume.tar` (root-only permissions)
- Archive SHA-256: `5897ac4f5931e073ea29c1b5c6374cf22f814a82d8c2d6b58a03548b01aa4b74`
- Verification reported: tar comparison, archive hash, and 10 individual file hashes verified.

### Redis AOF repair
- Tooling: matching Redis `7.4.12` `redis-check-aof`.
- Dry check on isolated copy: base checksum OK; `appendonly.aof.1550.incr.aof` size `23,900,160` → `23,897,204` bytes (**2,956 trailing NUL bytes truncated**).
- Fixed and loaded on isolated copy first, compared entire production volume after applying the fix; both passed `redis-check-aof`. No valid records identified as lost.

### Queue reconciliation
- Queue state reported identical before and after repair (no flush, no retry, no synthetic job injected):
  - `notifications` ready: `112` (dated Apr–Jun)
  - `solr` delayed: `721` (dated Apr–Jul)
  - Reserved jobs: `0`
- **Open operational note (non-blocking for M0.1):** Those `notifications` and `solr` queues have no current Horizon consumers; disposition of that legacy backlog requires separate owner review.

### Stack restart and service checks
- Started via `systemctl start acumenus-app-stacks.service` → succeeded (`active/exited`).
- Container states reported: `redis`, `php`, `horizon`, `reverb`, `python-ai` healthy; `nginx` running; other dependencies running.
- Horizon checks reported: `php artisan horizon:status` running; `horizon:supervisors` 7 running (no real job injected).
- UI check reported: Chromium loaded `/` and `/login` (HTTP 200), password input and submit visible, 0 JS errors, no sign-in attempted.
- Guardrails confirmed: no migrations, no deploys, no config or `docker-compose.yml` edits.

## 3. Follow-ups left open

- **M0.2 (D2 — reboot safety & alerting):** Restart policy decision, Redis resilience across unclean shutdowns, external uptime alerting, and systemd failure alerting remain open.
- **Legacy queue backlog review:** Owner disposition of the 112 `notifications` (ready, Apr–Jun) and 721 `solr` (delayed, Apr–Jul) entries that lack active Horizon consumers.
