<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL only. Each old key still covers its original population of
 * null-run rows. No backfill can infer a scientific run from a timestamp.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createRuns();
        $this->createItems();
        $this->scopeGates();
        $this->scopeResults();
        $this->protectEvidence();
    }

    private function createRuns(): void
    {
        // Composite FKs check that a version belongs to the session AND study.
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX study_run_session_owner ON study_design_sessions (id, study_id);
            CREATE UNIQUE INDEX study_run_version_owner ON study_design_versions (id, session_id);

            CREATE TABLE study_runs (
                id uuid PRIMARY KEY,
                study_id bigint NOT NULL REFERENCES studies ON DELETE RESTRICT,
                study_design_session_id bigint NOT NULL,
                study_design_version_id bigint NOT NULL,
                actor_id bigint NOT NULL REFERENCES users ON DELETE RESTRICT,
                idempotency_key varchar(128) NOT NULL CHECK (btrim(idempotency_key) <> ''),
                input_digest varchar(64) NOT NULL CHECK (input_digest ~ '^[0-9a-f]{64}$'),
                execution_contract_sha256 varchar(64) NOT NULL CHECK (execution_contract_sha256 ~ '^[0-9a-f]{64}$'),
                manifest_json jsonb NOT NULL CHECK (jsonb_typeof(manifest_json) = 'object'),
                state varchar(32) NOT NULL,
                stage varchar(32) NOT NULL,
                revision integer NOT NULL DEFAULT 1 CHECK (revision > 0),
                evidence_snapshot_json jsonb,
                started_at timestamptz, finished_at timestamptz,
                created_at timestamptz, updated_at timestamptz,
                FOREIGN KEY (study_design_session_id, study_id)
                    REFERENCES study_design_sessions (id, study_id) ON DELETE RESTRICT,
                FOREIGN KEY (study_design_version_id, study_design_session_id)
                    REFERENCES study_design_versions (id, session_id) ON DELETE RESTRICT,
                UNIQUE (study_id, actor_id, idempotency_key),
                UNIQUE (id, study_id),
                UNIQUE (id, study_id, study_design_version_id)
            );
            SQL);
    }

    private function createItems(): void
    {
        // These unique indexes add no restrictions on existing records (id is
        // already the PK). They let a reservation pin its actual owner/source.
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX study_run_site_owner ON study_sites (id, study_id);
            CREATE UNIQUE INDEX study_run_site_source ON study_sites (id, study_id, source_id);
            CREATE UNIQUE INDEX study_run_release_source ON source_releases (id, source_id);
            CREATE UNIQUE INDEX study_run_generation_source ON cohort_generations (id, source_id);
            CREATE UNIQUE INDEX study_run_analysis_owner ON study_analyses (id, study_id, analysis_type, analysis_id);
            CREATE UNIQUE INDEX study_run_local_owner ON analysis_executions (id, source_id, analysis_type, analysis_id);
            CREATE UNIQUE INDEX study_run_submission_owner ON study_executions (id, study_id, study_analysis_id, site_id);

            CREATE TABLE study_run_items (
                id bigserial PRIMARY KEY,
                study_run_id uuid NOT NULL,
                study_id bigint NOT NULL,
                stage varchar(32) NOT NULL,
                item_key varchar(255) NOT NULL CHECK (btrim(item_key) <> ''),
                scope varchar(12) NOT NULL CHECK (scope IN ('local', 'site', 'pooled')),
                site_id bigint,
                source_id bigint REFERENCES sources ON DELETE RESTRICT,
                source_release_id bigint,
                study_analysis_id bigint,
                analysis_type varchar(255),
                analysis_id bigint,
                input_digest varchar(64) NOT NULL CHECK (input_digest ~ '^[0-9a-f]{64}$'),
                expected_input_json jsonb NOT NULL CHECK (jsonb_typeof(expected_input_json) = 'object'),
                state varchar(32) NOT NULL,
                revision integer NOT NULL DEFAULT 1 CHECK (revision > 0),
                cohort_generation_id bigint UNIQUE,
                -- dqd_results.run_id names a set of checks, not a unique parent row.
                dqd_run_id uuid UNIQUE,
                analysis_execution_id bigint UNIQUE,
                study_execution_id bigint UNIQUE,
                result_digest varchar(64) CHECK (result_digest ~ '^[0-9a-f]{64}$'),
                result_manifest_json jsonb,
                started_at timestamptz, finished_at timestamptz,
                created_at timestamptz, updated_at timestamptz,
                CHECK ((scope = 'site') = (site_id IS NOT NULL)),
                CHECK (source_id IS NOT NULL OR (site_id IS NULL AND source_release_id IS NULL
                       AND cohort_generation_id IS NULL AND dqd_run_id IS NULL AND analysis_execution_id IS NULL)),
                CHECK (num_nonnulls(study_analysis_id, analysis_type, analysis_id) IN (0, 3)),
                CHECK (analysis_execution_id IS NULL OR study_analysis_id IS NOT NULL),
                CHECK (study_execution_id IS NULL OR (study_analysis_id IS NOT NULL AND site_id IS NOT NULL)),
                FOREIGN KEY (study_run_id, study_id) REFERENCES study_runs (id, study_id) ON DELETE RESTRICT,
                FOREIGN KEY (site_id, study_id, source_id) REFERENCES study_sites (id, study_id, source_id) ON DELETE RESTRICT,
                FOREIGN KEY (source_release_id, source_id) REFERENCES source_releases (id, source_id) ON DELETE RESTRICT,
                FOREIGN KEY (cohort_generation_id, source_id) REFERENCES cohort_generations (id, source_id) ON DELETE RESTRICT,
                FOREIGN KEY (study_analysis_id, study_id, analysis_type, analysis_id)
                    REFERENCES study_analyses (id, study_id, analysis_type, analysis_id) ON DELETE RESTRICT,
                FOREIGN KEY (analysis_execution_id, source_id, analysis_type, analysis_id)
                    REFERENCES analysis_executions (id, source_id, analysis_type, analysis_id) ON DELETE RESTRICT,
                FOREIGN KEY (study_execution_id, study_id, study_analysis_id, site_id)
                    REFERENCES study_executions (id, study_id, study_analysis_id, site_id) ON DELETE RESTRICT,
                UNIQUE (id, study_run_id, scope, study_analysis_id),
                UNIQUE (id, site_id),
                UNIQUE (id, analysis_execution_id),
                UNIQUE (id, study_execution_id)
            );

            CREATE UNIQUE INDEX study_run_items_site_key
                ON study_run_items (study_run_id, stage, scope, site_id, item_key) WHERE site_id IS NOT NULL;
            CREATE UNIQUE INDEX study_run_items_non_site_key
                ON study_run_items (study_run_id, stage, scope, item_key) WHERE site_id IS NULL;
            SQL);
    }

    private function scopeGates(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE study_gates
                ADD COLUMN study_run_id uuid,
                ADD COLUMN scope varchar(12),
                ADD COLUMN site_id bigint,
                ADD COLUMN revision integer,
                ADD COLUMN evidence_json jsonb,
                ADD CONSTRAINT study_gates_run_shape CHECK (
                    (study_run_id IS NULL AND scope IS NULL AND site_id IS NULL AND revision IS NULL AND evidence_json IS NULL)
                    OR (study_run_id IS NOT NULL AND scope IS NOT NULL AND scope IN ('local', 'site', 'pooled')
                        AND (scope = 'site') = (site_id IS NOT NULL) AND revision IS NOT NULL AND revision > 0)
                ),
                ADD FOREIGN KEY (study_run_id, study_id) REFERENCES study_runs (id, study_id) ON DELETE RESTRICT,
                ADD FOREIGN KEY (site_id, study_id) REFERENCES study_sites (id, study_id) ON DELETE RESTRICT,
                DROP CONSTRAINT study_gates_study_id_stage_gate_key_unique;

            CREATE UNIQUE INDEX study_gates_study_id_stage_gate_key_unique
                ON study_gates (study_id, stage, gate_key) WHERE study_run_id IS NULL;
            CREATE UNIQUE INDEX study_gates_run_site_key
                ON study_gates (study_id, study_run_id, scope, site_id, stage, gate_key, revision)
                WHERE study_run_id IS NOT NULL AND site_id IS NOT NULL;
            CREATE UNIQUE INDEX study_gates_run_non_site_key
                ON study_gates (study_id, study_run_id, scope, stage, gate_key, revision)
                WHERE study_run_id IS NOT NULL AND site_id IS NULL;
            SQL);
    }

    private function scopeResults(): void
    {
        // MATCH SIMPLE skips an FK with a null component. The shape check
        // requires the applicable IDs for each run while leaving history alone.
        DB::unprepared(<<<'SQL'
            ALTER TABLE study_results
                ADD COLUMN study_run_id uuid,
                ADD COLUMN study_run_item_id bigint,
                ADD COLUMN scope varchar(12),
                ADD COLUMN revision integer,
                ADD COLUMN contrast_key varchar(128),
                ADD COLUMN outcome_key varchar(128),
                ADD COLUMN result_digest varchar(64),
                ADD CONSTRAINT study_results_run_shape CHECK (
                    (study_run_id IS NULL AND study_run_item_id IS NULL AND scope IS NULL AND revision IS NULL
                        AND contrast_key IS NULL AND outcome_key IS NULL AND result_digest IS NULL)
                    OR (study_run_id IS NOT NULL AND study_run_item_id IS NOT NULL AND study_design_version_id IS NOT NULL
                        AND scope IS NOT NULL AND revision IS NOT NULL AND revision > 0
                        AND result_digest IS NOT NULL AND result_digest ~ '^[0-9a-f]{64}$'
                        AND (contrast_key IS NULL OR contrast_key ~ '^[A-Za-z][A-Za-z0-9_-]*$')
                        AND (outcome_key IS NULL OR (contrast_key IS NOT NULL AND outcome_key ~ '^[A-Za-z][A-Za-z0-9_-]*$'))
                        AND ((scope = 'site' AND site_id IS NOT NULL AND execution_id IS NOT NULL)
                          OR (scope = 'local' AND site_id IS NULL AND execution_id IS NULL AND analysis_execution_id IS NOT NULL)
                          OR (scope = 'pooled' AND site_id IS NULL AND execution_id IS NULL)))
                ),
                ADD FOREIGN KEY (study_run_id, study_id, study_design_version_id)
                    REFERENCES study_runs (id, study_id, study_design_version_id) ON DELETE RESTRICT,
                ADD FOREIGN KEY (study_run_item_id, study_run_id, scope, study_analysis_id)
                    REFERENCES study_run_items (id, study_run_id, scope, study_analysis_id) ON DELETE RESTRICT,
                ADD FOREIGN KEY (study_run_item_id, site_id)
                    REFERENCES study_run_items (id, site_id) ON DELETE RESTRICT,
                ADD FOREIGN KEY (study_run_item_id, execution_id)
                    REFERENCES study_run_items (id, study_execution_id) ON DELETE RESTRICT,
                ADD FOREIGN KEY (study_run_item_id, analysis_execution_id)
                    REFERENCES study_run_items (id, analysis_execution_id) ON DELETE RESTRICT;

            DROP INDEX study_results_projection_unique;
            CREATE UNIQUE INDEX study_results_projection_unique
                ON study_results (study_id, study_analysis_id, result_type)
                WHERE study_run_id IS NULL AND site_id IS NULL;
            SQL);

        // A hypothesis has one result per revision even across different items.
        // Outputs without an outcome use the reserved item as their identity.
        foreach (['site' => 'site_id IS NOT NULL', 'non_site' => 'site_id IS NULL'] as $kind => $predicate) {
            $site = $kind === 'site' ? 'site_id,' : '';
            DB::statement(<<<SQL
                CREATE UNIQUE INDEX study_results_run_{$kind}_key
                    ON study_results (study_id, study_run_id, scope, {$site} study_analysis_id,
                        COALESCE(contrast_key, ''), COALESCE(outcome_key, ''),
                        (CASE WHEN outcome_key IS NULL THEN study_run_item_id ELSE 0 END), result_type, revision)
                    WHERE study_run_id IS NOT NULL AND {$predicate}
                SQL);
        }
    }

    private function protectEvidence(): void
    {
        // RESTRICT guards parents. It cannot guard deletion of a leaf row,
        // including a cascade from an older FK, or an in-place decision edit.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION retain_study_run_evidence() RETURNS trigger LANGUAGE plpgsql AS $body$
            BEGIN
                RAISE EXCEPTION 'Retained study evidence in % cannot be removed or replaced', TG_TABLE_NAME
                    USING ERRCODE = '23514';
            END
            $body$;

            CREATE TRIGGER retain_study_runs BEFORE DELETE OR UPDATE OF
                id, study_id, study_design_session_id, study_design_version_id, actor_id,
                idempotency_key, input_digest, execution_contract_sha256, manifest_json
                ON study_runs FOR EACH ROW EXECUTE FUNCTION retain_study_run_evidence();
            CREATE TRIGGER retain_study_snapshot BEFORE UPDATE OF evidence_snapshot_json ON study_runs
                FOR EACH ROW WHEN (OLD.evidence_snapshot_json IS NOT NULL) EXECUTE FUNCTION retain_study_run_evidence();
            CREATE TRIGGER retain_study_run_items BEFORE DELETE OR UPDATE OF
                id, study_run_id, study_id, stage, item_key, scope, site_id, source_id, source_release_id,
                study_analysis_id, analysis_type, analysis_id, input_digest, expected_input_json
                ON study_run_items FOR EACH ROW EXECUTE FUNCTION retain_study_run_evidence();
            -- Items exist before dispatch. Each typed reservation and output
            -- may be filled once, never released for a different run to claim.
            CREATE TRIGGER retain_study_reservations BEFORE UPDATE ON study_run_items
                FOR EACH ROW WHEN (
                    (OLD.cohort_generation_id IS NOT NULL AND NEW.cohort_generation_id IS DISTINCT FROM OLD.cohort_generation_id)
                    OR (OLD.dqd_run_id IS NOT NULL AND NEW.dqd_run_id IS DISTINCT FROM OLD.dqd_run_id)
                    OR (OLD.analysis_execution_id IS NOT NULL AND NEW.analysis_execution_id IS DISTINCT FROM OLD.analysis_execution_id)
                    OR (OLD.study_execution_id IS NOT NULL AND NEW.study_execution_id IS DISTINCT FROM OLD.study_execution_id)
                    OR (OLD.result_digest IS NOT NULL AND NEW.result_digest IS DISTINCT FROM OLD.result_digest)
                    OR (OLD.result_manifest_json IS NOT NULL AND NEW.result_manifest_json IS DISTINCT FROM OLD.result_manifest_json)
                ) EXECUTE FUNCTION retain_study_run_evidence();
            CREATE TRIGGER retain_study_gate_revision BEFORE UPDATE OR DELETE ON study_gates
                FOR EACH ROW WHEN (OLD.study_run_id IS NOT NULL) EXECUTE FUNCTION retain_study_run_evidence();
            CREATE TRIGGER retain_study_result_revision BEFORE UPDATE OR DELETE ON study_results
                FOR EACH ROW WHEN (OLD.study_run_id IS NOT NULL) EXECUTE FUNCTION retain_study_run_evidence();
            SQL);
    }

    public function down(): void
    {
        // PostgreSQL runs this migration transactionally. Exclude a first run
        // racing the empty-schema check. An installed ledger is never erased.
        DB::statement('LOCK TABLE study_runs IN ACCESS EXCLUSIVE MODE');
        if (DB::table('study_runs')->exists()) {
            throw new LogicException('Study run evidence exists. Disable new starts and preserve the ledger.');
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER retain_study_result_revision ON study_results;
            DROP TRIGGER retain_study_gate_revision ON study_gates;

            DROP INDEX study_results_projection_unique;
            ALTER TABLE study_results
                DROP COLUMN study_run_id, DROP COLUMN study_run_item_id, DROP COLUMN scope, DROP COLUMN revision,
                DROP COLUMN contrast_key, DROP COLUMN outcome_key, DROP COLUMN result_digest;
            CREATE UNIQUE INDEX study_results_projection_unique
                ON study_results (study_id, study_analysis_id, result_type) WHERE site_id IS NULL;

            DROP INDEX study_gates_study_id_stage_gate_key_unique;
            ALTER TABLE study_gates
                DROP COLUMN study_run_id, DROP COLUMN scope, DROP COLUMN site_id, DROP COLUMN revision, DROP COLUMN evidence_json,
                ADD CONSTRAINT study_gates_study_id_stage_gate_key_unique UNIQUE (study_id, stage, gate_key);

            DROP TABLE study_run_items;
            DROP TABLE study_runs;
            DROP FUNCTION retain_study_run_evidence();
            DROP INDEX study_run_submission_owner, study_run_local_owner, study_run_analysis_owner,
                study_run_generation_source, study_run_release_source, study_run_site_source,
                study_run_site_owner, study_run_version_owner, study_run_session_owner;
            SQL);
    }
};
