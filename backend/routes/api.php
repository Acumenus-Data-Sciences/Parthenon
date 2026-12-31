<?php

use App\Http\Controllers\Api\V1\AbbyAgentController;
use App\Http\Controllers\Api\V1\AbbyAiController;
use App\Http\Controllers\Api\V1\AbbyConversationController;
use App\Http\Controllers\Api\V1\AbbyProfileController;
use App\Http\Controllers\Api\V1\AchillesController;
use App\Http\Controllers\Api\V1\Admin\AbbyProviderPolicyController;
use App\Http\Controllers\Api\V1\Admin\AgentSettingsController;
use App\Http\Controllers\Api\V1\Admin\AiProviderController;
use App\Http\Controllers\Api\V1\Admin\AppSettingsController;
use App\Http\Controllers\Api\V1\Admin\AtlasMigrationController;
use App\Http\Controllers\Api\V1\Admin\AuthProviderController;
use App\Http\Controllers\Api\V1\Admin\ChromaStudioController;
use App\Http\Controllers\Api\V1\Admin\FhirConnectionController;
use App\Http\Controllers\Api\V1\Admin\LibraryController;
use App\Http\Controllers\Api\V1\Admin\LiveKitConfigController;
use App\Http\Controllers\Api\V1\Admin\PacsConnectionController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\SolrAdminController;
use App\Http\Controllers\Api\V1\Admin\SystemHealthController;
use App\Http\Controllers\Api\V1\Admin\UserAuditController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\VocabularyController as AdminVocabularyController;
use App\Http\Controllers\Api\V1\Admin\WebApiRegistryController;
use App\Http\Controllers\Api\V1\AnalysisStatsController;
use App\Http\Controllers\Api\V1\ArachneController;
use App\Http\Controllers\Api\V1\AresController;
use App\Http\Controllers\Api\V1\AriadneController;
use App\Http\Controllers\Api\V1\Auth\OidcController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CareBundleController;
use App\Http\Controllers\Api\V1\CareGapController;
use App\Http\Controllers\Api\V1\CharacterizationController;
use App\Http\Controllers\Api\V1\CirceController;
use App\Http\Controllers\Api\V1\ClaimsSearchController;
use App\Http\Controllers\Api\V1\ClinicalCoherenceController;
use App\Http\Controllers\Api\V1\CohortAuthoringArtifactController;
use App\Http\Controllers\Api\V1\CohortDefinitionController;
use App\Http\Controllers\Api\V1\CohortDiagnosticsController;
use App\Http\Controllers\Api\V1\CohortPrsController;
use App\Http\Controllers\Api\V1\Commons\ActivityController;
use App\Http\Controllers\Api\V1\Commons\AnnouncementController;
use App\Http\Controllers\Api\V1\Commons\AttachmentController;
use App\Http\Controllers\Api\V1\Commons\CallController;
use App\Http\Controllers\Api\V1\Commons\ChannelController;
use App\Http\Controllers\Api\V1\Commons\DirectMessageController;
use App\Http\Controllers\Api\V1\Commons\MemberController;
use App\Http\Controllers\Api\V1\Commons\MessageController;
use App\Http\Controllers\Api\V1\Commons\NotificationController;
use App\Http\Controllers\Api\V1\Commons\ObjectReferenceController;
use App\Http\Controllers\Api\V1\Commons\PinController;
use App\Http\Controllers\Api\V1\Commons\ReactionController;
use App\Http\Controllers\Api\V1\Commons\ReviewRequestController;
use App\Http\Controllers\Api\V1\Commons\WikiController;
use App\Http\Controllers\Api\V1\ConceptExplorerController;
use App\Http\Controllers\Api\V1\ConceptSetController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DataInterrogationController;
use App\Http\Controllers\Api\V1\DataQualityController;
use App\Http\Controllers\Api\V1\EstimationController;
use App\Http\Controllers\Api\V1\EtlFieldMappingController;
use App\Http\Controllers\Api\V1\EtlProjectController;
use App\Http\Controllers\Api\V1\EvidencePinController;
use App\Http\Controllers\Api\V1\EvidenceSynthesisController;
use App\Http\Controllers\Api\V1\FhirJwksController;
use App\Http\Controllers\Api\V1\FhirToCdmController;
use App\Http\Controllers\Api\V1\FinnGen\AnalysisModuleController;
use App\Http\Controllers\Api\V1\FinnGen\ArtifactController;
use App\Http\Controllers\Api\V1\FinnGen\CodeExplorerController;
use App\Http\Controllers\Api\V1\FinnGen\EndpointBrowserController;
use App\Http\Controllers\Api\V1\FinnGen\GwasManhattanController;
use App\Http\Controllers\Api\V1\FinnGen\GwasTopVariantsController;
use App\Http\Controllers\Api\V1\FinnGen\RunController;
use App\Http\Controllers\Api\V1\FinnGen\SyncReadController;
use App\Http\Controllers\Api\V1\FinnGen\WorkbenchSessionController;
use App\Http\Controllers\Api\V1\GencodeController;
use App\Http\Controllers\Api\V1\GenomicEvidenceController;
use App\Http\Controllers\Api\V1\GenomicsController;
use App\Http\Controllers\Api\V1\GisAirQualityController;
use App\Http\Controllers\Api\V1\GisCohortGeographyController;
use App\Http\Controllers\Api\V1\GisComorbidityController;
use App\Http\Controllers\Api\V1\GisController;
use App\Http\Controllers\Api\V1\GisEtlController;
use App\Http\Controllers\Api\V1\GisGeographyController;
use App\Http\Controllers\Api\V1\GisHospitalController;
use App\Http\Controllers\Api\V1\GisImportController;
use App\Http\Controllers\Api\V1\GisRuccController;
use App\Http\Controllers\Api\V1\GisSviController;
use App\Http\Controllers\Api\V1\GlobalSearchController;
use App\Http\Controllers\Api\V1\HadesCapabilityController;
use App\Http\Controllers\Api\V1\HarmoniaReviewController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\HecateController;
use App\Http\Controllers\Api\V1\HelpController;
use App\Http\Controllers\Api\V1\HeorController;
use App\Http\Controllers\Api\V1\ImagingController;
use App\Http\Controllers\Api\V1\ImagingTimelineController;
use App\Http\Controllers\Api\V1\IncidenceRateController;
use App\Http\Controllers\Api\V1\IngestionController;
use App\Http\Controllers\Api\V1\IngestionProjectController;
use App\Http\Controllers\Api\V1\InvestigationController;
use App\Http\Controllers\Api\V1\InvestigationExportController;
use App\Http\Controllers\Api\V1\JobController;
use App\Http\Controllers\Api\V1\JupyterController;
use App\Http\Controllers\Api\V1\Library\CleanupSuggestionsController;
use App\Http\Controllers\Api\V1\Library\LifecycleController;
use App\Http\Controllers\Api\V1\ManagedShinyLaunchController;
use App\Http\Controllers\Api\V1\MappingReviewController;
use App\Http\Controllers\Api\V1\MorpheusDashboardController;
use App\Http\Controllers\Api\V1\MorpheusDatasetController;
use App\Http\Controllers\Api\V1\MorpheusPatientController;
use App\Http\Controllers\Api\V1\NegativeControlController;
use App\Http\Controllers\Api\V1\NetworkAnalysisController;
use App\Http\Controllers\Api\V1\NetworkAresController;
use App\Http\Controllers\Api\V1\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\OnboardingController;
use App\Http\Controllers\Api\V1\PathwayController;
use App\Http\Controllers\Api\V1\PatientProfileController;
use App\Http\Controllers\Api\V1\PatientSimilarityController;
use App\Http\Controllers\Api\V1\PgsCatalogController;
use App\Http\Controllers\Api\V1\PhenotypeLibraryController;
use App\Http\Controllers\Api\V1\PhenotypeValidationController;
use App\Http\Controllers\Api\V1\PopulationCharacterizationController;
use App\Http\Controllers\Api\V1\PopulationRiskScoreController;
use App\Http\Controllers\Api\V1\PoseidonController;
use App\Http\Controllers\Api\V1\PredictionController;
use App\Http\Controllers\Api\V1\PublicationController;
use App\Http\Controllers\Api\V1\PublicSurveyController;
use App\Http\Controllers\Api\V1\PublishAgentController;
use App\Http\Controllers\Api\V1\QueryLibraryController;
use App\Http\Controllers\Api\V1\RadiogenomicsController;
use App\Http\Controllers\Api\V1\RiskScoreAnalysisController;
use App\Http\Controllers\Api\V1\SccsController;
use App\Http\Controllers\Api\V1\SelfControlledCohortController;
use App\Http\Controllers\Api\V1\SourceController;
use App\Http\Controllers\Api\V1\SourceProfilerController;
use App\Http\Controllers\Api\V1\StrategusController;
use App\Http\Controllers\Api\V1\StudyActivityController;
use App\Http\Controllers\Api\V1\StudyAgentController;
use App\Http\Controllers\Api\V1\StudyArtifactController;
use App\Http\Controllers\Api\V1\StudyCohortController;
use App\Http\Controllers\Api\V1\StudyController;
use App\Http\Controllers\Api\V1\StudyDesignAgentController;
use App\Http\Controllers\Api\V1\StudyDesignController;
use App\Http\Controllers\Api\V1\StudyGateController;
use App\Http\Controllers\Api\V1\StudyManuscriptController;
use App\Http\Controllers\Api\V1\StudyMilestoneController;
use App\Http\Controllers\Api\V1\StudyOrchestratorController;
use App\Http\Controllers\Api\V1\StudyPackageController;
use App\Http\Controllers\Api\V1\StudyResultController;
use App\Http\Controllers\Api\V1\StudyRunGateController;
use App\Http\Controllers\Api\V1\StudySiteController;
use App\Http\Controllers\Api\V1\StudyStatsController;
use App\Http\Controllers\Api\V1\StudySynthesisController;
use App\Http\Controllers\Api\V1\StudyTeamController;
use App\Http\Controllers\Api\V1\SurveyCampaignController;
use App\Http\Controllers\Api\V1\SurveyConductController;
use App\Http\Controllers\Api\V1\SurveyHonestBrokerController;
use App\Http\Controllers\Api\V1\SurveyInstrumentController;
use App\Http\Controllers\Api\V1\SyntheaController;
use App\Http\Controllers\Api\V1\System\FeatureFlagsController;
use App\Http\Controllers\Api\V1\TemplatesController;
use App\Http\Controllers\Api\V1\TextToSqlController;
use App\Http\Controllers\Api\V1\UserNoticeController;
use App\Http\Controllers\Api\V1\UserProfileController;
use App\Http\Controllers\Api\V1\VocabularyController;
use App\Http\Controllers\Api\V1\VsacController;
use App\Http\Controllers\Api\V1\WhiteRabbitController;
use App\Http\Controllers\Api\V1\WikiController as AiWikiController;
use App\Http\Requests\Library\BulkArchiveRequest;
use App\Services\GIS\SpatialStatsProxy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

// Public health check. routes/api.php is mounted under the "/api" prefix, so
// this is GET /api/health (the canonical endpoint).
Route::get('/health', [HealthController::class, 'index']);
// Backward-compatible alias → GET /api/v1/health. Consumers that assume the
// /api/v1 prefix (the installer readiness probe, external uptime monitors,
// already-shipped installer binaries, legacy WebAPI redirects) get the same
// payload instead of a 404. Direct route, NOT a redirect: probes check for 200.
Route::get('/v1/health', [HealthController::class, 'index']);

// Public, non-PHI JWKS for SMART Backend Services key discovery. Analogous to
// /health: no auth:sanctum. It serves ONLY RSA public keys (the JWKS derived
// from active FHIR connections' signing keys) so EHRs can verify our signed
// client-assertion JWTs. Resolves to GET /api/fhir/jwks.json.
Route::get('/fhir/jwks.json', [FhirJwksController::class, 'index']);

// Broadcasting auth — registered under Sanctum so SPA bearer tokens work.
// Must use /api/broadcasting/auth path; Echo is configured to match.
Route::post('/broadcasting/auth', function (Request $request) {
    return Broadcast::auth($request);
})->middleware('auth:sanctum');

// API v1
Route::prefix('v1')->group(function () {
    Route::post('/shiny/launch-context', [ManagedShinyLaunchController::class, 'resolve'])
        ->middleware('throttle:shiny-launch-context');

    // Auth (public)
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,15');
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,15');

    // Provider discovery for the login page (always reachable; reports flag state).
    Route::get('/auth/providers', [OidcController::class, 'providers']);

    // Authentik OIDC (public; each endpoint returns 404 when services.oidc.enabled=false).
    Route::get('/auth/oidc/redirect', [OidcController::class, 'redirect'])
        ->middleware('throttle:20,1');
    Route::get('/auth/oidc/callback', [OidcController::class, 'callback'])
        ->middleware('throttle:20,1');
    Route::post('/auth/oidc/exchange', [OidcController::class, 'exchange'])
        ->middleware('throttle:20,1');

    // §9.2 — Public shared cohort link (no auth required)
    Route::get('/cohort-definitions/shared/{token}', [CohortDefinitionController::class, 'showShared']);

    // Plan 02-06 — Deployment-level feature flags (public; describes capability presence only).
    Route::get('/system/feature-flags', [FeatureFlagsController::class, 'index']);

    // Poseidon webhook (Dagster → Laravel, secret-authenticated, no Sanctum)
    Route::post('/poseidon/webhooks/run-status', [PoseidonController::class, 'webhook'])
        ->middleware('throttle:60,1');

    // Protected routes
    Route::middleware(['auth:sanctum', 'locale.resolve', 'source.resolve'])->group(function () {
        Route::get('/auth/user', [AuthController::class, 'user']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/change-password', [AuthController::class, 'changePassword']);

        // Dashboard (unified stats — single call replaces 3+N frontend requests)
        Route::get('/dashboard/stats', [DashboardController::class, 'stats']);

        // Jobs
        Route::get('/jobs', [JobController::class, 'index'])->middleware('permission:jobs.view');
        Route::get('/jobs/{jobId}', [JobController::class, 'show'])->middleware('permission:jobs.view')->whereNumber('jobId');
        Route::post('/jobs/{jobId}/retry', [JobController::class, 'retry'])->middleware('permission:jobs.cancel')->whereNumber('jobId');
        Route::post('/jobs/{jobId}/cancel', [JobController::class, 'cancel'])->middleware('permission:jobs.cancel')->whereNumber('jobId');

        // Global search (across Solr cores: vocabulary, cohorts, studies)
        Route::get('/search', [GlobalSearchController::class, 'search']);

        // Claims search (Solr-powered)
        Route::get('/claims/search', [ClaimsSearchController::class, 'search'])->middleware('permission:profiles.view');

        // Achilles analysis search (across all sources, Solr-powered)
        Route::get('/analyses/search', [AchillesController::class, 'searchAnalyses'])->middleware('permission:analyses.view');

        // Sources — custom routes BEFORE apiResource to avoid route shadowing
        Route::post('sources/import-webapi', [SourceController::class, 'importWebApi'])->middleware('permission:sources.create');
        Route::post('sources/test-connection', [SourceController::class, 'testConnection'])->middleware('permission:sources.create');
        Route::put('sources/{source}/set-default', [SourceController::class, 'setDefault'])->middleware('permission:sources.edit');
        Route::delete('sources/default', [SourceController::class, 'clearDefault'])->middleware('permission:sources.edit');
        Route::apiResource('sources', SourceController::class)
            ->only(['index', 'show'])
            ->middleware('permission:sources.view');
        Route::apiResource('sources', SourceController::class)
            ->only(['store'])
            ->middleware('permission:sources.create');
        Route::apiResource('sources', SourceController::class)
            ->only(['update'])
            ->middleware('permission:sources.edit');
        Route::apiResource('sources', SourceController::class)
            ->only(['destroy'])
            ->middleware('permission:sources.delete');

        // Vocabulary
        Route::get('/vocabulary/search', [VocabularyController::class, 'search'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/suggest', [VocabularyController::class, 'suggest'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/concepts/{id}', [VocabularyController::class, 'show'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/concepts/{id}/relationships', [VocabularyController::class, 'relationships'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/concepts/{id}/ancestors', [VocabularyController::class, 'ancestors'])->middleware('permission:vocabulary.view');
        Route::post('/vocabulary/semantic-search', [VocabularyController::class, 'semanticSearch'])->middleware('permission:vocabulary.view');

        // Ingestion
        Route::post('/ingestion/upload', [IngestionController::class, 'upload'])
            ->middleware('permission:ingestion.upload');
        Route::get('/ingestion/jobs', [IngestionController::class, 'index'])
            ->middleware('permission:ingestion.view');
        Route::get('/ingestion/jobs/{ingestionJob}', [IngestionController::class, 'show'])
            ->middleware('permission:ingestion.view');
        Route::get('/ingestion/jobs/{ingestionJob}/profile', [IngestionController::class, 'profile'])
            ->middleware('permission:ingestion.view');
        Route::delete('/ingestion/jobs/{ingestionJob}', [IngestionController::class, 'destroy'])
            ->middleware('permission:ingestion.delete');
        Route::post('/ingestion/jobs/{ingestionJob}/retry', [IngestionController::class, 'retry'])
            ->middleware('permission:ingestion.run');

        // Mapping Review
        Route::get('/ingestion/mappings/search', [MappingReviewController::class, 'search'])
            ->middleware('permission:ingestion.view');
        Route::get('/ingestion/jobs/{ingestionJob}/mappings', [MappingReviewController::class, 'index'])
            ->middleware('permission:ingestion.view');
        Route::get('/ingestion/jobs/{ingestionJob}/mappings/stats', [MappingReviewController::class, 'stats'])
            ->middleware('permission:ingestion.view');
        Route::post('/ingestion/jobs/{ingestionJob}/mappings/{conceptMapping}/review', [MappingReviewController::class, 'review'])
            ->middleware('permission:ingestion.run');
        Route::post('/ingestion/jobs/{ingestionJob}/mappings/batch-review', [MappingReviewController::class, 'batchReview'])
            ->middleware('permission:ingestion.run');
        Route::get('/ingestion/jobs/{ingestionJob}/mappings/{conceptMapping}/candidates', [MappingReviewController::class, 'candidates'])
            ->middleware('permission:ingestion.view');

        // Phase 3 Plan 7 (T-024B) — Harmonia concept-mapping reviewer queue.
        // Reads the corpus-wide app.parthenon_mapping_review_queue populated
        // by Plan 6 (T-024A); approve writes to app.parthenon_concept_map.
        // Distinct from the legacy ingestion-job-scoped MappingReviewController
        // routes above.
        Route::prefix('mapping-review')->group(function (): void {
            Route::get('/queue', [HarmoniaReviewController::class, 'index'])
                ->middleware('permission:mapping.review');
            Route::get('/queue/stats', [HarmoniaReviewController::class, 'stats'])
                ->middleware('permission:mapping.review');
            Route::get('/queue/{queueId}', [HarmoniaReviewController::class, 'show'])
                ->whereNumber('queueId')
                ->middleware('permission:mapping.review');
            Route::post('/queue/{queueId}/approve', [HarmoniaReviewController::class, 'approve'])
                ->whereNumber('queueId')
                ->middleware('permission:mapping.approve');
            Route::post('/queue/{queueId}/reject', [HarmoniaReviewController::class, 'reject'])
                ->whereNumber('queueId')
                ->middleware('permission:mapping.approve');
            Route::post('/queue/{queueId}/escalate', [HarmoniaReviewController::class, 'escalate'])
                ->whereNumber('queueId')
                ->middleware('permission:mapping.approve');
        });

        // Schema Mapping
        Route::post('/ingestion/jobs/{ingestionJob}/schema-mapping/suggest', [IngestionController::class, 'suggestSchemaMapping'])
            ->middleware('permission:ingestion.run');
        Route::get('/ingestion/jobs/{ingestionJob}/schema-mapping', [IngestionController::class, 'getSchemaMapping'])
            ->middleware('permission:ingestion.view');
        Route::put('/ingestion/jobs/{ingestionJob}/schema-mapping', [IngestionController::class, 'updateSchemaMapping'])
            ->middleware('permission:ingestion.run');
        Route::post('/ingestion/jobs/{ingestionJob}/schema-mapping/confirm', [IngestionController::class, 'confirmSchemaMapping'])
            ->middleware('permission:ingestion.run');

        // Validation
        Route::get('/ingestion/jobs/{ingestionJob}/validation', [IngestionController::class, 'validation'])
            ->middleware('permission:ingestion.view');
        Route::get('/ingestion/jobs/{ingestionJob}/validation/summary', [IngestionController::class, 'validationSummary'])
            ->middleware('permission:ingestion.view');

        // Ingestion Templates (Phase 0)
        // NOTE: /runs* routes MUST be registered BEFORE /{id} or Laravel
        // matches the wildcard first and sends "runs" to TemplatesController::show().
        Route::prefix('ingestion/templates')->group(function () {
            Route::get('/', [TemplatesController::class, 'index'])
                ->middleware('permission:ingestion.view');
            Route::get('/runs', [TemplatesController::class, 'listRuns'])
                ->middleware('permission:ingestion.view');
            Route::get('/runs/{run}', [TemplatesController::class, 'showRun'])
                ->middleware('permission:ingestion.view');
            Route::get('/runs/{run}/logs', [TemplatesController::class, 'runLogs'])
                ->middleware('permission:ingestion.view');
            Route::get('/runs/{run}/artifacts', [TemplatesController::class, 'runArtifacts'])
                ->middleware('permission:ingestion.view');
            Route::delete('/runs/{run}', [TemplatesController::class, 'cancelRun'])
                ->middleware('permission:ingestion.delete');
            Route::post('/{id}/runs', [TemplatesController::class, 'submitRun'])
                ->where('id', '[A-Za-z0-9_\-]+')
                ->middleware('permission:ingestion.run');
            Route::get('/{id}', [TemplatesController::class, 'show'])
                ->where('id', '[A-Za-z0-9_\-]+')
                ->middleware('permission:ingestion.view');
        });

        // Ingestion Projects (multi-file)
        Route::prefix('ingestion-projects')->group(function () {
            Route::get('/', [IngestionProjectController::class, 'index'])
                ->middleware('permission:ingestion.view');
            Route::post('/', [IngestionProjectController::class, 'store'])
                ->middleware('permission:ingestion.upload');
            Route::get('/{project}', [IngestionProjectController::class, 'show'])
                ->middleware('permission:ingestion.view')
                ->where('project', '[0-9]+');
            Route::put('/{project}', [IngestionProjectController::class, 'update'])
                ->middleware('permission:ingestion.upload')
                ->where('project', '[0-9]+');
            Route::delete('/{project}', [IngestionProjectController::class, 'destroy'])
                ->middleware('permission:ingestion.delete')
                ->where('project', '[0-9]+');
            Route::post('/{project}/stage', [IngestionProjectController::class, 'stage'])
                ->middleware(['permission:ingestion.upload', 'throttle:5,10'])
                ->where('project', '[0-9]+');
            Route::delete('/{project}/files/{job}', [IngestionProjectController::class, 'removeFile'])
                ->middleware('permission:ingestion.delete');
            Route::get('/{project}/preview/{table}', [IngestionProjectController::class, 'preview'])
                ->middleware('permission:ingestion.view')
                ->where(['project' => '[0-9]+', 'table' => '[a-z][a-z0-9_]*']);
            Route::get('/{project}/fields', [IngestionProjectController::class, 'fields'])
                ->middleware('permission:ingestion.view')
                ->where('project', '[0-9]+');
            Route::post('/{project}/connect-db', [IngestionProjectController::class, 'connectDb'])
                ->middleware('permission:ingestion.upload')
                ->where('project', '[0-9]+');
            Route::post('/{project}/confirm-tables', [IngestionProjectController::class, 'confirmTables'])
                ->middleware('permission:ingestion.upload')
                ->where('project', '[0-9]+');
            Route::post('/{project}/stage-db', [IngestionProjectController::class, 'stageDb'])
                ->middleware(['permission:ingestion.upload', 'throttle:5,10'])
                ->where('project', '[0-9]+');

            // FHIR workspace endpoints (Project Vulcan)
            Route::get('/{project}/fhir', [IngestionProjectController::class, 'fhir'])
                ->middleware('permission:ingestion.view')
                ->where('project', '[0-9]+');
            Route::post('/{project}/fhir/attach-connection', [IngestionProjectController::class, 'attachFhirConnection'])
                ->middleware('permission:ingestion.upload')
                ->where('project', '[0-9]+');
            Route::post('/{project}/fhir/sync', [IngestionProjectController::class, 'startFhirSync'])
                ->middleware('permission:ingestion.run')
                ->where('project', '[0-9]+');
            Route::get('/{project}/fhir/sync-runs', [IngestionProjectController::class, 'fhirSyncRuns'])
                ->middleware('permission:ingestion.view')
                ->where('project', '[0-9]+');
            Route::get('/{project}/fhir/sync-runs/{run}', [IngestionProjectController::class, 'fhirSyncRunDetail'])
                ->middleware('permission:ingestion.view')
                ->where(['project' => '[0-9]+', 'run' => '[0-9]+']);

            // Source Profiler for ingestion projects with DB connections
            Route::prefix('{project}/scan-profiles')->where(['project' => '[0-9]+'])->group(function () {
                Route::get('/', [SourceProfilerController::class, 'indexForProject'])
                    ->middleware('permission:ingestion.view');
                Route::post('/scan-async', [SourceProfilerController::class, 'scanAsyncForProject'])
                    ->middleware('permission:ingestion.run');
                Route::get('/scan-progress/{scanId}', [SourceProfilerController::class, 'scanProgress'])
                    ->middleware('permission:ingestion.view');
                Route::post('/scan-complete/{scanId}', [SourceProfilerController::class, 'scanCompleteForProject'])
                    ->middleware('permission:ingestion.run');
                Route::get('/{profile}', [SourceProfilerController::class, 'showForProject'])
                    ->middleware('permission:ingestion.view');
                Route::delete('/{profile}', [SourceProfilerController::class, 'destroyForProject'])
                    ->middleware('permission:ingestion.delete');
            });
        });

        // Poseidon (dbt + Dagster CDM Orchestration)
        Route::prefix('poseidon')->group(function () {
            Route::get('/dashboard', [PoseidonController::class, 'dashboard'])
                ->middleware('permission:ingestion.view');
            Route::get('/schedules', [PoseidonController::class, 'schedules'])
                ->middleware('permission:ingestion.view');
            Route::post('/schedules', [PoseidonController::class, 'storeSchedule'])
                ->middleware('permission:ingestion.run');
            Route::put('/schedules/{schedule}', [PoseidonController::class, 'updateSchedule'])
                ->middleware('permission:ingestion.run');
            Route::delete('/schedules/{schedule}', [PoseidonController::class, 'destroySchedule'])
                ->middleware('permission:ingestion.run');
            Route::get('/runs', [PoseidonController::class, 'runs'])
                ->middleware('permission:ingestion.view');
            Route::get('/runs/{run}', [PoseidonController::class, 'showRun'])
                ->middleware('permission:ingestion.view');
            Route::post('/runs/trigger', [PoseidonController::class, 'triggerRun'])
                ->middleware('permission:ingestion.run');
            Route::post('/runs/{run}/cancel', [PoseidonController::class, 'cancelRun'])
                ->middleware('permission:ingestion.run');
            Route::get('/freshness', [PoseidonController::class, 'freshness'])
                ->middleware('permission:ingestion.view');
            Route::get('/lineage', [PoseidonController::class, 'lineage'])
                ->middleware('permission:ingestion.view');
        });

        // Achilles (Data Characterization)
        Route::prefix('sources/{source}/achilles')->middleware('permission:analyses.view')->group(function () {
            Route::get('/record-counts', [AchillesController::class, 'recordCounts']);
            Route::get('/demographics', [AchillesController::class, 'demographics']);
            Route::get('/observation-periods', [AchillesController::class, 'observationPeriods']);
            Route::get('/domains/{domain}', [AchillesController::class, 'domainSummary']);
            Route::get('/domains/{domain}/concepts/{conceptId}', [AchillesController::class, 'conceptDrilldown']);
            Route::get('/domains/{domain}/hierarchy', [AchillesController::class, 'domainHierarchy']);
            Route::get('/temporal-trends', [AchillesController::class, 'temporalTrends']);
            Route::get('/analyses', [AchillesController::class, 'analyses']);
            Route::get('/performance', [AchillesController::class, 'performance']);
            Route::get('/distributions/{analysisId}', [AchillesController::class, 'distribution']);
            Route::get('/heel', [AchillesController::class, 'heel']);
            Route::get('/heel/runs', [AchillesController::class, 'heelRuns']);
            Route::get('/heel/runs/{runId}/progress', [AchillesController::class, 'heelProgress']);
            Route::post('/heel/run', [AchillesController::class, 'runHeel'])->middleware('permission:analyses.run');
            Route::get('/runs', [AchillesController::class, 'achillesRuns']);
            Route::get('/runs/{runId}/progress', [AchillesController::class, 'achillesProgress']);
            Route::post('/run', [AchillesController::class, 'run'])->middleware('permission:analyses.run');
        });

        // Ares (Release Management & Chart Annotations)
        Route::prefix('sources/{source}/ares')->group(function () {
            Route::get('/releases', [AresController::class, 'releases'])->middleware('permission:analyses.view');
            Route::post('/releases', [AresController::class, 'storeRelease'])->middleware('permission:analyses.create');
            Route::get('/releases/{release}', [AresController::class, 'showRelease'])->middleware('permission:analyses.view');
            Route::put('/releases/{release}', [AresController::class, 'updateRelease'])->middleware('permission:analyses.edit');
            Route::delete('/releases/{release}', [AresController::class, 'destroyRelease'])->middleware('permission:analyses.delete');
            Route::get('/annotations', [AresController::class, 'annotations'])->middleware('permission:analyses.view');
            Route::post('/annotations', [AresController::class, 'storeAnnotation'])->middleware('permission:analyses.create');
            Route::put('/annotations/{annotation}', [AresController::class, 'updateAnnotation'])->middleware('permission:analyses.edit');
            Route::delete('/annotations/{annotation}', [AresController::class, 'destroyAnnotation'])->middleware('permission:analyses.delete');
            Route::get('/annotations/timeline', [AresController::class, 'annotationTimeline'])->middleware('permission:analyses.view');

            // DQ History
            Route::get('/dq-history', [AresController::class, 'dqHistory'])->middleware('permission:analyses.view');
            Route::get('/dq-history/deltas', [AresController::class, 'dqHistoryDeltas'])->middleware('permission:analyses.view');
            Route::get('/dq-history/category-trends', [AresController::class, 'dqHistoryCategoryTrends'])->middleware('permission:analyses.view');
            Route::get('/dq-history/domain-trends', [AresController::class, 'dqHistoryDomainTrends'])->middleware('permission:analyses.view');
            Route::get('/dq-history/heatmap', [AresController::class, 'dqHistoryHeatmap'])->middleware('permission:analyses.view');
            Route::get('/dq-history/sparklines', [AresController::class, 'dqHistorySparklines'])->middleware('permission:analyses.view');
            Route::get('/dq-history/export', [AresController::class, 'dqHistoryExport'])->middleware('permission:analyses.view');

            // DQ Radar + SLA
            Route::get('/dq-radar', [AresController::class, 'dqRadar'])->middleware('permission:analyses.view');
            Route::post('/dq-sla', [AresController::class, 'dqSlaStore'])->middleware('role:admin|super-admin|data-steward');
            Route::get('/dq-sla', [AresController::class, 'dqSlaIndex'])->middleware('permission:analyses.view');
            Route::get('/dq-sla/compliance', [AresController::class, 'dqSlaCompliance'])->middleware('permission:analyses.view');

            // Unmapped Codes
            Route::get('/unmapped-codes', [AresController::class, 'unmappedCodes'])->middleware('permission:analyses.view');
            Route::get('/unmapped-codes/summary', [AresController::class, 'unmappedCodesSummary'])->middleware('permission:analyses.view');
            Route::get('/unmapped-codes/pareto', [AresController::class, 'unmappedCodesPareto'])->middleware('permission:analyses.view');
            Route::get('/unmapped-codes/progress', [AresController::class, 'unmappedCodesProgress'])->middleware('permission:analyses.view');
            Route::get('/unmapped-codes/treemap', [AresController::class, 'unmappedCodesTreemap'])->middleware('permission:analyses.view');
            Route::get('/unmapped-codes/export', [AresController::class, 'unmappedCodesExport'])->middleware('permission:analyses.view');
            Route::get('/unmapped-codes/{codeId}/suggestions', [AresController::class, 'unmappedCodeSuggestions'])
                ->middleware(['permission:analyses.view', 'throttle:30,1']);
            Route::post('/unmapped-codes/{codeId}/map', [AresController::class, 'acceptMapping'])
                ->middleware('permission:mapping.review');

            // Domain Continuity
            Route::get('/domain-continuity', [AresController::class, 'domainContinuity'])->middleware('permission:analyses.view');

            // Diversity (source-scoped)
            Route::get('/diversity/age-pyramid', [AresController::class, 'diversityAgePyramid'])->middleware('permission:analyses.view');

            // Release Diff
            Route::get('/releases/{release}/diff', [AresController::class, 'releaseDiff'])->middleware('permission:analyses.view');

            // Cost
            Route::get('/cost/summary', [AresController::class, 'costSummary'])->middleware('permission:analyses.view');
            Route::get('/cost/trends', [AresController::class, 'costTrends'])->middleware('permission:analyses.view');
            Route::get('/cost/distribution', [AresController::class, 'costDistribution'])->middleware('permission:analyses.view');
            Route::get('/cost/care-setting', [AresController::class, 'costCareSetting'])->middleware('permission:analyses.view');
            Route::get('/cost/types', [AresController::class, 'costTypes'])->middleware('permission:analyses.view');
            Route::get('/cost/domains/{domain}', [AresController::class, 'costDomainDetail'])->middleware('permission:analyses.view');
            Route::get('/cost/drivers', [AresController::class, 'costDrivers'])->middleware('permission:analyses.view');

            // Diversity Trends (source-scoped)
            Route::get('/diversity/trends', [AresController::class, 'diversityTrends'])->middleware('permission:analyses.view');
        });

        // Network Ares — Cross-source intelligence
        Route::prefix('network/ares')->group(function () {
            Route::get('/overview', [NetworkAresController::class, 'overview'])->middleware('permission:analyses.view');

            // Concept comparison
            Route::get('/compare', [NetworkAresController::class, 'compare'])->middleware('permission:analyses.view');
            Route::get('/compare/search', [NetworkAresController::class, 'compareSearch'])->middleware('permission:analyses.view');
            Route::get('/compare/batch', [NetworkAresController::class, 'compareBatch'])
                ->middleware(['permission:analyses.view', 'throttle:30,1']);
            Route::get('/compare/multi', [NetworkAresController::class, 'compareMulti'])->middleware('permission:analyses.view');
            Route::get('/compare/funnel', [NetworkAresController::class, 'compareFunnel'])->middleware('permission:analyses.view');
            Route::get('/compare/standardized', [NetworkAresController::class, 'compareStandardized'])
                ->middleware(['permission:analyses.view', 'throttle:20,1']);
            Route::get('/compare/temporal', [NetworkAresController::class, 'compareTemporal'])->middleware('permission:analyses.view');
            Route::get('/compare/concept-set', [NetworkAresController::class, 'compareConceptSet'])
                ->middleware(['permission:analyses.view', 'throttle:20,1']);

            // Coverage + Diversity
            Route::get('/coverage', [NetworkAresController::class, 'coverage'])->middleware('permission:analyses.view');
            Route::get('/coverage/extended', [NetworkAresController::class, 'coverageExtended'])->middleware('permission:analyses.view');
            Route::get('/coverage/export', [NetworkAresController::class, 'coverageExport'])->middleware('permission:analyses.view');
            Route::get('/diversity', [NetworkAresController::class, 'diversity'])->middleware('permission:analyses.view');

            // Feasibility
            Route::post('/feasibility', [NetworkAresController::class, 'runFeasibility'])
                ->middleware(['permission:analyses.create', 'throttle:10,60']);
            Route::get('/feasibility', [NetworkAresController::class, 'listFeasibility'])->middleware('permission:analyses.view');
            Route::get('/feasibility/templates', [NetworkAresController::class, 'feasibilityTemplates'])->middleware('permission:analyses.view');
            Route::post('/feasibility/templates', [NetworkAresController::class, 'storeFeasibilityTemplate'])
                ->middleware(['permission:analyses.create']);
            Route::get('/feasibility/{id}', [NetworkAresController::class, 'showFeasibility'])->middleware('permission:analyses.view');
            Route::get('/feasibility/{id}/impact', [NetworkAresController::class, 'feasibilityImpact'])->middleware('permission:analyses.view');
            Route::get('/feasibility/{id}/forecast', [NetworkAresController::class, 'feasibilityForecast'])
                ->middleware(['permission:analyses.view', 'throttle:10,1']);

            // Alerts
            Route::get('/alerts', [NetworkAresController::class, 'alerts'])->middleware('permission:analyses.view');

            // Diversity (network-level)
            Route::get('/diversity/geographic', [NetworkAresController::class, 'diversityGeographic'])->middleware('permission:analyses.view');
            Route::post('/diversity/dap-check', [NetworkAresController::class, 'diversityDapCheck'])->middleware('permission:analyses.view');
            Route::get('/diversity/pooled', [NetworkAresController::class, 'diversityPooled'])->middleware('permission:analyses.view');

            // Releases (network-level)
            Route::get('/releases/timeline', [NetworkAresController::class, 'releasesTimeline'])->middleware('permission:analyses.view');
            Route::get('/releases/calendar', [NetworkAresController::class, 'releasesCalendar'])->middleware('permission:analyses.view');

            // Network DQ + Annotations + Cost
            Route::get('/dq-radar', [NetworkAresController::class, 'dqRadar'])->middleware('permission:analyses.view');
            Route::get('/dq-summary', [NetworkAresController::class, 'dqSummary'])->middleware('permission:analyses.view');
            Route::get('/dq-overlay', [NetworkAresController::class, 'dqOverlay'])->middleware('permission:analyses.view');
            Route::get('/annotations', [NetworkAresController::class, 'annotations'])->middleware('permission:analyses.view');
            Route::get('/cost', [NetworkAresController::class, 'cost'])->middleware('permission:analyses.view');
            Route::get('/cost/compare', [NetworkAresController::class, 'costCompare'])->middleware('permission:analyses.view');
            Route::get('/cost/compare/detailed', [NetworkAresController::class, 'costCompareDetailed'])->middleware('permission:analyses.view');
        });

        // Population Risk Scoring (Tier 3 — 20 validated clinical risk scores)
        Route::get('/risk-scores/catalogue', [PopulationRiskScoreController::class, 'catalogue'])->middleware('permission:analyses.view');
        Route::prefix('sources/{source}/risk-scores')->middleware('permission:analyses.view')->group(function () {
            Route::get('/', [PopulationRiskScoreController::class, 'index']);
            Route::post('/run', [PopulationRiskScoreController::class, 'run'])->middleware('permission:analyses.run');
            Route::get('/eligibility', [PopulationRiskScoreController::class, 'eligibility']);
            Route::post('/eligibility/refresh', [PopulationRiskScoreController::class, 'refreshEligibility'])->middleware('permission:analyses.run');
            Route::post('/recommend', [RiskScoreAnalysisController::class, 'recommend']);
            Route::get('/{scoreId}', [PopulationRiskScoreController::class, 'show']);
        });

        // Risk Score Analysis v2
        Route::middleware('permission:analyses.view')->group(function () {
            Route::get('risk-score-analyses', [RiskScoreAnalysisController::class, 'index']);
            Route::get('risk-score-analyses/stats', [RiskScoreAnalysisController::class, 'stats']);
            Route::get('risk-score-analyses/{analysis}', [RiskScoreAnalysisController::class, 'show']);
            Route::get('risk-score-analyses/{analysis}/executions/{execution}', [RiskScoreAnalysisController::class, 'executionDetail']);
            Route::get('risk-score-analyses/{analysis}/executions/{execution}/patients', [RiskScoreAnalysisController::class, 'patients']);
        });
        Route::middleware('permission:analyses.create')->group(function () {
            Route::post('risk-score-analyses', [RiskScoreAnalysisController::class, 'store']);
            Route::put('risk-score-analyses/{analysis}', [RiskScoreAnalysisController::class, 'update']);
            Route::delete('risk-score-analyses/{analysis}', [RiskScoreAnalysisController::class, 'destroy']);
            Route::post('risk-score-analyses/{analysis}/execute', [RiskScoreAnalysisController::class, 'execute']);
            Route::post('risk-score-analyses/{analysis}/create-cohort', [RiskScoreAnalysisController::class, 'createCohort']);
        });

        // Clinical Coherence (Tier 1 Parthenon-native analyses)
        Route::prefix('sources/{source}/clinical-coherence')->middleware('permission:analyses.view')->group(function () {
            Route::get('/', [ClinicalCoherenceController::class, 'index']);
            Route::post('/run', [ClinicalCoherenceController::class, 'run'])->middleware('permission:analyses.run');
            Route::get('/{analysisId}', [ClinicalCoherenceController::class, 'show']);
        });

        // Data Quality Dashboard
        Route::prefix('sources/{source}/dqd')->middleware('permission:data-quality.view')->group(function () {
            Route::get('/runs', [DataQualityController::class, 'runs']);
            Route::get('/runs/{runId}', [DataQualityController::class, 'showRun']);
            Route::get('/runs/{runId}/results', [DataQualityController::class, 'results']);
            Route::get('/runs/{runId}/summary', [DataQualityController::class, 'summary']);
            Route::get('/runs/{runId}/tables/{table}', [DataQualityController::class, 'tableResults']);
            Route::post('/run', [DataQualityController::class, 'dispatch'])->middleware('permission:data-quality.run');
            Route::get('/latest', [DataQualityController::class, 'latest']);
            Route::get('/runs/{runId}/progress', [DataQualityController::class, 'progress']);
            Route::delete('/runs/{runId}', [DataQualityController::class, 'destroyRun'])->middleware('permission:data-quality.delete');
        });

        // Concept Sets — static routes BEFORE apiResource (avoid wildcard clash)
        Route::post('/concept-sets/import', [ConceptSetController::class, 'import'])->middleware('permission:concept-sets.create');
        Route::get('/concept-sets/stats', [ConceptSetController::class, 'stats'])->middleware('permission:concept-sets.view');
        Route::get('/concept-sets/tags', [ConceptSetController::class, 'tags'])->middleware('permission:concept-sets.view');
        Route::post('/concept-sets/from-bundle', [ConceptSetController::class, 'createFromBundle'])->middleware('permission:concept-sets.create');
        Route::apiResource('concept-sets', ConceptSetController::class)
            ->only(['index', 'show'])
            ->middleware('permission:concept-sets.view');
        Route::apiResource('concept-sets', ConceptSetController::class)
            ->only(['store', 'update', 'destroy'])
            ->middleware('permission:concept-sets.create');
        Route::get('/concept-sets/{concept_set}/export', [ConceptSetController::class, 'export'])->middleware('permission:concept-sets.view');
        Route::get('/concept-sets/{concept_set}/resolve', [ConceptSetController::class, 'resolve'])->middleware('permission:concept-sets.view');
        Route::post('/concept-sets/{concept_set}/copy', [ConceptSetController::class, 'copy'])->middleware('permission:concept-sets.create');
        Route::put('/concept-sets/{concept_set}/items/bulk', [ConceptSetController::class, 'bulkUpdateItems'])->middleware('permission:concept-sets.create');
        Route::post('/concept-sets/{concept_set}/items', [ConceptSetController::class, 'addItem'])->middleware('permission:concept-sets.create');
        Route::put('/concept-sets/{concept_set}/items/{item}', [ConceptSetController::class, 'updateItem'])->middleware('permission:concept-sets.create');
        Route::delete('/concept-sets/{concept_set}/items/{item}', [ConceptSetController::class, 'removeItem'])->middleware('permission:concept-sets.create');

        // Enhanced Vocabulary
        Route::get('/vocabulary/compare', [VocabularyController::class, 'compare'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/groupings', [VocabularyController::class, 'groupings'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/groupings/prevalence', [VocabularyController::class, 'groupingPrevalence'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/tree', [VocabularyController::class, 'tree'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/concepts/{id}/descendants', [VocabularyController::class, 'descendants'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/concepts/{id}/hierarchy', [VocabularyController::class, 'hierarchy'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/concepts/{id}/maps-from', [VocabularyController::class, 'mapsFrom'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/domains', [VocabularyController::class, 'domains'])->middleware('permission:vocabulary.view');
        Route::get('/vocabulary/vocabularies-list', [VocabularyController::class, 'vocabularies'])->middleware('permission:vocabulary.view');

        // Cohort Definitions — §9.2/9.4 static routes BEFORE apiResource (avoid wildcard clash)
        Route::post('/cohort-definitions/import', [CohortDefinitionController::class, 'import'])->middleware('permission:cohorts.create');
        Route::post('/cohort-definitions/authoring/import', [CohortAuthoringArtifactController::class, 'import'])->middleware('permission:cohorts.create');
        Route::get('/cohort-definitions/tags', [CohortDefinitionController::class, 'tags'])->middleware('permission:cohorts.view');
        Route::get('/cohort-definitions/stats', [CohortDefinitionController::class, 'stats'])->middleware('permission:cohorts.view');
        Route::get('/cohort-definitions/domains', [CohortDefinitionController::class, 'domains'])->middleware('permission:cohorts.view');
        Route::post('/cohort-definitions/from-bundle', [CohortDefinitionController::class, 'createFromBundle'])->middleware('permission:cohorts.create');
        Route::post('/cohort-definitions/compare', [CohortDefinitionController::class, 'compare'])->middleware('permission:cohorts.view');
        Route::apiResource('cohort-definitions', CohortDefinitionController::class)
            ->only(['index', 'show'])
            ->middleware('permission:cohorts.view');
        Route::apiResource('cohort-definitions', CohortDefinitionController::class)
            ->only(['store', 'update', 'destroy'])
            ->middleware('permission:cohorts.create');
        Route::get('/cohort-definitions/{cohortDefinition}/export', [CohortDefinitionController::class, 'export'])->middleware('permission:cohorts.view');
        Route::get('/cohort-definitions/{cohortDefinition}/authoring/export', [CohortAuthoringArtifactController::class, 'export'])->middleware('permission:cohorts.view');
        Route::post('/cohort-definitions/{cohortDefinition}/share', [CohortDefinitionController::class, 'share'])->middleware('permission:cohorts.create');
        Route::post('/cohort-definitions/{cohortDefinition}/generate', [CohortDefinitionController::class, 'generate'])->middleware('permission:cohorts.generate');
        Route::get('/cohort-definitions/{cohortDefinition}/generations', [CohortDefinitionController::class, 'generations'])->middleware('permission:cohorts.view');
        Route::get('/cohort-definitions/{cohortDefinition}/generations/{generation}', [CohortDefinitionController::class, 'showGeneration'])->middleware('permission:cohorts.view');
        Route::get('/cohort-definitions/{cohortDefinition}/sql', [CohortDefinitionController::class, 'previewSql'])->middleware('permission:cohorts.view');
        Route::post('/cohort-definitions/{cohortDefinition}/copy', [CohortDefinitionController::class, 'copy'])->middleware('permission:cohorts.create');
        Route::post('/cohort-definitions/{cohortDefinition}/diagnostics', [CohortDefinitionController::class, 'diagnostics'])->middleware('permission:cohorts.generate');
        Route::get('/cohort-definitions/{cohortDefinition}/phenotype-validations', [PhenotypeValidationController::class, 'index'])->middleware('permission:cohorts.view');
        Route::post('/cohort-definitions/{cohortDefinition}/phenotype-validations', [PhenotypeValidationController::class, 'store'])
            ->middleware('permission:analyses.run');
        Route::get('/cohort-definitions/{cohortDefinition}/phenotype-promotions', [PhenotypeValidationController::class, 'promotions'])->middleware('permission:cohorts.view');
        Route::get('/cohort-definitions/{cohortDefinition}/phenotype-validations/{validation}', [PhenotypeValidationController::class, 'show'])->middleware('permission:cohorts.view');
        Route::get('/cohort-definitions/{cohortDefinition}/phenotype-validations/{validation}/adjudications', [PhenotypeValidationController::class, 'adjudications'])->middleware('permission:cohorts.view');
        Route::post('/cohort-definitions/{cohortDefinition}/phenotype-validations/{validation}/sample', [PhenotypeValidationController::class, 'sample'])
            ->middleware('permission:analyses.run');
        Route::post('/cohort-definitions/{cohortDefinition}/phenotype-validations/{validation}/review-state', [PhenotypeValidationController::class, 'updateReviewState'])
            ->middleware('permission:analyses.run');
        Route::get('/cohort-definitions/{cohortDefinition}/phenotype-validations/{validation}/quality-summary', [PhenotypeValidationController::class, 'qualitySummary'])->middleware('permission:cohorts.view');
        Route::get('/cohort-definitions/{cohortDefinition}/phenotype-validations/{validation}/evidence-export', [PhenotypeValidationController::class, 'evidenceExport'])->middleware('permission:cohorts.view');
        Route::patch('/cohort-definitions/{cohortDefinition}/phenotype-validations/{validation}/adjudications/{adjudication}', [PhenotypeValidationController::class, 'updateAdjudication'])
            ->middleware('permission:analyses.run');
        Route::post('/cohort-definitions/{cohortDefinition}/phenotype-validations/{validation}/adjudications/{adjudication}/resolve', [PhenotypeValidationController::class, 'resolveAdjudication'])
            ->middleware('permission:analyses.run');
        Route::post('/cohort-definitions/{cohortDefinition}/phenotype-validations/{validation}/compute', [PhenotypeValidationController::class, 'computeFromAdjudications'])
            ->middleware('permission:analyses.run');
        Route::post('/cohort-definitions/{cohortDefinition}/phenotype-validations/{validation}/promote', [PhenotypeValidationController::class, 'promote'])
            ->middleware('permission:analyses.run');
        Route::post('/cohort-definitions/{cohortDefinition}/deprecate', [CohortDefinitionController::class, 'deprecate'])->middleware('permission:cohorts.create');
        Route::post('/cohort-definitions/{cohortDefinition}/restore-active', [CohortDefinitionController::class, 'restoreActive'])->middleware('permission:cohorts.create');

        // Phase 17 GENOMICS-08 — cohort PRS read API (histogram + CSV download)
        Route::get('/cohort-definitions/{id}/prs', [CohortPrsController::class, 'index'])
            ->whereNumber('id')
            ->middleware(['permission:profiles.view', 'throttle:120,1']);
        Route::get('/cohort-definitions/{id}/prs/{scoreId}/download', [CohortPrsController::class, 'download'])
            ->whereNumber('id')
            ->where('scoreId', '^PGS\d{6,}$')
            ->middleware(['permission:profiles.view', 'throttle:10,1']);

        // Phase 17 GENOMICS-08 — PGS Catalog score picker
        Route::get('/pgs-catalog/scores', [PgsCatalogController::class, 'scores'])
            ->middleware(['permission:profiles.view', 'throttle:120,1']);

        // Analysis Stats (must be before resource routes)
        Route::get('analyses/stats', AnalysisStatsController::class)->middleware('permission:analyses.view');

        // ── Analyses (require analyses.view minimum, write ops need analyses.create/run) ──
        Route::middleware('permission:analyses.view')->group(function () {
            // Characterizations
            Route::apiResource('characterizations', CharacterizationController::class)
                ->only(['index', 'show']);
            Route::get('characterizations/{characterization}/executions', [CharacterizationController::class, 'executions']);
            Route::get('characterizations/{characterization}/executions/{execution}', [CharacterizationController::class, 'showExecution']);

            // Incidence Rates
            Route::apiResource('incidence-rates', IncidenceRateController::class)
                ->only(['index', 'show']);
            Route::get('incidence-rates/{incidenceRate}/executions', [IncidenceRateController::class, 'executions']);
            Route::get('incidence-rates/{incidenceRate}/executions/{execution}', [IncidenceRateController::class, 'showExecution']);

            // Pathways
            Route::apiResource('pathways', PathwayController::class)
                ->only(['index', 'show']);
            Route::get('pathways/{pathway}/executions', [PathwayController::class, 'executions']);
            Route::get('pathways/{pathway}/executions/{execution}', [PathwayController::class, 'showExecution']);
            Route::get('pathways/{pathway}/executions/{execution}/artifacts/{artifact}', [PathwayController::class, 'downloadArtifact']);

            // Estimation
            Route::apiResource('estimations', EstimationController::class)
                ->only(['index', 'show']);
            Route::get('estimations/{estimation}/executions', [EstimationController::class, 'executions']);
            Route::get('estimations/{estimation}/executions/{execution}', [EstimationController::class, 'showExecution']);

            // Prediction
            Route::apiResource('predictions', PredictionController::class)
                ->only(['index', 'show']);
            Route::get('predictions/{prediction}/executions', [PredictionController::class, 'executions']);
            Route::get('predictions/{prediction}/executions/{execution}', [PredictionController::class, 'showExecution']);

            // SCCS
            Route::apiResource('sccs', SccsController::class)
                ->only(['index', 'show']);
            Route::get('sccs/{scc}/executions', [SccsController::class, 'executions']);
            Route::get('sccs/{scc}/executions/{execution}', [SccsController::class, 'showExecution']);

            // Self-Controlled Cohort
            Route::apiResource('self-controlled-cohorts', SelfControlledCohortController::class)
                ->parameters(['self-controlled-cohorts' => 'selfControlledCohort'])
                ->only(['index', 'show']);
            Route::get('self-controlled-cohorts/{selfControlledCohort}/executions', [SelfControlledCohortController::class, 'executions']);
            Route::get('self-controlled-cohorts/{selfControlledCohort}/executions/{execution}', [SelfControlledCohortController::class, 'showExecution']);

            // Evidence Synthesis
            Route::apiResource('evidence-synthesis', EvidenceSynthesisController::class)
                ->parameters(['evidence-synthesis' => 'evidenceSynthesis'])
                ->only(['index', 'show']);
            Route::get('evidence-synthesis/{evidenceSynthesis}/executions', [EvidenceSynthesisController::class, 'executions']);
            Route::get('evidence-synthesis/{evidenceSynthesis}/executions/{execution}', [EvidenceSynthesisController::class, 'showExecution']);
        });

        Route::middleware('permission:analyses.create')->group(function () {
            Route::apiResource('characterizations', CharacterizationController::class)
                ->only(['store', 'update', 'destroy']);
            Route::post('characterizations/run-direct', [CharacterizationController::class, 'runDirect']);

            Route::apiResource('incidence-rates', IncidenceRateController::class)
                ->only(['store', 'update', 'destroy']);
            Route::post('incidence-rates/calculate-direct', [IncidenceRateController::class, 'calculateDirect']);

            Route::apiResource('pathways', PathwayController::class)
                ->only(['store', 'update', 'destroy']);

            Route::apiResource('estimations', EstimationController::class)
                ->only(['store', 'update', 'destroy']);

            Route::apiResource('predictions', PredictionController::class)
                ->only(['store', 'update', 'destroy']);

            Route::apiResource('sccs', SccsController::class)
                ->only(['store', 'update', 'destroy']);

            Route::apiResource('self-controlled-cohorts', SelfControlledCohortController::class)
                ->parameters(['self-controlled-cohorts' => 'selfControlledCohort'])
                ->only(['store', 'update', 'destroy']);

            Route::apiResource('evidence-synthesis', EvidenceSynthesisController::class)
                ->parameters(['evidence-synthesis' => 'evidenceSynthesis'])
                ->only(['store', 'update', 'destroy']);
        });

        Route::middleware('permission:analyses.run')->group(function () {
            Route::post('characterizations/{characterization}/execute', [CharacterizationController::class, 'execute']);
            Route::post('incidence-rates/{incidenceRate}/execute', [IncidenceRateController::class, 'execute']);
            Route::post('pathways/{pathway}/execute', [PathwayController::class, 'execute']);
            Route::post('estimations/{estimation}/execute', [EstimationController::class, 'execute']);
            Route::post('predictions/{prediction}/execute', [PredictionController::class, 'execute']);
            Route::post('sccs/{scc}/execute', [SccsController::class, 'execute']);
            Route::post('self-controlled-cohorts/{selfControlledCohort}/execute', [SelfControlledCohortController::class, 'execute']);
            Route::post('evidence-synthesis/{evidenceSynthesis}/execute', [EvidenceSynthesisController::class, 'execute']);
        });

        // ── Studies (require studies.view minimum, write ops need studies.create/execute) ──
        Route::middleware('permission:studies.view')->group(function () {
            Route::get('studies/stats', StudyStatsController::class);
            Route::apiResource('studies', StudyController::class)
                ->only(['index', 'show']);
            Route::get('studies/{study}/progress', [StudyController::class, 'progress']);
            Route::get('studies/{study}/allowed-transitions', [StudyController::class, 'allowedTransitions']);
            Route::get('studies/{study}/analyses', [StudyController::class, 'analyses']);
        });

        Route::middleware('permission:studies.create')->group(function () {
            Route::post('studies/protocol-import', [StudyDesignController::class, 'importProtocolAsStudy'])->middleware('throttle:5,1');
            Route::apiResource('studies', StudyController::class)
                ->only(['store', 'update', 'destroy']);
            Route::post('studies/{study}/transition', [StudyController::class, 'transition']);
            Route::post('studies/{study}/analyses', [StudyController::class, 'addAnalysis']);
            Route::delete('studies/{study}/analyses/{studyAnalysis}', [StudyController::class, 'removeAnalysis']);
        });

        Route::middleware('permission:studies.execute')->group(function () {
            Route::post('studies/{study}/execute', [StudyController::class, 'executeAll']);
        });

        // Study sub-resources
        Route::prefix('studies/{study}')->group(function () {
            // Sites
            Route::get('sites', [StudySiteController::class, 'index'])->middleware('permission:studies.view');
            Route::post('sites', [StudySiteController::class, 'store'])->middleware('permission:studies.edit');
            Route::get('sites/{site}', [StudySiteController::class, 'show'])->middleware('permission:studies.view');
            Route::put('sites/{site}', [StudySiteController::class, 'update'])->middleware('permission:studies.edit');
            Route::delete('sites/{site}', [StudySiteController::class, 'destroy'])->middleware('permission:studies.edit');

            // Team members
            Route::get('team', [StudyTeamController::class, 'index'])->middleware('permission:studies.view');
            Route::post('team', [StudyTeamController::class, 'store'])->middleware('permission:studies.edit');
            Route::put('team/{member}', [StudyTeamController::class, 'update'])->middleware('permission:studies.edit');
            Route::delete('team/{member}', [StudyTeamController::class, 'destroy'])->middleware('permission:studies.edit');

            // Cohorts
            Route::get('cohorts', [StudyCohortController::class, 'index'])->middleware('permission:studies.view');
            Route::post('cohorts', [StudyCohortController::class, 'store'])->middleware('permission:studies.edit');
            Route::put('cohorts/{studyCohort}', [StudyCohortController::class, 'update'])->middleware('permission:studies.edit');
            Route::delete('cohorts/{studyCohort}', [StudyCohortController::class, 'destroy'])->middleware('permission:studies.edit');

            // Milestones
            Route::get('milestones', [StudyMilestoneController::class, 'index'])->middleware('permission:studies.view');
            Route::post('milestones', [StudyMilestoneController::class, 'store'])->middleware('permission:studies.edit');
            Route::put('milestones/{milestone}', [StudyMilestoneController::class, 'update'])->middleware('permission:studies.edit');
            Route::delete('milestones/{milestone}', [StudyMilestoneController::class, 'destroy'])->middleware('permission:studies.edit');

            // Artifacts
            Route::get('artifacts', [StudyArtifactController::class, 'index'])->middleware('permission:studies.view');
            Route::post('artifacts', [StudyArtifactController::class, 'store'])->middleware('permission:studies.edit');
            Route::put('artifacts/{studyArtifact}', [StudyArtifactController::class, 'update'])->middleware('permission:studies.edit');
            Route::post('artifacts/{studyArtifact}/shiny-launch', [StudyArtifactController::class, 'launchShiny'])
                ->middleware('permission:studies.view');
            Route::get('artifacts/{studyArtifact}/download', [StudyArtifactController::class, 'download'])->middleware('permission:studies.view');
            Route::delete('artifacts/{studyArtifact}', [StudyArtifactController::class, 'destroy'])->middleware('permission:studies.edit');

            // Reproducible study packages (Abby provenance spine, ADR-0020)
            Route::get('packages', [StudyPackageController::class, 'index'])
                ->middleware('permission:studies.view');
            Route::post('package', [StudyPackageController::class, 'store'])
                ->middleware('permission:studies.create');
            Route::get('packages/{studyPackage}/export', [StudyPackageController::class, 'export'])
                ->middleware('permission:studies.view');

            // Results
            Route::get('results', [StudyResultController::class, 'index'])->middleware('permission:studies.view');
            Route::post('results/reproject', [StudyResultController::class, 'reproject'])
                ->middleware('permission:studies.execute');
            Route::get('results/{result}', [StudyResultController::class, 'show'])->middleware('permission:studies.view');
            Route::post('results/{result}/shiny-launch', [StudyResultController::class, 'launchShiny'])
                ->middleware('permission:studies.view');
            Route::put('results/{result}', [StudyResultController::class, 'update'])->middleware('permission:studies.edit');

            // Scientific gate ledger (Abby / ADR-0020 Phase 3)
            Route::get('gates', [StudyGateController::class, 'index'])
                ->middleware('permission:studies.view');
            Route::post('gates/evaluate', [StudyGateController::class, 'evaluate'])
                ->middleware('permission:studies.execute');
            Route::post('gates/{studyGate}/approve', [StudyGateController::class, 'approve'])
                ->middleware('permission:studies.edit');
            Route::post('gates/{studyGate}/override', [StudyGateController::class, 'override'])
                ->middleware('permission:studies.edit');

            // StudyRun validates the UUID during scoped model binding, after auth.
            Route::scopeBindings()->prefix('runs/{run}/gates')->group(function () {
                Route::get('/', [StudyRunGateController::class, 'index'])
                    ->middleware('permission:studies.view');
                Route::post('{gateId}/approve', [StudyRunGateController::class, 'approve'])
                    ->whereNumber('gateId')->middleware('permission:studies.edit');
                Route::post('{gateId}/override', [StudyRunGateController::class, 'override'])
                    ->whereNumber('gateId')->middleware('permission:studies.edit');
            });

            // Deterministic protocol-to-publication orchestrator (ADR-0020 Phase 5)
            Route::post('orchestrate', [StudyOrchestratorController::class, 'orchestrate'])
                ->middleware('permission:studies.execute');

            // Abby orchestrator agent (ADR-0020 Phase 5b)
            Route::post('agent/sessions', [AbbyAgentController::class, 'start'])
                ->middleware(['permission:studies.edit', 'throttle:20,1']);
            Route::post('agent/sessions/{agentSession}/messages', [AbbyAgentController::class, 'message'])
                ->middleware(['permission:studies.edit', 'throttle:30,1']);
            Route::post('agent/sessions/{agentSession}/approve', [AbbyAgentController::class, 'approve'])
                ->middleware(['permission:studies.edit', 'throttle:60,1']);
            Route::get('agent/sessions/{agentSession}/snapshot', [AbbyAgentController::class, 'snapshot'])->middleware('permission:studies.view');
            Route::post('agent/sessions/{agentSession}/ingest', [AbbyAgentController::class, 'ingest'])
                ->middleware(['permission:studies.edit', 'throttle:120,1']);

            // Manuscript synthesis (Abby / ADR-0020 Phase 6)
            Route::get('manuscript', [StudyManuscriptController::class, 'compose'])
                ->middleware('permission:studies.view');
            Route::post('manuscript/export', [StudyManuscriptController::class, 'export'])
                ->middleware('permission:studies.view');
            // Seed a /publish editorial draft from the composed manuscript ("Open in Publisher").
            Route::post('manuscript/draft', [StudyManuscriptController::class, 'draft'])
                ->middleware('permission:studies.view');

            // Synthesis
            Route::get('synthesis', [StudySynthesisController::class, 'index'])->middleware('permission:studies.view');
            Route::post('synthesis', [StudySynthesisController::class, 'store'])->middleware('permission:studies.edit');
            Route::get('synthesis/{synthesis}', [StudySynthesisController::class, 'show'])->middleware('permission:studies.view');
            Route::delete('synthesis/{synthesis}', [StudySynthesisController::class, 'destroy'])->middleware('permission:studies.edit');

            // Activity log (read-only)
            Route::get('activity', [StudyActivityController::class, 'index'])->middleware('permission:studies.view');

            // Study Design compiler foundation
            Route::prefix('design-sessions')->group(function () {
                Route::get('/', [StudyDesignController::class, 'index'])->middleware('permission:studies.view');
                Route::post('/', [StudyDesignController::class, 'store'])->middleware('permission:studies.create');
                Route::get('{session}', [StudyDesignController::class, 'show'])->middleware('permission:studies.view');
                Route::get('{session}/versions', [StudyDesignController::class, 'versions'])->middleware('permission:studies.view');
                Route::get('{session}/assets', [StudyDesignController::class, 'assets'])->middleware('permission:studies.view');
                Route::post('{session}/intent', [StudyDesignController::class, 'generateIntent'])->middleware(['permission:studies.create', 'throttle:10,1']);
                Route::post('{session}/protocol-import', [StudyDesignController::class, 'importProtocol'])->middleware(['permission:studies.create', 'throttle:5,1']);
                Route::post('{session}/import-existing', [StudyDesignController::class, 'importExistingStudy'])->middleware('permission:studies.create');
                Route::post('{session}/versions/{version}/phenotypes/recommend', [StudyDesignController::class, 'recommendPhenotypes'])->middleware(['permission:studies.create', 'throttle:10,1']);
                Route::post('{session}/versions/{version}/critique', [StudyDesignController::class, 'critiqueVersion'])->middleware(['permission:studies.create', 'throttle:10,1']);
                Route::post('{session}/versions/{version}/concept-sets/draft', [StudyDesignController::class, 'draftConceptSets'])->middleware(['permission:studies.create', 'throttle:10,1']);
                Route::post('{session}/versions/{version}/concept-sets/verify', [StudyDesignController::class, 'verifyConceptSetDrafts'])->middleware('permission:studies.create');
                Route::post('{session}/versions/{version}/cohorts/draft', [StudyDesignController::class, 'draftCohorts'])->middleware(['permission:studies.create', 'throttle:10,1']);
                Route::get('{session}/versions/{version}/cohorts/readiness', [StudyDesignController::class, 'cohortReadiness'])->middleware('permission:studies.view');
                Route::post('{session}/versions/{version}/feasibility/run', [StudyDesignController::class, 'runFeasibility'])->middleware(['permission:studies.create', 'throttle:10,1']);
                Route::post('{session}/versions/{version}/analysis-plans/draft', [StudyDesignController::class, 'draftAnalysisPlans'])->middleware(['permission:studies.create', 'throttle:10,1']);
                Route::get('{session}/versions/{version}/guidance', [StudyDesignController::class, 'guidance'])->middleware('permission:studies.view');
                Route::get('{session}/versions/{version}/lock-readiness', [StudyDesignController::class, 'lockReadiness'])->middleware('permission:studies.view');
                Route::post('{session}/versions/{version}/lock', [StudyDesignController::class, 'lockVersion'])->middleware('permission:studies.create');
                Route::put('{session}/versions/{version}', [StudyDesignController::class, 'updateVersion'])->middleware('permission:studies.create');
                Route::post('{session}/versions/{version}/accept', [StudyDesignController::class, 'acceptVersion'])->middleware('permission:studies.create');
                Route::post('{session}/assets/{asset}/review', [StudyDesignController::class, 'reviewAsset'])->middleware('permission:studies.create');
                Route::post('{session}/assets/{asset}/concept-sets/verify', [StudyDesignController::class, 'verifyConceptSetDraft'])->middleware('permission:studies.create');
                Route::put('{session}/assets/{asset}/concept-sets/draft', [StudyDesignController::class, 'updateConceptSetDraft'])->middleware('permission:studies.create');
                Route::post('{session}/assets/{asset}/concept-sets/materialize', [StudyDesignController::class, 'materializeConceptSetDraft'])->middleware('permission:studies.create');
                Route::post('{session}/assets/{asset}/cohorts/verify', [StudyDesignController::class, 'verifyCohortDraft'])->middleware('permission:studies.create');
                Route::put('{session}/assets/{asset}/cohorts/draft', [StudyDesignController::class, 'updateCohortDraft'])->middleware('permission:studies.create');
                Route::post('{session}/assets/{asset}/cohorts/materialize', [StudyDesignController::class, 'materializeCohortDraft'])->middleware('permission:studies.create');
                Route::post('{session}/assets/{asset}/cohorts/link-to-study', [StudyDesignController::class, 'linkCohortDraft'])->middleware('permission:studies.create');
                Route::post('{session}/assets/{asset}/analysis-plans/verify', [StudyDesignController::class, 'verifyAnalysisPlanDraft'])->middleware('permission:studies.create');
                Route::post('{session}/assets/{asset}/analysis-plans/materialize', [StudyDesignController::class, 'materializeAnalysisPlanDraft'])->middleware('permission:studies.create');

                // Agent SDK sessions
                Route::post('{session}/agent/sessions', [StudyDesignAgentController::class, 'start'])
                    ->middleware(['permission:studies.create', 'throttle:20,1']);
                Route::post('{session}/agent/sessions/{agentSession}/messages', [StudyDesignAgentController::class, 'message'])
                    ->middleware(['permission:studies.create', 'throttle:30,1']);
                Route::get('{session}/agent/sessions/{agentSession}/snapshot', [StudyDesignAgentController::class, 'snapshot'])
                    ->middleware('permission:studies.view');
                Route::post('{session}/agent/sessions/{agentSession}/ingest', [StudyDesignAgentController::class, 'ingest'])
                    ->middleware(['permission:studies.create', 'throttle:120,1']);
            });
        });

        // Patient Profiles — PHI, incl. clinical notes (NOTE_NLP). HIGHSEC §7.1/§7.3
        // require profiles.view on every profile route. Previously these were reachable
        // by any authenticated principal (e.g. mapping-reviewer) with no RBAC check.
        Route::middleware('permission:profiles.view')->group(function () {
            Route::get('clinical/search', [PatientProfileController::class, 'searchClinical']);
            Route::get('sources/{source}/persons/search', [PatientProfileController::class, 'search']);
            Route::get('sources/{source}/profiles/{personId}/stats', [PatientProfileController::class, 'stats']);
            Route::get('sources/{source}/profiles/{personId}/notes', [PatientProfileController::class, 'notes']);
            Route::get('sources/{source}/profiles/{personId}', [PatientProfileController::class, 'show']);
            Route::get('sources/{source}/cohorts/{cohortDefinitionId}/members', [PatientProfileController::class, 'members']);
        });

        // Patient Similarity
        Route::prefix('patient-similarity')->group(function () {
            Route::post('/search', [PatientSimilarityController::class, 'search'])
                ->middleware(['permission:patient-similarity.view', 'throttle:30,1']);
            Route::get('/dimensions', [PatientSimilarityController::class, 'dimensions'])
                ->middleware('permission:patient-similarity.view');
            Route::get('/status/{sourceId}', [PatientSimilarityController::class, 'status'])
                ->middleware('permission:patient-similarity.view');
            Route::post('/compute', [PatientSimilarityController::class, 'compute'])
                ->middleware(['permission:patient-similarity.compute', 'throttle:5,60']);
            Route::post('/search-from-cohort', [PatientSimilarityController::class, 'searchFromCohort'])
                ->middleware(['permission:patient-similarity.view', 'throttle:30,1']);
            Route::post('/export-cohort', [PatientSimilarityController::class, 'exportCohort'])
                ->middleware('permission:patient-similarity.view');
            Route::get('/compare', [PatientSimilarityController::class, 'compare'])
                ->middleware(['permission:patient-similarity.view', 'permission:profiles.view']);
            Route::post('/temporal-compare', [PatientSimilarityController::class, 'temporalCompare'])
                ->middleware(['permission:patient-similarity.view', 'permission:profiles.view', 'throttle:20,1']);
            Route::get('/cohort-profile', [PatientSimilarityController::class, 'cohortProfile'])
                ->middleware('permission:patient-similarity.view');
            Route::post('/expand-cohort', [PatientSimilarityController::class, 'expandCohort'])
                ->middleware('permission:patient-similarity.view');
            Route::post('/compare-cohorts', [PatientSimilarityController::class, 'compareCohorts'])
                ->middleware('permission:patient-similarity.view');
            Route::post('/cross-cohort-search', [PatientSimilarityController::class, 'crossCohortSearch'])
                ->middleware(['permission:patient-similarity.view', 'throttle:30,1']);
            Route::post('/propensity-match', [PatientSimilarityController::class, 'propensityMatch'])
                ->middleware(['permission:patient-similarity.view', 'throttle:5,1']);
            Route::post('/network-fusion', [PatientSimilarityController::class, 'networkFusion'])
                ->middleware(['permission:patient-similarity.compute', 'throttle:2,60']);
            Route::post('/landscape', [PatientSimilarityController::class, 'landscape'])
                ->middleware(['permission:patient-similarity.view', 'throttle:10,1']);
            Route::post('/phenotype-discovery', [PatientSimilarityController::class, 'phenotypeDiscovery'])
                ->middleware(['permission:patient-similarity.compute', 'throttle:10,1']);
        });

        // Negative Control Outcomes
        Route::post('negative-controls/suggest', [NegativeControlController::class, 'suggest'])->middleware('permission:analyses.create');
        Route::post('negative-controls/validate', [NegativeControlController::class, 'validateCandidates'])->middleware('permission:analyses.create');

        // Notification Preferences
        Route::get('user/notification-preferences', [NotificationPreferenceController::class, 'show']);
        Route::put('user/notification-preferences', [NotificationPreferenceController::class, 'update']);

        // Onboarding
        Route::put('user/onboarding', [OnboardingController::class, 'complete']);

        // One-time library-lifecycle notice acknowledgement
        Route::put('user/library-notice', [UserNoticeController::class, 'acknowledgeLibrary']);

        // User Profile
        Route::put('user/profile', [UserProfileController::class, 'update'])
            ->middleware('throttle:10,1');
        Route::post('user/avatar', [UserProfileController::class, 'uploadAvatar'])
            ->middleware('throttle:10,1');
        Route::delete('user/avatar', [UserProfileController::class, 'deleteAvatar'])
            ->middleware('throttle:10,1');
        Route::put('user/theme', [UserProfileController::class, 'updateTheme'])
            ->middleware('throttle:20,1');
        Route::put('user/locale', [UserProfileController::class, 'updateLocale'])
            ->middleware('throttle:20,1');

        // Help & Changelog (§9.12)
        Route::get('/help/{key}', [HelpController::class, 'help']);
        Route::get('/changelog', [HelpController::class, 'changelog']);

        // Care Bundles & Care Gaps
        Route::prefix('care-bundles')->group(function () {
            Route::get('/overlap-rules', [CareGapController::class, 'overlapRules'])
                ->middleware('permission:care-bundles.view');
            Route::get('/population-summary', [CareGapController::class, 'populationSummary'])
                ->middleware('permission:care-bundles.view');

            // CareBundles Workbench — static paths BEFORE /{bundle} wildcard.
            Route::get('/sources', [CareBundleController::class, 'sources'])
                ->middleware(['permission:care-bundles.view', 'throttle:120,1']);
            Route::get('/coverage', [CareBundleController::class, 'coverage'])
                ->middleware(['permission:care-bundles.view', 'throttle:120,1']);
            Route::post('/materialize-all', [CareBundleController::class, 'materializeAll'])
                ->middleware(['permission:care-bundles.materialize', 'throttle:5,1']);
            Route::post('/intersections', [CareBundleController::class, 'intersections'])
                ->middleware(['permission:care-bundles.view', 'throttle:60,1']);
            Route::post('/intersections/to-cohort', [CareBundleController::class, 'intersectionToCohort'])
                ->middleware(['permission:care-bundles.create-cohort', 'throttle:10,1']);
            Route::get('/runs/{run}', [CareBundleController::class, 'run'])
                ->middleware(['permission:care-bundles.view', 'throttle:120,1']);

            Route::get('/', [CareGapController::class, 'index'])->middleware('permission:care-bundles.view');
            Route::post('/', [CareGapController::class, 'store'])->middleware('permission:care-bundles.create');
            Route::get('/{bundle}', [CareGapController::class, 'show'])->middleware('permission:care-bundles.view');
            Route::put('/{bundle}', [CareGapController::class, 'update'])->middleware('permission:care-bundles.create');
            Route::delete('/{bundle}', [CareGapController::class, 'destroy'])->middleware('permission:care-bundles.create');

            Route::get('/{bundle}/measures', [CareGapController::class, 'measures'])->middleware('permission:care-bundles.view');
            Route::post('/{bundle}/measures', [CareGapController::class, 'addMeasure'])->middleware('permission:care-bundles.create');
            Route::delete('/{bundle}/measures/{measure}', [CareGapController::class, 'removeMeasure'])->middleware('permission:care-bundles.create');

            Route::post('/{bundle}/evaluate', [CareGapController::class, 'evaluate'])->middleware('permission:care-bundles.create');
            Route::get('/{bundle}/evaluations', [CareGapController::class, 'evaluations'])->middleware('permission:care-bundles.view');
            Route::get('/{bundle}/evaluations/{evaluation}', [CareGapController::class, 'showEvaluation'])->middleware('permission:care-bundles.view');

            // Workbench per-bundle endpoints (sub-paths won't collide with /{bundle})
            Route::get('/{bundle}/qualifications', [CareBundleController::class, 'qualifications'])
                ->middleware(['permission:care-bundles.view', 'throttle:120,1']);
            Route::get('/{bundle}/runs', [CareBundleController::class, 'runs'])
                ->middleware(['permission:care-bundles.view', 'throttle:120,1']);
            Route::get('/{bundle}/fhir/measure', [CareBundleController::class, 'fhirMeasure'])
                ->middleware(['permission:care-bundles.view', 'throttle:60,1']);
            Route::get('/{bundle}/measures/{measure}/methodology', [CareBundleController::class, 'methodology'])
                ->middleware(['permission:care-bundles.view', 'throttle:60,1'])
                ->where(['bundle' => '[0-9]+', 'measure' => '[0-9]+']);
            Route::get('/{bundle}/measures/{measure}/strata', [CareBundleController::class, 'strata'])
                ->middleware(['permission:care-bundles.view', 'throttle:60,1'])
                ->where(['bundle' => '[0-9]+', 'measure' => '[0-9]+']);
            Route::get('/{bundle}/measures/{measure}/trend', [CareBundleController::class, 'trend'])
                ->middleware(['permission:care-bundles.view', 'throttle:60,1'])
                ->where(['bundle' => '[0-9]+', 'measure' => '[0-9]+']);
            Route::get('/{bundle}/comparison', [CareBundleController::class, 'comparison'])
                ->middleware(['permission:care-bundles.view', 'throttle:60,1'])
                ->where('bundle', '[0-9]+');
            Route::get('/{bundle}/measures/{measure}/roster', [CareBundleController::class, 'roster'])
                ->middleware(['permission:care-bundles.view', 'throttle:60,1'])
                ->where(['bundle' => '[0-9]+', 'measure' => '[0-9]+']);
            Route::post('/{bundle}/measures/{measure}/roster/to-cohort', [CareBundleController::class, 'rosterToCohort'])
                ->middleware(['permission:care-bundles.create-cohort', 'throttle:10,1'])
                ->where(['bundle' => '[0-9]+', 'measure' => '[0-9]+']);
            Route::post('/{bundle}/materialize', [CareBundleController::class, 'materialize'])
                ->middleware(['permission:care-bundles.materialize', 'throttle:30,1']);
        });

        // VSAC reference library — CMS value sets + OMOP crosswalk (read-only)
        Route::prefix('vsac')->middleware(['permission:vocabulary.view', 'throttle:120,1'])->group(function () {
            Route::get('/value-sets', [VsacController::class, 'valueSets']);
            Route::get('/value-sets/{oid}', [VsacController::class, 'valueSet'])
                ->where('oid', '[0-9.]+');
            Route::get('/value-sets/{oid}/codes', [VsacController::class, 'codes'])
                ->where('oid', '[0-9.]+');
            Route::get('/value-sets/{oid}/omop-concepts', [VsacController::class, 'omopConcepts'])
                ->where('oid', '[0-9.]+');
            Route::get('/measures', [VsacController::class, 'measures']);
            Route::get('/measures/topics', [VsacController::class, 'measureTopics']);
            Route::get('/measures/{cms_id}', [VsacController::class, 'measure'])
                ->where('cms_id', 'CMS[0-9]+v[0-9]+');
        });

        // Population Characterization (Tier 3 — PC001–PC006)
        Route::get('/population-insights/catalogue', [PopulationCharacterizationController::class, 'catalogue'])->middleware('permission:analyses.view');
        Route::prefix('sources/{source}/population-insights')->group(function () {
            Route::get('/', [PopulationCharacterizationController::class, 'index'])->middleware('permission:analyses.view');
            Route::post('/run', [PopulationCharacterizationController::class, 'run'])->middleware('permission:analyses.run');
            Route::get('/{analysisId}', [PopulationCharacterizationController::class, 'show'])->middleware('permission:analyses.view');
        });

        // Network Analytics (Tier 4)
        Route::prefix('network')->group(function () {
            Route::get('/analyses', [NetworkAnalysisController::class, 'index'])->middleware('permission:analyses.view');
            Route::get('/analyses/{analysisId}', [NetworkAnalysisController::class, 'show'])->middleware('permission:analyses.view');
            Route::post('/run', [NetworkAnalysisController::class, 'run'])->middleware('permission:analyses.run');
            Route::get('/summary', [NetworkAnalysisController::class, 'summary'])->middleware('permission:analyses.view');
        });

        // Abby AI
        Route::prefix('abby')->group(function () {
            Route::post('build-cohort', [AbbyAiController::class, 'buildCohort'])->middleware('permission:abby.use');
            Route::post('create-cohort', [AbbyAiController::class, 'createCohort'])->middleware('permission:abby.use');
            Route::post('chat', [AbbyAiController::class, 'chat'])->middleware('permission:abby.use');
            Route::post('chat/stream', [AbbyAiController::class, 'chatStream'])->middleware('permission:abby.use');
            Route::post('suggest-criteria', [AbbyAiController::class, 'suggestCriteria'])->middleware('permission:abby.use');
            Route::post('explain', [AbbyAiController::class, 'explain'])->middleware('permission:abby.use');
            Route::post('refine', [AbbyAiController::class, 'refine'])->middleware('permission:abby.use');
            Route::post('suggest-protocol', [AbbyAiController::class, 'suggestProtocol'])->middleware('permission:abby.use');
        });

        // Data Interrogation (Abby Analytics)
        Route::post('data-interrogation/ask', [DataInterrogationController::class, 'ask'])
            ->middleware('permission:analyses.view');

        // Abby Conversations (persistence)
        Route::apiResource('abby/conversations', AbbyConversationController::class)
            ->only(['index', 'show'])
            ->middleware('permission:abby.view');
        Route::apiResource('abby/conversations', AbbyConversationController::class)
            ->only(['store', 'destroy'])
            ->middleware('permission:abby.use');

        // Abby User Profile
        Route::prefix('abby/profile')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
            Route::get('/', [AbbyProfileController::class, 'show'])->middleware('permission:abby.view');
            Route::put('/', [AbbyProfileController::class, 'update'])->middleware('permission:abby.use');
            Route::post('/reset', [AbbyProfileController::class, 'reset'])->middleware('permission:abby.use');
        });

        // Circe Cohort Compiler
        Route::prefix('circe')->group(function () {
            Route::post('/compile', [CirceController::class, 'compile'])->middleware('permission:cohorts.view');
            Route::post('/validate', [CirceController::class, 'validate'])->middleware('permission:cohorts.view');
            Route::post('/render', [CirceController::class, 'render'])->middleware('permission:cohorts.view');
        });

        // Cohort Diagnostics (R Plumber proxy)
        Route::prefix('cohort-diagnostics')->group(function () {
            Route::post('/run', [CohortDiagnosticsController::class, 'run'])->middleware('permission:cohorts.generate');
        });

        // StudyAgent AI Assistant
        Route::prefix('study-agent')->group(function () {
            // Reads — phenotype search and AI helpers that don't generate persisted artifacts
            Route::middleware(['permission:studies.view', 'throttle:60,1'])->group(function () {
                Route::get('/health', [StudyAgentController::class, 'health']);
                Route::get('/tools', [StudyAgentController::class, 'tools']);
                Route::get('/services', [StudyAgentController::class, 'services']);
                Route::get('/community-workbench-sdk/demo', [StudyAgentController::class, 'communityWorkbenchSdkDemo']);
                Route::post('/phenotype/search', [StudyAgentController::class, 'phenotypeSearch']);
                Route::post('/intent/split', [StudyAgentController::class, 'intentSplit']);
            });

            // Mutations / AI generation — keep tight throttle to protect 120-second LLM calls
            Route::middleware(['permission:studies.create', 'throttle:10,1'])->group(function () {
                Route::post('/phenotype/recommend', [StudyAgentController::class, 'phenotypeRecommend']);
                Route::post('/phenotype/improve', [StudyAgentController::class, 'phenotypeImprove']);
                Route::post('/cohort/lint', [StudyAgentController::class, 'cohortLint']);
                Route::post('/concept-set/review', [StudyAgentController::class, 'conceptSetReview']);
                Route::post('/lint-cohort', [StudyAgentController::class, 'lintCohortCombined']);
                Route::post('/recommend-phenotypes', [StudyAgentController::class, 'recommendPhenotypes']);
            });
        });

        // FinnGen SP1 Runtime Foundation routes (replaces /study-agent/finngen-*)
        Route::prefix('finngen')->group(function () {
            // Runs
            Route::get('/runs', [RunController::class, 'index'])
                ->middleware('permission:analyses.view');
            Route::post('/runs', [RunController::class, 'store'])
                ->middleware(['permission:analyses.run', 'finngen.idempotency', 'throttle:10,1']);
            Route::get('/runs/{run}', [RunController::class, 'show'])
                ->middleware('permission:analyses.view');
            Route::post('/runs/{run}/cancel', [RunController::class, 'cancel'])
                ->middleware('permission:analyses.run');
            Route::post('/runs/{run}/pin', [RunController::class, 'pin'])
                ->middleware('permission:analyses.view');
            Route::delete('/runs/{run}/pin', [RunController::class, 'unpin'])
                ->middleware('permission:analyses.view');

            // Artifacts — signed URL + RBAC
            Route::get('/runs/{run}/artifacts/{key}', [ArtifactController::class, 'show'])
                ->middleware(['permission:analyses.view', 'signed'])
                ->name('finngen.runs.artifact');

            // Sync reads (ROMOPAPI + HADES Extras proxies)
            Route::prefix('sync')->middleware(['permission:analyses.view', 'throttle:60,1'])->group(function () {
                Route::get('/romopapi/code-counts', [SyncReadController::class, 'romopapiCodeCounts']);
                Route::get('/romopapi/relationships', [SyncReadController::class, 'romopapiRelationships']);
                Route::get('/romopapi/ancestors', [SyncReadController::class, 'romopapiAncestors']);
                Route::get('/hades/overlap', [SyncReadController::class, 'hadesOverlap']);
                Route::get('/hades/demographics', [SyncReadController::class, 'hadesDemographics']);
                Route::get('/hades/counts', [SyncReadController::class, 'hadesCounts']);
            });

            // Analysis module registry
            Route::get('/analyses/modules', [AnalysisModuleController::class, 'index'])
                ->middleware('permission:analyses.view');
            Route::get('/analyses/modules/{key}', [AnalysisModuleController::class, 'show'])
                ->middleware('permission:analyses.view');

            // Code Explorer (SP2)
            Route::prefix('code-explorer')->group(function () {
                Route::get('/source-readiness', [CodeExplorerController::class, 'sourceReadiness'])
                    ->middleware('permission:finngen.code-explorer.view');
                Route::get('/concepts', [CodeExplorerController::class, 'concepts'])
                    ->middleware(['permission:finngen.code-explorer.view', 'throttle:120,1']);
                Route::get('/counts', [CodeExplorerController::class, 'counts'])
                    ->middleware(['permission:finngen.code-explorer.view', 'throttle:60,1']);
                Route::get('/relationships', [CodeExplorerController::class, 'relationships'])
                    ->middleware(['permission:finngen.code-explorer.view', 'throttle:60,1']);
                Route::get('/ancestors', [CodeExplorerController::class, 'ancestors'])
                    ->middleware(['permission:finngen.code-explorer.view', 'throttle:60,1']);
                Route::post('/report', [CodeExplorerController::class, 'createReport'])
                    ->middleware(['permission:finngen.code-explorer.view', 'finngen.idempotency', 'throttle:10,1']);
                Route::post('/initialize-source', [CodeExplorerController::class, 'initializeSource'])
                    ->middleware(['permission:finngen.code-explorer.setup', 'finngen.idempotency', 'throttle:10,1']);
            });

            // SP4 Phase A — Cohort Workbench session storage
            Route::prefix('workbench')->group(function () {
                Route::get('/sessions', [WorkbenchSessionController::class, 'index'])
                    ->middleware('permission:finngen.workbench.use');
                Route::post('/sessions', [WorkbenchSessionController::class, 'store'])
                    ->middleware(['permission:finngen.workbench.use', 'throttle:60,1']);
                Route::get('/sessions/{session}', [WorkbenchSessionController::class, 'show'])
                    ->middleware('permission:finngen.workbench.use');
                Route::patch('/sessions/{session}', [WorkbenchSessionController::class, 'update'])
                    ->middleware(['permission:finngen.workbench.use', 'throttle:120,1']);
                Route::delete('/sessions/{session}', [WorkbenchSessionController::class, 'destroy'])
                    ->middleware('permission:finngen.workbench.use');
                // SP4 Phase B.3 — sync preview-counts (compiles tree, hits Darkstar)
                Route::post('/preview-counts', [WorkbenchSessionController::class, 'previewCounts'])
                    ->middleware(['permission:finngen.workbench.use', 'throttle:60,1']);
                // SP4 Phase D — match wrapper (dispatches finngen.cohort.match async)
                Route::post('/match', [WorkbenchSessionController::class, 'matchCohort'])
                    ->middleware(['permission:finngen.workbench.use', 'finngen.idempotency', 'throttle:10,1']);
                // SP4 Polish 2 — materialize tree → new cohort_definition + cohort rows
                Route::post('/materialize', [WorkbenchSessionController::class, 'materializeCohort'])
                    ->middleware(['permission:finngen.workbench.use', 'finngen.idempotency', 'throttle:10,1']);
                // SP4 Phase D.3 — promote a succeeded cohort.match run's phantom
                // matched cohort into a first-class cohort_definition (idempotent).
                Route::post('/promote-match', [WorkbenchSessionController::class, 'promoteMatchedCohort'])
                    ->middleware(['permission:finngen.workbench.use', 'finngen.idempotency', 'throttle:10,1']);
                // SP4 Phase E — Atlas import (reuses admin AtlasDiscoveryService +
                // AtlasCohortImportService via the active WebApiRegistry row).
                Route::get('/atlas/cohorts', [WorkbenchSessionController::class, 'listAtlasCohorts'])
                    ->middleware(['permission:finngen.workbench.use', 'throttle:30,1']);
                Route::post('/atlas/import', [WorkbenchSessionController::class, 'importAtlasCohorts'])
                    ->middleware(['permission:finngen.workbench.use', 'finngen.idempotency', 'throttle:10,1']);
            });

            // SP4 Genomics #1 — FinnGen curated endpoint library browser
            Route::prefix('endpoints')->group(function () {
                Route::get('/', [EndpointBrowserController::class, 'index'])
                    ->middleware(['permission:finngen.workbench.use', 'throttle:120,1']);
                Route::get('/stats', [EndpointBrowserController::class, 'stats'])
                    ->middleware(['permission:finngen.workbench.use', 'throttle:60,1']);
                Route::get('/{name}', [EndpointBrowserController::class, 'show'])
                    ->middleware(['permission:finngen.workbench.use', 'throttle:120,1']);
                // Genomics #2 — materialize this endpoint against a source CDM
                Route::post('/{name}/generate', [EndpointBrowserController::class, 'generate'])
                    ->middleware(['permission:finngen.workbench.use', 'finngen.idempotency', 'throttle:10,1']);
                // Phase 15 (GENOMICS-03) — GWAS dispatch (single-POST auto-chain) + eligible controls picker
                Route::post('/{name}/gwas', [EndpointBrowserController::class, 'gwas'])
                    ->middleware(['permission:finngen.workbench.use', 'finngen.idempotency', 'throttle:10,1']);
                Route::get('/{name}/eligible-controls', [EndpointBrowserController::class, 'eligibleControls'])
                    ->middleware(['permission:finngen.workbench.use', 'throttle:60,1']);
                // Phase 17 (GENOMICS-07) — compute PRS for (endpoint × source × PGS score)
                Route::post('/{name}/prs', [EndpointBrowserController::class, 'prs'])
                    ->middleware(['permission:finngen.prs.compute', 'finngen.idempotency', 'throttle:10,1']);
                // Phase 18 (GENOMICS-09/10/11) — Risteys-style endpoint profile
                Route::post('/{name}/profile', [EndpointBrowserController::class, 'profile'])
                    ->middleware(['permission:finngen.endpoint_profile.compute', 'finngen.idempotency', 'throttle:10,1']);
                Route::get('/{name}/profile', [EndpointBrowserController::class, 'showProfile'])
                    ->middleware(['permission:finngen.endpoint_profile.view', 'finngen.endpoint_profile_access', 'throttle:120,1']);
            });

            // Phase 16 (GENOMICS-04) — PheWeb-lite Manhattan + regional views
            Route::get('/runs/{run}/manhattan', [GwasManhattanController::class, 'show'])
                ->middleware(['permission:finngen.workbench.use', 'throttle:120,1'])
                ->name('finngen.runs.manhattan');
            Route::get('/runs/{run}/manhattan/region', [GwasManhattanController::class, 'region'])
                ->middleware(['permission:finngen.workbench.use', 'throttle:120,1'])
                ->name('finngen.runs.manhattan.region');
            // Phase 16-03 (GENOMICS-04) — Top-variants endpoint for PheWeb-lite variants table
            Route::get('/runs/{run}/top-variants', [GwasTopVariantsController::class, 'index'])
                ->middleware(['permission:finngen.workbench.use', 'throttle:120,1'])
                ->name('finngen.runs.top-variants');
        });

        // Phase 16 (GENOMICS-04) — GENCODE gene-track reference data
        Route::prefix('gencode')->group(function () {
            Route::get('/genes', [GencodeController::class, 'index'])
                ->middleware(['permission:cohorts.view', 'throttle:120,1'])
                ->name('gencode.genes');
        });

        // Jupyter workbench
        Route::prefix('jupyter')->group(function () {
            // Authenticated endpoints (researcher, data-steward, admin, super-admin — NOT viewer)
            Route::middleware(['role:researcher|data-steward|admin|super-admin', 'throttle:10,1'])
                ->group(function () {
                    Route::get('/health', [JupyterController::class, 'health']);
                    Route::get('/workspace', [JupyterController::class, 'workspace']);
                    Route::post('/session', [JupyterController::class, 'session']);
                    Route::delete('/session', [JupyterController::class, 'destroySession']);
                });

            // Hub-to-Laravel endpoints (authenticated via X-Hub-Api-Key header, no Sanctum)
            Route::withoutMiddleware(['auth:sanctum'])
                ->middleware(['throttle:60,1'])
                ->group(function () {
                    Route::post('/audit', [JupyterController::class, 'audit']);
                });
        });

        // Publication / Export
        Route::get('publish/drafts', [PublicationController::class, 'listDrafts'])->middleware('permission:publish.view');
        Route::post('publish/drafts', [PublicationController::class, 'createDraft'])->middleware('permission:publish.create');
        Route::get('publish/drafts/{draft}', [PublicationController::class, 'showDraft'])->middleware('permission:publish.view');
        Route::patch('publish/drafts/{draft}', [PublicationController::class, 'updateDraft'])->middleware(['permission:publish.create', 'abilities:publications.update']);
        Route::delete('publish/drafts/{draft}', [PublicationController::class, 'deleteDraft'])->middleware('permission:publish.create');
        Route::get('publish/drafts/{draft}/snapshots', [PublicationController::class, 'listSnapshots'])->middleware('permission:publish.view');
        Route::post('publish/drafts/{draft}/snapshots', [PublicationController::class, 'createSnapshot'])->middleware(['permission:publish.create', 'abilities:publications.update']);
        Route::post('publish/drafts/{draft}/snapshots/{snapshot}/revert', [PublicationController::class, 'revertSnapshot'])->middleware('permission:publish.create');
        Route::post('publish/narrative', [PublicationController::class, 'narrative'])->middleware('permission:publish.create');
        Route::post('publish/export', [PublicationController::class, 'export'])->middleware('permission:publish.export');
        Route::post('publish/report-bundles/export', [PublicationController::class, 'exportReportBundle'])->middleware('permission:publish.export');
        Route::post('publish/report-bundles/import', [PublicationController::class, 'importReportBundle'])->middleware('permission:publish.create');

        // Publish Agent (C.1 — Phase 1: auth:sanctum only; no permission: middleware — see C3 Phase 2)
        Route::post('publish/drafts/{draft}/agent/sessions', [PublishAgentController::class, 'start'])->middleware(['permission:publish.create', 'throttle:20,1']);
        Route::post('publish/drafts/{draft}/agent/sessions/{agentSession}/messages', [PublishAgentController::class, 'message'])->middleware(['permission:publish.create', 'throttle:30,1']);
        Route::get('publish/drafts/{draft}/agent/sessions/{agentSession}/snapshot', [PublishAgentController::class, 'snapshot'])->middleware('permission:publish.view');
        Route::post('publish/drafts/{draft}/agent/sessions/{agentSession}/ingest', [PublishAgentController::class, 'ingest'])->middleware(['permission:publish.create', 'throttle:120,1']);
        Route::post('publish/drafts/{draft}/agent/sessions/{agentSession}/approve', [PublishAgentController::class, 'approve'])->middleware(['permission:publish.create', 'throttle:60,1']);

        // ETL Tools
        Route::prefix('etl')->group(function () {
            // WhiteRabbit Database Profiler
            Route::post('/scan', [WhiteRabbitController::class, 'scan'])
                ->middleware('permission:profiler.scan');
            Route::get('/scan/health', [WhiteRabbitController::class, 'health'])->middleware('permission:etl.view');

            // Synthea Data Generation
            Route::post('/synthea/generate', [SyntheaController::class, 'generate'])->middleware('permission:etl.create');
            Route::get('/synthea/status', [SyntheaController::class, 'status'])->middleware('permission:etl.view');

            // FHIR → CDM Conversion
            Route::post('/fhir/ingest', [FhirToCdmController::class, 'ingest'])->middleware('permission:etl.create');
            Route::post('/fhir/batch', [FhirToCdmController::class, 'batch'])->middleware('permission:etl.create');
            Route::get('/fhir/health', [FhirToCdmController::class, 'health'])->middleware('permission:etl.view');

        });

        // Source Profiler (persisted WhiteRabbit scans)
        // Uses 'scan-profiles' to avoid collision with patient profiles at sources/{source}/profiles/{personId}
        // Cross-source/project scan comparison (global profile IDs, any source/project).
        Route::get('scan-profiles/compare', [SourceProfilerController::class, 'compareCross'])
            ->middleware('permission:profiler.view');

        Route::prefix('sources/{source}/scan-profiles')->group(function () {
            Route::get('/', [SourceProfilerController::class, 'index'])
                ->middleware('permission:profiler.view');
            Route::get('/compare', [SourceProfilerController::class, 'compare'])
                ->middleware('permission:profiler.view');
            Route::post('/scan', [SourceProfilerController::class, 'scan'])
                ->middleware(['permission:profiler.scan', 'throttle:3,10']);
            Route::post('/scan-async', [SourceProfilerController::class, 'scanAsync'])
                ->middleware(['permission:profiler.scan', 'throttle:3,10']);
            Route::get('/scan-progress/{scanId}', [SourceProfilerController::class, 'scanProgress'])
                ->middleware('permission:profiler.scan');
            Route::post('/scan-complete/{scanId}', [SourceProfilerController::class, 'scanComplete'])
                ->middleware('permission:profiler.scan');
            Route::get('/{profile}', [SourceProfilerController::class, 'show'])
                ->middleware('permission:profiler.view')
                ->where('profile', '[0-9]+');
            Route::delete('/{profile}', [SourceProfilerController::class, 'destroy'])
                ->middleware('permission:profiler.delete')
                ->where('profile', '[0-9]+');
        });

        // Aqueduct ETL Mapping Designer
        Route::prefix('etl-projects')->group(function () {
            Route::get('/', [EtlProjectController::class, 'index'])
                ->middleware('permission:etl.view');
            Route::post('/', [EtlProjectController::class, 'store'])
                ->middleware('permission:etl.create');
            Route::post('/{project}/suggest', [EtlProjectController::class, 'suggest'])
                ->middleware(['permission:etl.create', 'throttle:3,10'])
                ->where('project', '[0-9]+');
            Route::get('/{project}', [EtlProjectController::class, 'show'])
                ->middleware('permission:etl.view')
                ->where('project', '[0-9]+');
            Route::put('/{project}', [EtlProjectController::class, 'update'])
                ->middleware('permission:etl.create')
                ->where('project', '[0-9]+');
            Route::delete('/{project}', [EtlProjectController::class, 'destroy'])
                ->middleware('permission:etl.delete')
                ->where('project', '[0-9]+');

            // Table mappings
            Route::get('/{project}/table-mappings', [EtlProjectController::class, 'tableMappings'])
                ->middleware('permission:etl.view');
            Route::post('/{project}/table-mappings', [EtlProjectController::class, 'storeTableMapping'])
                ->middleware('permission:etl.create');
            Route::put('/{project}/table-mappings/{mapping}', [EtlProjectController::class, 'updateTableMapping'])
                ->middleware('permission:etl.create');
            Route::delete('/{project}/table-mappings/{mapping}', [EtlProjectController::class, 'destroyTableMapping'])
                ->middleware('permission:etl.create');

            // Field mappings
            Route::post('/{project}/table-mappings/{mapping}/suggest-fields', [EtlFieldMappingController::class, 'suggestFields'])
                ->middleware(['permission:etl.view', 'throttle:5,10']);
            Route::get('/{project}/table-mappings/{mapping}/fields', [EtlFieldMappingController::class, 'index'])
                ->middleware('permission:etl.view');
            Route::put('/{project}/table-mappings/{mapping}/fields', [EtlFieldMappingController::class, 'bulkUpsert'])
                ->middleware('permission:etl.create');

            // Export endpoints
            Route::get('/{project}/export/markdown', [EtlProjectController::class, 'exportMarkdown'])
                ->middleware('permission:etl.export')
                ->where('project', '[0-9]+');
            Route::get('/{project}/export/sql', [EtlProjectController::class, 'exportSql'])
                ->middleware('permission:etl.export')
                ->where('project', '[0-9]+');
            Route::get('/{project}/export/json', [EtlProjectController::class, 'exportJson'])
                ->middleware('permission:etl.export')
                ->where('project', '[0-9]+');
        });

        // Strategus Study Orchestration
        Route::prefix('strategus')->group(function () {
            Route::post('/execute', [StrategusController::class, 'execute'])->middleware('permission:analyses.run');
            Route::post('/validate', [StrategusController::class, 'validate'])->middleware('permission:analyses.create');
            Route::get('/modules', [StrategusController::class, 'modules'])->middleware('permission:analyses.view');
        });

        // HADES / OHDSI runtime capabilities
        Route::prefix('hades')->group(function () {
            Route::get('/packages', [HadesCapabilityController::class, 'packages'])->middleware('permission:analyses.view');
        });

        // Arachne Federated Execution
        Route::prefix('arachne')->middleware('permission:studies.execute')->group(function () {
            Route::get('/nodes', [ArachneController::class, 'nodes']);
            Route::post('/distribute', [ArachneController::class, 'distribute']);
            Route::get('/studies/{study}/status', [ArachneController::class, 'status']);
            Route::get('/studies/{study}/results/{execution}', [ArachneController::class, 'results']);
        });

        // Phenotype Library
        Route::prefix('phenotype-library')->group(function () {
            Route::get('/', [PhenotypeLibraryController::class, 'index'])->middleware('permission:cohorts.view');
            Route::get('/stats', [PhenotypeLibraryController::class, 'stats'])->middleware('permission:cohorts.view');
            Route::get('/domains', [PhenotypeLibraryController::class, 'domains'])->middleware('permission:cohorts.view');
            Route::get('/{cohortId}', [PhenotypeLibraryController::class, 'show'])->middleware('permission:cohorts.view');
            Route::post('/{cohortId}/import', [PhenotypeLibraryController::class, 'import'])->middleware('permission:cohorts.create');
        });

        // ── Admin panel (requires admin or super-admin role) ───────────────
        Route::prefix('admin')->middleware('role:admin|super-admin')->group(function () {

            // ── User management ───────────────────────────────────────────
            Route::get('/users', [UserController::class, 'index']);
            Route::post('/users', [UserController::class, 'store']);
            Route::get('/users/roles', [UserController::class, 'roles']);
            Route::get('/users/{user}', [UserController::class, 'show']);
            Route::put('/users/{user}', [UserController::class, 'update']);
            Route::delete('/users/{user}', [UserController::class, 'destroy']);
            Route::put('/users/{user}/roles', [UserController::class, 'syncRoles']);
            Route::get('/users/{user}/audit', [UserAuditController::class, 'forUser']);
            Route::post('/users/broadcast-email', [UserController::class, 'broadcastEmail'])->middleware('role:super-admin');

            // ── User Audit Log ─────────────────────────────────────────────
            Route::prefix('user-audit')->group(function () {
                Route::get('/', [UserAuditController::class, 'index']);
                Route::get('/summary', [UserAuditController::class, 'summary']);
            });

            // ── Role & permission management (super-admin only) ────────────
            Route::middleware('role:super-admin')->group(function () {
                Route::get('/roles', [RoleController::class, 'index']);
                Route::post('/roles', [RoleController::class, 'store']);
                Route::get('/roles/permissions', [RoleController::class, 'permissions']);
                Route::get('/roles/{role}', [RoleController::class, 'show']);
                Route::put('/roles/{role}', [RoleController::class, 'update']);
                Route::delete('/roles/{role}', [RoleController::class, 'destroy']);
            });

            // ── Auth provider configuration (super-admin only) ────────────
            Route::middleware('role:super-admin')->prefix('auth-providers')->group(function () {
                Route::get('/', [AuthProviderController::class, 'index']);
                Route::get('/{providerType}', [AuthProviderController::class, 'show']);
                Route::put('/{providerType}', [AuthProviderController::class, 'update']);
                Route::post('/{providerType}/enable', [AuthProviderController::class, 'enable']);
                Route::post('/{providerType}/disable', [AuthProviderController::class, 'disable']);
                Route::post('/{providerType}/test', [AuthProviderController::class, 'test']);
            });

            // ── AI provider configuration (super-admin only) ──────────────
            Route::middleware('role:super-admin')->prefix('ai-providers')->group(function () {
                Route::get('/', [AiProviderController::class, 'index']);
                Route::get('/{type}', [AiProviderController::class, 'show']);
                Route::put('/{type}', [AiProviderController::class, 'update']);
                Route::post('/{type}/enable', [AiProviderController::class, 'enable']);
                Route::post('/{type}/disable', [AiProviderController::class, 'disable']);
                Route::post('/{type}/activate', [AiProviderController::class, 'activate']);
                Route::post('/{type}/test', [AiProviderController::class, 'test']);
            });

            // ── AI agent toggle (super-admin only) ───────────────────────
            Route::middleware('role:super-admin')->prefix('ai-agents')->group(function () {
                Route::get('/', [AgentSettingsController::class, 'show']);
                Route::put('/', [AgentSettingsController::class, 'update']);
            });

            // ── Abby provider profile and behavior policy (super-admin only) ──
            Route::middleware('role:super-admin')->prefix('abby-ai')->group(function () {
                Route::get('/', [AbbyProviderPolicyController::class, 'show']);
                Route::post('/profiles', [AbbyProviderPolicyController::class, 'storeProfile']);
                Route::put('/profiles/{profileId}', [AbbyProviderPolicyController::class, 'updateProfile']);
                Route::post('/profiles/{profileId}/archive', [AbbyProviderPolicyController::class, 'archiveProfile']);
                Route::delete('/profiles/{profileId}', [AbbyProviderPolicyController::class, 'destroyProfile']);
                Route::put('/surfaces/{surface}', [AbbyProviderPolicyController::class, 'updateSurfacePolicy']);
                Route::post('/simulate-route', [AbbyProviderPolicyController::class, 'simulate']);
            });

            // ── WebAPI registry (admin+) ──────────────────────────────────
            Route::prefix('webapi-registries')->group(function () {
                Route::get('/', [WebApiRegistryController::class, 'index']);
                Route::post('/', [WebApiRegistryController::class, 'store']);
                Route::get('/{registry}', [WebApiRegistryController::class, 'show']);
                Route::put('/{registry}', [WebApiRegistryController::class, 'update']);
                Route::delete('/{registry}', [WebApiRegistryController::class, 'destroy']);
                Route::post('/{registry}/sync', [WebApiRegistryController::class, 'sync']);
            });

            // ── Atlas Migration Wizard (admin+) ──────────────────────────
            Route::prefix('atlas-migration')->group(function () {
                Route::post('/test-connection', [AtlasMigrationController::class, 'testConnection']);
                Route::post('/discover', [AtlasMigrationController::class, 'discover']);
                Route::post('/start', [AtlasMigrationController::class, 'start']);
                Route::get('/history', [AtlasMigrationController::class, 'history']);
                Route::get('/{migration}/status', [AtlasMigrationController::class, 'status']);
                Route::post('/{migration}/retry', [AtlasMigrationController::class, 'retry']);
            });

            // ── System health (admin+) ────────────────────────────────────
            Route::get('/system-health', [SystemHealthController::class, 'index']);
            Route::get('/system-health/{key}', [SystemHealthController::class, 'show']);

            // ── LiveKit configuration (super-admin only) ──────────────────
            Route::middleware('role:super-admin')->prefix('livekit-config')->group(function () {
                Route::get('/', [LiveKitConfigController::class, 'show']);
                Route::put('/', [LiveKitConfigController::class, 'update']);
                Route::post('/test', [LiveKitConfigController::class, 'test']);
            });

            // ── ChromaDB Studio (admin+) ──────────────────────────────────
            Route::prefix('chroma-studio')->group(function () {
                Route::get('/collections', [ChromaStudioController::class, 'collections']);
                Route::get('/collections/{name}/overview', [ChromaStudioController::class, 'collectionOverview']);
                Route::post('/query', [ChromaStudioController::class, 'query']);
                Route::post('/ingest-docs', [ChromaStudioController::class, 'ingestDocs']);
                Route::post('/ingest-clinical', [ChromaStudioController::class, 'ingestClinical']);
                Route::post('/promote-faq', [ChromaStudioController::class, 'promoteFaq']);
                Route::post('/ingest-ohdsi-papers', [ChromaStudioController::class, 'ingestOhdsiPapers']);
                Route::post('/ingest-ohdsi-knowledge', [ChromaStudioController::class, 'ingestOhdsiKnowledge']);
                Route::post('/ingest-textbooks', [ChromaStudioController::class, 'ingestTextbooks']);
                Route::post('/collections/{name}/project', [ChromaStudioController::class, 'projectCollection']);
                Route::get('/collections/{name}/projection-search', [ChromaStudioController::class, 'searchProjectionPoints']);
                Route::get('/collections/{name}/projection-point', [ChromaStudioController::class, 'projectionPoint']);
            });

            // ── Vocabulary management (super-admin only) ──────────────────
            Route::middleware('role:super-admin')->prefix('vocabulary')->group(function () {
                Route::get('/imports', [AdminVocabularyController::class, 'index']);
                Route::post('/upload', [AdminVocabularyController::class, 'upload']);
                Route::get('/imports/{vocabularyImport}', [AdminVocabularyController::class, 'show']);
                Route::delete('/imports/{vocabularyImport}', [AdminVocabularyController::class, 'destroy']);
            });

            // ── FHIR EHR Connections (super-admin only) ──────────────────
            Route::middleware('role:super-admin')->prefix('fhir-connections')->group(function () {
                Route::get('/', [FhirConnectionController::class, 'index']);
                Route::post('/', [FhirConnectionController::class, 'store']);
                Route::get('/{fhirConnection}', [FhirConnectionController::class, 'show']);
                Route::put('/{fhirConnection}', [FhirConnectionController::class, 'update']);
                Route::delete('/{fhirConnection}', [FhirConnectionController::class, 'destroy']);
                Route::post('/{fhirConnection}/test', [FhirConnectionController::class, 'testConnection']);
                Route::post('/{fhirConnection}/sync', [FhirConnectionController::class, 'startSync']);
                Route::get('/{fhirConnection}/sync-runs', [FhirConnectionController::class, 'syncRuns']);
                Route::get('/{fhirConnection}/sync-runs/{syncRun}', [FhirConnectionController::class, 'syncRunDetail']);
            });

            // ── FHIR Sync Dashboard (super-admin only) ──────────────────
            Route::middleware('role:super-admin')
                ->get('/fhir-sync/dashboard', [FhirConnectionController::class, 'syncDashboard']);

            // ── PACS Connections (super-admin only) ───────────────────────
            Route::middleware('role:super-admin')->prefix('pacs-connections')->group(function () {
                Route::get('/', [PacsConnectionController::class, 'index']);
                Route::post('/', [PacsConnectionController::class, 'store']);
                Route::get('/{pacsConnection}', [PacsConnectionController::class, 'show']);
                Route::put('/{pacsConnection}', [PacsConnectionController::class, 'update']);
                Route::delete('/{pacsConnection}', [PacsConnectionController::class, 'destroy']);
                Route::post('/{pacsConnection}/test', [PacsConnectionController::class, 'test']);
                Route::post('/{pacsConnection}/refresh-stats', [PacsConnectionController::class, 'refreshStats']);
                Route::get('/{pacsConnection}/studies', [PacsConnectionController::class, 'studies']);
                Route::post('/{pacsConnection}/set-default', [PacsConnectionController::class, 'setDefault']);
            });

            // ── Solr Admin (super-admin only) ──────────────────────────
            Route::middleware('role:super-admin')->prefix('solr')->group(function () {
                Route::get('/status', [SolrAdminController::class, 'status']);
                Route::post('/reindex/{core}', [SolrAdminController::class, 'reindex']);
                Route::post('/reindex-all', [SolrAdminController::class, 'reindexAll']);
                Route::post('/clear/{core}', [SolrAdminController::class, 'clear']);
            });

            // ── Library admin surface (Phase D §6.6 — super-admin only) ─
            Route::middleware('role:super-admin')->prefix('library')->group(function () {
                Route::get('/', [LibraryController::class, 'index']);
                Route::post('/bulk-delete', [LibraryController::class, 'bulkDelete']);
                Route::post('/reassign', [LibraryController::class, 'reassign']);
                Route::post('/restore', [LibraryController::class, 'restore']);
                Route::post('/purge-now', [LibraryController::class, 'purgeNow']);
            });
        });
    });
});

// ── Phase 15: Genomics ────────────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::prefix('genomics')->group(function () {
        Route::get('/stats', [GenomicsController::class, 'stats'])->middleware('permission:genomics.view');

        // VCF / MAF uploads
        Route::get('/uploads', [GenomicsController::class, 'indexUploads'])->middleware('permission:genomics.view');
        Route::post('/uploads', [GenomicsController::class, 'uploadFile'])->middleware('permission:genomics.upload');
        Route::get('/uploads/{upload}', [GenomicsController::class, 'showUpload'])->middleware('permission:genomics.view');
        Route::delete('/uploads/{upload}', [GenomicsController::class, 'destroyUpload'])->middleware('permission:genomics.delete');
        Route::post('/uploads/{upload}/match-persons', [GenomicsController::class, 'matchPersons'])->middleware('permission:genomics.run');
        Route::post('/uploads/{upload}/import', [GenomicsController::class, 'importToOmop'])->middleware('permission:genomics.run');

        // Analysis suite
        Route::get('/analysis/survival', [GenomicsController::class, 'survivalAnalysis'])->middleware('permission:genomics.view');
        Route::get('/analysis/treatment-matrix', [GenomicsController::class, 'treatmentMatrix'])->middleware('permission:genomics.view');
        Route::get('/analysis/characterization', [GenomicsController::class, 'characterization'])->middleware('permission:genomics.view');

        // Tumor Board
        Route::get('/tumor-board/{personId}', [GenomicsController::class, 'tumorBoard'])->middleware('permission:genomics.view');

        // Variants
        Route::get('/variants', [GenomicsController::class, 'indexVariants'])->middleware('permission:genomics.view');
        Route::get('/variants/{variant}', [GenomicsController::class, 'showVariant'])->middleware('permission:genomics.view');

        // ClinVar reference database
        Route::get('/clinvar/status', [GenomicsController::class, 'clinvarStatus'])->middleware('permission:genomics.view');
        Route::get('/clinvar/search', [GenomicsController::class, 'clinvarSearch'])->middleware('permission:genomics.view');
        Route::post('/clinvar/sync', [GenomicsController::class, 'clinvarSync'])->middleware('permission:genomics.run');
        Route::post('/uploads/{upload}/annotate-clinvar', [GenomicsController::class, 'annotateClinVar'])->middleware('permission:genomics.run');

        // Cohort criteria
        Route::get('/criteria', [GenomicsController::class, 'indexCriteria'])->middleware('permission:genomics.view');
        Route::post('/criteria', [GenomicsController::class, 'storeCriterion'])->middleware('permission:genomics.upload');
        Route::put('/criteria/{criterion}', [GenomicsController::class, 'updateCriterion'])->middleware('permission:genomics.upload');
        Route::delete('/criteria/{criterion}', [GenomicsController::class, 'destroyCriterion'])->middleware('permission:genomics.delete');
    });
});

// ── Phase 16: DICOM Imaging ───────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::prefix('imaging')->group(function () {
        Route::get('/stats', [ImagingController::class, 'stats'])->middleware('permission:imaging.view');

        // Studies
        Route::get('/studies', [ImagingController::class, 'indexStudies'])->middleware('permission:imaging.view');
        Route::get('/studies/{study}', [ImagingController::class, 'showStudy'])->middleware('permission:imaging.view');
        Route::post('/studies/index-from-dicomweb', [ImagingController::class, 'indexFromDicomweb'])->middleware('permission:imaging.run');
        Route::post('/studies/{study}/index-series', [ImagingController::class, 'indexSeries'])->middleware('permission:imaging.run');
        Route::post('/studies/{study}/extract-nlp', [ImagingController::class, 'extractNlp'])->middleware('permission:imaging.run');

        // Features
        Route::get('/features', [ImagingController::class, 'indexFeatures'])->middleware('permission:imaging.view');

        // Cohort criteria
        Route::get('/criteria', [ImagingController::class, 'indexCriteria'])->middleware('permission:imaging.view');
        Route::post('/criteria', [ImagingController::class, 'storeCriterion'])->middleware('permission:imaging.create');
        Route::delete('/criteria/{criterion}', [ImagingController::class, 'destroyCriterion'])->middleware('permission:imaging.delete');

        // Population analytics
        Route::get('/analytics/population', [ImagingController::class, 'populationAnalytics'])->middleware('permission:imaging.view');

        // Local DICOM import (from import_dicom.py — external Python script)
        Route::post('/import-local', [ImagingController::class, 'importLocal'])->middleware('permission:imaging.create');
        // UI-triggered import (PHP-native DICOM reader, no Python required)
        Route::post('/import-local/trigger', [ImagingController::class, 'triggerLocalImport'])->middleware('permission:imaging.create');

        // Instance listing (for viewer navigation)
        Route::get('/studies/{study}/instances', [ImagingController::class, 'listInstances'])->middleware('permission:imaging.view');

        // ── Imaging Outcomes Research ──────────────────────────────────────
        // Patient timelines
        Route::get('/patients', [ImagingTimelineController::class, 'listPatientsWithImaging'])->middleware('permission:imaging.view');
        Route::get('/patients/{personId}/timeline', [ImagingTimelineController::class, 'patientTimeline'])->middleware('permission:imaging.view');
        Route::get('/patients/{personId}/studies', [ImagingTimelineController::class, 'patientStudies'])->middleware('permission:imaging.view');

        // Study ↔ person linking
        Route::post('/studies/{study}/link-person', [ImagingTimelineController::class, 'linkPerson'])->middleware('permission:imaging.create');
        Route::post('/studies/bulk-link', [ImagingTimelineController::class, 'bulkLinkPerson'])->middleware('permission:imaging.create');
        Route::post('/studies/auto-link', [ImagingTimelineController::class, 'autoLink'])->middleware('permission:imaging.run');
        Route::post('/studies/link-by-condition', [ImagingTimelineController::class, 'linkByCondition'])->middleware('permission:imaging.run');

        // Measurements
        Route::get('/studies/{study}/measurements', [ImagingTimelineController::class, 'studyMeasurements'])->middleware('permission:imaging.view');
        Route::post('/studies/{study}/measurements', [ImagingTimelineController::class, 'storeMeasurement'])->middleware('permission:imaging.create');
        Route::put('/measurements/{measurement}', [ImagingTimelineController::class, 'updateMeasurement'])->middleware('permission:imaging.create');
        Route::delete('/measurements/{measurement}', [ImagingTimelineController::class, 'destroyMeasurement'])->middleware('permission:imaging.delete');
        Route::get('/patients/{personId}/measurements', [ImagingTimelineController::class, 'patientMeasurements'])->middleware('permission:imaging.view');
        Route::get('/patients/{personId}/measurements/trends', [ImagingTimelineController::class, 'measurementTrends'])->middleware('permission:imaging.view');

        // Response assessments
        Route::get('/patients/{personId}/response-assessments', [ImagingTimelineController::class, 'patientResponseAssessments'])->middleware('permission:imaging.view');
        Route::post('/patients/{personId}/response-assessments', [ImagingTimelineController::class, 'storeResponseAssessment'])->middleware('permission:imaging.create');
        Route::post('/patients/{personId}/compute-response', [ImagingTimelineController::class, 'computeResponse'])->middleware('permission:imaging.run');
        Route::post('/patients/{personId}/assess-preview', [ImagingTimelineController::class, 'assessPreview'])->middleware('permission:imaging.view');
    });
});

// WADO-URI: requires auth — use token query param for Cornerstone3D XHR compatibility
Route::prefix('v1/imaging')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::get('/wado/{sopUid}', [ImagingController::class, 'wado'])->middleware('permission:imaging.view');
});

// ── Phase 5: Radiogenomics ────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::prefix('radiogenomics')->group(function () {
        Route::get('/patients/{personId}', [RadiogenomicsController::class, 'patientPanel'])->middleware('permission:genomics.view');
        Route::get('/variant-drug-interactions', [RadiogenomicsController::class, 'variantDrugInteractions'])->middleware('permission:genomics.view');
    });
});

// ── GIS Epidemiology ────────────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::prefix('gis')->group(function () {
        Route::get('/boundaries', [GisController::class, 'boundaries'])->middleware('permission:gis.view');
        Route::get('/boundaries/{id}', [GisController::class, 'boundaryDetail'])->middleware('permission:gis.view');
        Route::get('/stats', [GisController::class, 'stats'])->middleware('permission:gis.view');
        Route::post('/choropleth', [GisController::class, 'choropleth'])->middleware('permission:gis.view');
        Route::get('/countries', [GisController::class, 'countries'])->middleware('permission:gis.view');
        Route::get('/datasets', [GisController::class, 'datasets'])->middleware('permission:gis.view');
        Route::get('/datasets/{id}', [GisController::class, 'datasetStatus'])->middleware('permission:gis.view');
        Route::post('/load', [GisController::class, 'loadDataset'])->middleware('role:super-admin');

        // CDM Spatial (COVID explorer)
        Route::post('/cdm/choropleth', [GisController::class, 'cdmChoropleth'])->middleware('permission:gis.view');
        Route::get('/cdm/time-periods', [GisController::class, 'cdmTimePeriods'])->middleware('permission:gis.view');
        Route::get('/cdm/covid-summary', [GisController::class, 'covidSummary'])->middleware('permission:gis.view');
        Route::get('/cdm/county/{gadmGid}', [GisController::class, 'countyDetail'])->middleware('permission:gis.view')->where('gadmGid', '.*');
        Route::post('/cdm/refresh', [GisController::class, 'refreshCdmStats'])->middleware('role:super-admin');

        // CDM Spatial v2 (disease-agnostic)
        Route::get('/cdm/conditions', [GisController::class, 'cdmConditions'])->middleware('permission:gis.view');
        Route::get('/cdm/conditions/categories', [GisController::class, 'cdmConditionCategories'])->middleware('permission:gis.view');
        Route::get('/cdm/summary', [GisController::class, 'cdmSummary'])->middleware('permission:gis.view');
        Route::post('/cdm/reindex-all', [GisController::class, 'cdmReindexAll'])->middleware('role:super-admin');
    });
});

// ── GIS Use Case Layers (v3) ───────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::prefix('gis')->group(function () {
        // Geography & layers
        Route::get('/layers', [GisGeographyController::class, 'layers'])->middleware('permission:gis.view');
        Route::get('/geography/counties', [GisGeographyController::class, 'counties'])->middleware('permission:gis.view');
        Route::get('/geography/tracts', [GisGeographyController::class, 'tracts'])->middleware('permission:gis.view');

        // Cohort geography (Acumenus PA demo)
        Route::prefix('cohort-geography')->group(function () {
            Route::get('/cohorts', [GisCohortGeographyController::class, 'cohorts'])->middleware('permission:gis.view');
            Route::get('/conditions', [GisCohortGeographyController::class, 'conditions'])->middleware('permission:gis.view');
            Route::get('/coverage', [GisCohortGeographyController::class, 'coverage'])->middleware('permission:gis.view');
            Route::post('/aggregate', [GisCohortGeographyController::class, 'aggregate'])->middleware('permission:gis.view');
        });

        // SVI (Use Case 1)
        Route::prefix('svi')->group(function () {
            Route::get('/choropleth', [GisSviController::class, 'choropleth'])->middleware('permission:gis.view');
            Route::get('/quartile-analysis', [GisSviController::class, 'quartileAnalysis'])->middleware('permission:gis.view');
            Route::get('/theme-correlations', [GisSviController::class, 'themeCorrelations'])->middleware('permission:gis.view');
            Route::get('/tract-detail/{fips}', [GisSviController::class, 'tractDetail'])->middleware('permission:gis.view');
        });

        // RUCC (Use Case 2)
        Route::prefix('rucc')->group(function () {
            Route::get('/choropleth', [GisRuccController::class, 'choropleth'])->middleware('permission:gis.view');
            Route::get('/outcome-comparison', [GisRuccController::class, 'outcomeComparison'])->middleware('permission:gis.view');
            Route::get('/county-detail/{fips}', [GisRuccController::class, 'countyDetail'])->middleware('permission:gis.view');
        });

        // Comorbidity (Use Case 3)
        Route::prefix('comorbidity')->group(function () {
            Route::get('/choropleth', [GisComorbidityController::class, 'choropleth'])->middleware('permission:gis.view');
            Route::get('/hotspots', [GisComorbidityController::class, 'hotspots'])->middleware('permission:gis.view');
            Route::get('/burden-score', [GisComorbidityController::class, 'burdenScore'])->middleware('permission:gis.view');
        });

        // Air Quality (Use Case 4)
        Route::prefix('air-quality')->group(function () {
            Route::get('/choropleth', [GisAirQualityController::class, 'choropleth'])->middleware('permission:gis.view');
            Route::get('/respiratory-outcomes', [GisAirQualityController::class, 'respiratoryOutcomes'])->middleware('permission:gis.view');
            Route::get('/county-detail/{fips}', [GisAirQualityController::class, 'countyDetail'])->middleware('permission:gis.view');
        });

        // Hospital Access (Use Case 5)
        Route::prefix('hospitals')->group(function () {
            Route::get('/map-data', [GisHospitalController::class, 'mapData'])->middleware('permission:gis.view');
            Route::get('/access-analysis', [GisHospitalController::class, 'accessAnalysis'])->middleware('permission:gis.view');
            Route::get('/deserts', [GisHospitalController::class, 'deserts'])->middleware('permission:gis.view');
        });

        // Spatial statistics (proxy to Python)
        Route::post('/spatial-stats', function (Request $request) {
            $request->validate([
                'analysis_type' => 'required|in:morans_i,hotspots,regression,correlation,drive_time',
                'variable' => 'required|string',
                'geography_level' => 'required|in:census_tract,county',
            ]);
            $proxy = app(SpatialStatsProxy::class);

            return response()->json(['data' => $proxy->compute($request->all())]);
        })->middleware('permission:gis.view');

        // ETL Admin (super-admin only)
        Route::prefix('etl')->middleware('role:super-admin')->group(function () {
            Route::post('/load/{step}', [GisEtlController::class, 'load'])
                ->where('step', 'svi|rucc|air-quality|hospitals|crosswalk|all');
            Route::get('/status', [GisEtlController::class, 'status']);
        });
    });
});

// ── GIS Data Import (v2) ─────────────────────────────────────────────────────
Route::prefix('v1/gis/import')->middleware(['auth:sanctum', 'source.resolve', 'permission:gis.import', 'throttle:5,60'])->group(function () {
    // Non-parameterized routes FIRST (before {import} wildcard)
    Route::get('/history', [GisImportController::class, 'history']);
    Route::post('/upload', [GisImportController::class, 'upload']);

    // Parameterized routes
    Route::post('/{import}/analyze', [GisImportController::class, 'analyze']);
    Route::post('/{import}/ask', [GisImportController::class, 'ask']);
    Route::put('/{import}/mapping', [GisImportController::class, 'saveMapping']);
    Route::put('/{import}/config', [GisImportController::class, 'saveConfig']);
    Route::post('/{import}/validate', [GisImportController::class, 'validateImport']);
    Route::post('/{import}/execute', [GisImportController::class, 'execute']);
    Route::post('/{import}/learn', [GisImportController::class, 'learn']);
    Route::get('/{import}/status', [GisImportController::class, 'status']);
    Route::delete('/{import}', [GisImportController::class, 'rollback']);
});

// ── Phase 17: HEOR ───────────────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::prefix('heor')->group(function () {
        Route::get('/stats', [HeorController::class, 'stats'])->middleware('permission:heor.view');

        // Analyses CRUD
        Route::get('/analyses', [HeorController::class, 'index'])->middleware('permission:heor.view');
        Route::post('/analyses', [HeorController::class, 'store'])->middleware('permission:heor.create');
        Route::get('/analyses/{analysis}', [HeorController::class, 'show'])->middleware('permission:heor.view');
        Route::put('/analyses/{analysis}', [HeorController::class, 'update'])->middleware('permission:heor.create');
        Route::delete('/analyses/{analysis}', [HeorController::class, 'destroy'])->middleware('permission:heor.create');

        // Scenarios
        Route::get('/analyses/{analysis}/scenarios', [HeorController::class, 'indexScenarios'])->middleware('permission:heor.view');
        Route::post('/analyses/{analysis}/scenarios', [HeorController::class, 'storeScenario'])->middleware('permission:heor.create');
        Route::put('/analyses/{analysis}/scenarios/{scenario}', [HeorController::class, 'updateScenario'])->middleware('permission:heor.create');
        Route::delete('/analyses/{analysis}/scenarios/{scenario}', [HeorController::class, 'destroyScenario'])->middleware('permission:heor.create');

        // Parameters
        Route::get('/analyses/{analysis}/parameters', [HeorController::class, 'indexParameters'])->middleware('permission:heor.view');
        Route::post('/analyses/{analysis}/parameters', [HeorController::class, 'storeParameter'])->middleware('permission:heor.create');
        Route::put('/analyses/{analysis}/parameters/{parameter}', [HeorController::class, 'updateParameter'])->middleware('permission:heor.create');
        Route::delete('/analyses/{analysis}/parameters/{parameter}', [HeorController::class, 'destroyParameter'])->middleware('permission:heor.create');

        // Run + results
        Route::post('/analyses/{analysis}/run', [HeorController::class, 'run'])->middleware('permission:heor.run');
        Route::get('/analyses/{analysis}/results', [HeorController::class, 'results'])->middleware('permission:heor.view');

        // Value-based contracts
        Route::get('/contracts', [HeorController::class, 'indexContracts'])->middleware('permission:heor.view');
        Route::post('/contracts', [HeorController::class, 'storeContract'])->middleware('permission:heor.create');
        Route::get('/contracts/{contract}', [HeorController::class, 'showContract'])->middleware('permission:heor.view');
        Route::put('/contracts/{contract}', [HeorController::class, 'updateContract'])->middleware('permission:heor.create');
        Route::delete('/contracts/{contract}', [HeorController::class, 'destroyContract'])->middleware('permission:heor.create');
        Route::post('/contracts/{contract}/simulate-rebate', [HeorController::class, 'simulateRebate'])->middleware('permission:heor.run');
    });
});

// ── Hecate Semantic Vocabulary Search ────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::prefix('vocabulary/semantic')->group(function () {
        Route::get('/search', [HecateController::class, 'search'])->middleware('permission:vocabulary.view');
        Route::get('/search/standard', [HecateController::class, 'searchStandard'])->middleware('permission:vocabulary.view');
        Route::get('/concepts/{id}/relationships', [HecateController::class, 'conceptRelationships'])->middleware('permission:vocabulary.view')->whereNumber('id');
        Route::get('/concepts/{id}/phoebe', [HecateController::class, 'conceptPhoebe'])->middleware('permission:vocabulary.view')->whereNumber('id');
        Route::get('/concepts/{id}/definition', [HecateController::class, 'conceptDefinition'])->middleware('permission:vocabulary.view')->whereNumber('id');
        Route::get('/concepts/{id}/expand', [HecateController::class, 'conceptExpand'])->middleware('permission:vocabulary.view')->whereNumber('id');
        Route::get('/autocomplete', [HecateController::class, 'autocomplete'])->middleware('permission:vocabulary.view');
    });
});

// ── Ariadne Concept Mapping ───────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::prefix('ariadne')->group(function () {
        Route::post('/map', [AriadneController::class, 'map'])->middleware('permission:vocabulary.view');
        Route::post('/clean-terms', [AriadneController::class, 'cleanTerms'])->middleware('permission:vocabulary.view');
        Route::post('/vector-search', [AriadneController::class, 'vectorSearch'])->middleware('permission:vocabulary.view');
        Route::post('/save-mappings', [AriadneController::class, 'saveMappings'])->middleware('permission:mapping.review');
        Route::post('/projects', [AriadneController::class, 'saveProject'])->middleware('permission:mapping.view');
        Route::get('/projects', [AriadneController::class, 'listProjects'])->middleware('permission:mapping.view');
        Route::get('/projects/{project}', [AriadneController::class, 'loadProject'])->middleware('permission:mapping.view');
    });
});

// ── App Settings ─────────────────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::get('/app-settings', [AppSettingsController::class, 'index']);
    Route::patch('/app-settings', [AppSettingsController::class, 'update'])->middleware('role:super-admin');
});

// ── Text-to-SQL ───────────────────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::prefix('text-to-sql')->group(function () {
        Route::post('/generate', [TextToSqlController::class, 'generate'])->middleware('permission:text-to-sql.generate');
        Route::post('/validate', [TextToSqlController::class, 'validate'])->middleware('permission:text-to-sql.generate');
        Route::get('/schema', [TextToSqlController::class, 'schema'])->middleware('permission:text-to-sql.generate');
        Route::post('/execute', [TextToSqlController::class, 'execute'])->middleware('permission:text-to-sql.execute');
        Route::get('/execute/{executionId}/status', [TextToSqlController::class, 'executionStatus'])->middleware('permission:text-to-sql.execute');
        Route::get('/execute/{executionId}/download', [TextToSqlController::class, 'executionDownload'])->middleware('permission:text-to-sql.execute');
    });

    Route::prefix('query-library')->group(function () {
        Route::get('/', [QueryLibraryController::class, 'index'])->middleware('permission:text-to-sql.generate');
        Route::get('/{queryLibrary}', [QueryLibraryController::class, 'show'])->middleware('permission:text-to-sql.generate');
        Route::post('/{queryLibrary}/render', [QueryLibraryController::class, 'render'])->middleware('permission:text-to-sql.generate');
    });
});

// ── Commons Workspace ──────────────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    Route::prefix('commons')->group(function () {
        Route::get('users/search', [DirectMessageController::class, 'searchUsers'])->middleware('permission:commons.view');
        Route::get('channels', [ChannelController::class, 'index'])->middleware('permission:commons.view');
        Route::post('channels', [ChannelController::class, 'store'])->middleware('permission:commons.post');
        Route::get('channels/unread', [MemberController::class, 'unreadCounts'])->middleware('permission:commons.view');
        Route::get('channels/{slug}', [ChannelController::class, 'show'])->middleware('permission:commons.view');
        Route::patch('channels/{slug}', [ChannelController::class, 'update'])->middleware('permission:commons.post');
        Route::post('channels/{slug}/archive', [ChannelController::class, 'archive'])->middleware('permission:commons.post');
        Route::get('channels/{slug}/call', [CallController::class, 'show'])->middleware('permission:commons.view');
        Route::post('channels/{slug}/call/start', [CallController::class, 'start'])->middleware('permission:commons.post');
        Route::post('channels/{slug}/call/token', [CallController::class, 'token'])->middleware('permission:commons.post');
        Route::post('channels/{slug}/call/end', [CallController::class, 'end'])->middleware('permission:commons.post');

        Route::get('channels/{slug}/messages', [MessageController::class, 'index'])->middleware('permission:commons.view');
        Route::post('channels/{slug}/messages', [MessageController::class, 'store'])
            ->middleware(['permission:commons.post', 'throttle:60,1']);
        // Message search (must be before messages/{id} to avoid route conflict)
        Route::get('messages/search', [MessageController::class, 'search'])->middleware('permission:commons.view');

        Route::patch('messages/{id}', [MessageController::class, 'update'])->middleware('permission:commons.post');
        Route::delete('messages/{id}', [MessageController::class, 'destroy'])->middleware('permission:commons.post');
        Route::get('channels/{slug}/messages/{messageId}/replies', [MessageController::class, 'replies'])->middleware('permission:commons.view');

        Route::get('channels/{slug}/members', [MemberController::class, 'index'])->middleware('permission:commons.view');
        Route::post('channels/{slug}/members', [MemberController::class, 'store'])->middleware('permission:commons.post');
        Route::delete('channels/{slug}/members/{memberId}', [MemberController::class, 'destroy'])->middleware('permission:commons.post');
        Route::patch('channels/{slug}/members/{memberId}', [MemberController::class, 'updatePreference'])->middleware('permission:commons.post');
        Route::post('channels/{slug}/read', [MemberController::class, 'markRead'])->middleware('permission:commons.post');
        Route::post('messages/{id}/reactions', [ReactionController::class, 'toggle'])
            ->middleware(['permission:commons.post', 'throttle:30,1']);

        // Pinned messages
        Route::get('channels/{slug}/pins', [PinController::class, 'index'])->middleware('permission:commons.view');
        Route::post('channels/{slug}/pins', [PinController::class, 'store'])->middleware('permission:commons.post');
        Route::delete('channels/{slug}/pins/{pinId}', [PinController::class, 'destroy'])->middleware('permission:commons.post');

        // Direct messages
        Route::get('dm', [DirectMessageController::class, 'index'])->middleware('permission:commons.view');
        Route::post('dm', [DirectMessageController::class, 'store'])->middleware('permission:commons.post');

        // Object references
        Route::get('objects/search', [ObjectReferenceController::class, 'search'])->middleware('permission:commons.view');
        Route::get('objects/{type}/{id}/discussions', [ObjectReferenceController::class, 'discussions'])->middleware('permission:commons.view');

        // File attachments
        Route::post('channels/{slug}/attachments', [AttachmentController::class, 'store'])->middleware('permission:commons.post');
        Route::get('attachments/{id}/download', [AttachmentController::class, 'download'])->middleware('permission:commons.view');
        Route::delete('attachments/{id}', [AttachmentController::class, 'destroy'])->middleware('permission:commons.post');

        // Review requests
        Route::get('channels/{slug}/reviews', [ReviewRequestController::class, 'index'])->middleware('permission:commons.view');
        Route::post('channels/{slug}/reviews', [ReviewRequestController::class, 'store'])->middleware('permission:commons.post');
        Route::patch('reviews/{id}/resolve', [ReviewRequestController::class, 'resolve'])->middleware('permission:commons.post');

        // Notifications
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('notifications/mark-read', [NotificationController::class, 'markRead']);

        // Activity feed
        Route::get('activities', [ActivityController::class, 'global'])->middleware('permission:commons.view');
        Route::get('channels/{slug}/activities', [ActivityController::class, 'index'])->middleware('permission:commons.view');

        // Announcements
        Route::get('announcements', [AnnouncementController::class, 'index'])->middleware('permission:commons.view');
        Route::post('announcements', [AnnouncementController::class, 'store'])->middleware('permission:commons.post');
        Route::patch('announcements/{id}', [AnnouncementController::class, 'update'])->middleware('permission:commons.post');
        Route::delete('announcements/{id}', [AnnouncementController::class, 'destroy'])->middleware('permission:commons.post');
        Route::post('announcements/{id}/bookmark', [AnnouncementController::class, 'bookmark'])->middleware('permission:commons.post');

        // Wiki / Knowledge Base
        Route::get('wiki', [WikiController::class, 'index'])->middleware('permission:commons.view');
        Route::post('wiki', [WikiController::class, 'store'])->middleware('permission:commons.post');
        Route::get('wiki/{slug}', [WikiController::class, 'show'])->middleware('permission:commons.view');
        Route::patch('wiki/{slug}', [WikiController::class, 'update'])->middleware('permission:commons.post');
        Route::delete('wiki/{slug}', [WikiController::class, 'destroy'])->middleware('permission:commons.post');
        Route::get('wiki/{slug}/revisions', [WikiController::class, 'revisions'])->middleware('permission:commons.view');

        // Abby feedback (thumbs up/down on responses)
        Route::post('abby/feedback', [AbbyAiController::class, 'feedback'])->middleware('permission:abby.use');
    });

    Route::prefix('wiki')->group(function () {
        Route::get('workspaces', [AiWikiController::class, 'workspaces'])
            ->middleware('permission:wiki.view');
        Route::post('workspaces/{workspace}/init', [AiWikiController::class, 'initWorkspace'])
            ->middleware('permission:wiki.manage');
        Route::get('pages', [AiWikiController::class, 'pages'])
            ->middleware('permission:wiki.view');
        Route::get('pages/{slug}', [AiWikiController::class, 'showPage'])
            ->middleware('permission:wiki.view');
        Route::get('activity', [AiWikiController::class, 'activity'])
            ->middleware('permission:wiki.view');
        Route::post('ingest', [AiWikiController::class, 'ingest'])
            ->middleware('permission:wiki.ingest');
        Route::post('query', [AiWikiController::class, 'query'])
            ->middleware('permission:wiki.view');
        Route::post('query/stream', [AiWikiController::class, 'queryStream'])
            ->middleware('permission:wiki.view');
        Route::post('lint', [AiWikiController::class, 'lint'])
            ->middleware('permission:wiki.lint');
        Route::get('sources/{workspace}/{filename}', [AiWikiController::class, 'downloadSource'])
            ->middleware('permission:wiki.view');
    });
});

// ── Evidence Investigations ───────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve'])->group(function () {
    // ── Concept Explorer ─────────────────────────────────────────────────
    Route::prefix('concept-explorer')->group(function () {
        Route::get('/search', [ConceptExplorerController::class, 'search'])->middleware('permission:vocabulary.view');
        Route::get('/{conceptId}/hierarchy', [ConceptExplorerController::class, 'hierarchy'])->middleware('permission:vocabulary.view');
        Route::get('/{conceptId}/count', [ConceptExplorerController::class, 'patientCount'])->middleware('permission:vocabulary.view');
    });
    Route::prefix('investigations')->group(function () {
        Route::get('/', [InvestigationController::class, 'index'])->middleware('permission:investigations.view');
        Route::post('/', [InvestigationController::class, 'store'])->middleware('permission:investigations.create');
        Route::get('/{investigation}', [InvestigationController::class, 'show'])->middleware('permission:investigations.view');
        Route::patch('/{investigation}', [InvestigationController::class, 'update'])->middleware('permission:investigations.create');
        Route::delete('/{investigation}', [InvestigationController::class, 'destroy'])->middleware('permission:investigations.create');
        Route::patch('/{investigation}/state/{domain}', [InvestigationController::class, 'saveDomainState'])->middleware('permission:investigations.create');

        // Evidence Pins
        Route::get('/{investigation}/pins', [EvidencePinController::class, 'index'])->middleware('permission:investigations.view');
        Route::post('/{investigation}/pins', [EvidencePinController::class, 'store'])->middleware('permission:investigations.create');
        Route::patch('/{investigation}/pins/{pin}', [EvidencePinController::class, 'update'])->middleware('permission:investigations.create');
        Route::delete('/{investigation}/pins/{pin}', [EvidencePinController::class, 'destroy'])->middleware('permission:investigations.create');

        // Genomic Evidence Proxy + Cross-links
        Route::post('/{investigation}/genomic/query-opentargets', [GenomicEvidenceController::class, 'queryOpenTargets'])->middleware('permission:investigations.create');
        Route::post('/{investigation}/genomic/query-gwas-catalog', [GenomicEvidenceController::class, 'queryGwasCatalog'])->middleware('permission:investigations.create');
        Route::post('/{investigation}/genomic/upload-gwas', [GenomicEvidenceController::class, 'uploadGwas'])->middleware('permission:investigations.create');
        Route::get('/{investigation}/cross-links', [GenomicEvidenceController::class, 'crossLinks'])->middleware('permission:investigations.view');

        // Export + Versions
        Route::get('/{investigation}/export/json', [InvestigationExportController::class, 'exportJson'])->middleware('permission:investigations.view');
        Route::get('/{investigation}/export/pdf', [InvestigationExportController::class, 'exportPdf'])->middleware('permission:investigations.view');
        Route::get('/{investigation}/versions', [InvestigationExportController::class, 'listVersions'])->middleware('permission:investigations.view');
        Route::get('/{investigation}/versions/{versionNumber}', [InvestigationExportController::class, 'getVersion'])->middleware('permission:investigations.view');
        Route::post('/{investigation}/versions', [InvestigationExportController::class, 'createVersion'])->middleware('permission:investigations.create');
    });
});

// ── Morpheus Dashboard & Patient Journey ─────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum', 'source.resolve', 'permission:profiles.view'])->group(function () {
    // Morpheus serves MIMIC-IV ICU patient-journey PHI (diagnoses, meds, labs,
    // microbiology). HIGHSEC §7 forbids unauthorized access to clinical data; these
    // routes previously had auth:sanctum only, so any authenticated user — including a
    // default viewer or mapping-reviewer — could read full ICU patient journeys.
    // Gated on the existing profiles.view permission (patient-data viewing, granted to
    // researcher/viewer/super-admin) rather than a new morpheus.view: deploy.sh
    // intentionally does not run seeders, so a brand-new permission would 403 for
    // everyone until manually re-seeded.
    // Morpheus Datasets
    Route::get('morpheus/datasets', [MorpheusDatasetController::class, 'index']);
    Route::get('morpheus/datasets/{datasetId}', [MorpheusDatasetController::class, 'show']);

    // Morpheus Dashboard
    Route::prefix('morpheus/dashboard')->group(function () {
        Route::get('/metrics', [MorpheusDashboardController::class, 'metrics']);
        Route::get('/trends', [MorpheusDashboardController::class, 'trends']);
        Route::get('/top-diagnoses', [MorpheusDashboardController::class, 'topDiagnoses']);
        Route::get('/top-procedures', [MorpheusDashboardController::class, 'topProcedures']);
        Route::get('/demographics', [MorpheusDashboardController::class, 'demographics']);
        Route::get('/los-distribution', [MorpheusDashboardController::class, 'losDistribution']);
        Route::get('/icu-units', [MorpheusDashboardController::class, 'icuUnits']);
        Route::get('/mortality-by-type', [MorpheusDashboardController::class, 'mortalityByType']);
        Route::get('/concept-stats/{conceptId}', [MorpheusDashboardController::class, 'conceptStats']);
    });

    Route::prefix('morpheus/patients')->group(function () {
        Route::get('/', [MorpheusPatientController::class, 'listPatients']);
        Route::get('/search', [MorpheusPatientController::class, 'searchPatients']);
        Route::get('/{subjectId}', [MorpheusPatientController::class, 'show']);
        Route::get('/{subjectId}/admissions', [MorpheusPatientController::class, 'admissions']);
        Route::get('/{subjectId}/transfers', [MorpheusPatientController::class, 'transfers']);
        Route::get('/{subjectId}/icu-stays', [MorpheusPatientController::class, 'icuStays']);
        Route::get('/{subjectId}/diagnoses', [MorpheusPatientController::class, 'diagnoses']);
        Route::get('/{subjectId}/procedures', [MorpheusPatientController::class, 'procedures']);
        Route::get('/{subjectId}/medications', [MorpheusPatientController::class, 'medications']);
        Route::get('/{subjectId}/lab-results', [MorpheusPatientController::class, 'labResults']);
        Route::get('/{subjectId}/vitals', [MorpheusPatientController::class, 'vitals']);
        Route::get('/{subjectId}/input-events', [MorpheusPatientController::class, 'inputEvents']);
        Route::get('/{subjectId}/output-events', [MorpheusPatientController::class, 'outputEvents']);
        Route::get('/{subjectId}/microbiology', [MorpheusPatientController::class, 'microbiology']);
        Route::get('/{subjectId}/services', [MorpheusPatientController::class, 'services']);
        Route::get('/{subjectId}/event-counts', [MorpheusPatientController::class, 'eventCounts']);
    });
});

// ── Survey Instruments (Standard PROs+) ─────────────────────────────────────
Route::prefix('v1/survey-instruments')->middleware('auth:sanctum')->group(function () {
    Route::middleware('permission:surveys.view')->group(function () {
        Route::get('/', [SurveyInstrumentController::class, 'index']);
        Route::get('/domains', [SurveyInstrumentController::class, 'domains']);
        Route::get('/stats', [SurveyInstrumentController::class, 'stats']);
        Route::get('/{instrument}', [SurveyInstrumentController::class, 'show']);
        Route::get('/{instrument}/items', [SurveyInstrumentController::class, 'itemIndex']);
    });

    Route::middleware('permission:surveys.create')->group(function () {
        Route::post('/', [SurveyInstrumentController::class, 'store']);
        Route::post('/{instrument}/clone', [SurveyInstrumentController::class, 'clone']);
        Route::post('/{instrument}/items', [SurveyInstrumentController::class, 'itemStore']);
    });

    Route::middleware('permission:surveys.edit')->group(function () {
        Route::put('/{instrument}', [SurveyInstrumentController::class, 'update']);
        Route::put('/{instrument}/items/{item}', [SurveyInstrumentController::class, 'itemUpdate']);
    });

    Route::middleware('permission:surveys.delete')->group(function () {
        Route::delete('/{instrument}', [SurveyInstrumentController::class, 'destroy']);
        Route::delete('/{instrument}/items/{item}', [SurveyInstrumentController::class, 'itemDestroy']);
    });
});

Route::prefix('v1/survey-campaigns')->middleware(['auth:sanctum', 'permission:surveys.view'])->group(function () {
    Route::get('/', [SurveyCampaignController::class, 'index']);
    Route::get('/{campaign}', [SurveyCampaignController::class, 'show']);
    Route::get('/{campaign}/stats', [SurveyCampaignController::class, 'stats']);
    Route::get('/{campaign}/conduct-records', [SurveyConductController::class, 'index']);
});

Route::prefix('v1/survey-campaigns')->middleware(['auth:sanctum', 'permission:surveys.create'])->group(function () {
    Route::post('/', [SurveyCampaignController::class, 'store']);
    Route::post('/{campaign}/activate', [SurveyCampaignController::class, 'activate']);
    Route::post('/{campaign}/import', [SurveyCampaignController::class, 'import']);
});

Route::prefix('v1/survey-campaigns')->middleware(['auth:sanctum', 'permission:surveys.edit'])->group(function () {
    Route::put('/{campaign}', [SurveyCampaignController::class, 'update']);
    Route::post('/{campaign}/close', [SurveyCampaignController::class, 'close']);
});

Route::prefix('v1/survey-campaigns')->middleware(['auth:sanctum', 'role:data-steward|admin|super-admin'])->group(function () {
    Route::get('/{campaign}/honest-broker-links', [SurveyHonestBrokerController::class, 'index']);
    Route::post('/{campaign}/honest-broker-links', [SurveyHonestBrokerController::class, 'store']);
    Route::put('/{campaign}/honest-broker-links/{link}/contact', [SurveyHonestBrokerController::class, 'upsertContact']);
    Route::get('/{campaign}/honest-broker-invitations', [SurveyHonestBrokerController::class, 'invitations']);
    Route::get('/{campaign}/honest-broker-audit-logs', [SurveyHonestBrokerController::class, 'auditLogs']);
    Route::post('/{campaign}/honest-broker-invitations', [SurveyHonestBrokerController::class, 'sendInvitation']);
    Route::post('/{campaign}/honest-broker-invitations/{invitation}/resend', [SurveyHonestBrokerController::class, 'resendInvitation']);
    Route::post('/{campaign}/honest-broker-invitations/{invitation}/revoke', [SurveyHonestBrokerController::class, 'revokeInvitation']);
});

Route::prefix('v1/survey-campaigns')->middleware(['auth:sanctum', 'permission:surveys.delete'])->group(function () {
    Route::delete('/{campaign}', [SurveyCampaignController::class, 'destroy']);
});

Route::prefix('v1/survey-conduct')->middleware(['auth:sanctum', 'permission:surveys.edit'])->group(function () {
    Route::post('/{conduct}/responses', [SurveyConductController::class, 'storeResponses']);
});

Route::prefix('v1/survey-public')->group(function () {
    Route::get('/{token}', [PublicSurveyController::class, 'show']);
    Route::post('/{token}/responses', [PublicSurveyController::class, 'submit']);
});

// ── Library lifecycle (promote / archive / restore) ──────────────────────────
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    foreach ([
        'concept-sets' => 'concept-sets',
        'cohort-definitions' => 'cohorts',
        'characterizations' => 'analyses',
        'incidence-rate-analyses' => 'analyses',
        'pathway-analyses' => 'analyses',
        'estimation-analyses' => 'analyses',
        'prediction-analyses' => 'analyses',
        'feature-analyses' => 'analyses',
        'sccs-analyses' => 'analyses',
        'evidence-synthesis-analyses' => 'analyses',
        'self-controlled-cohort-analyses' => 'analyses',
    ] as $entity => $permDomain) {
        Route::middleware("permission:{$permDomain}.edit")->group(function () use ($entity) {
            foreach (['promote', 'archive', 'restore'] as $action) {
                Route::post(
                    "/{$entity}/{id}/{$action}",
                    fn (Request $request, int $id) => app(LifecycleController::class)
                        ->{$action}($request, $entity, $id),
                )->whereNumber('id');
            }
            Route::post(
                "/{$entity}/bulk-archive",
                fn (BulkArchiveRequest $request) => app(LifecycleController::class)
                    ->bulkArchive($request, $entity),
            );
            Route::post(
                "/{$entity}/bulk-restore",
                fn (BulkArchiveRequest $request) => app(LifecycleController::class)
                    ->bulkRestore($request, $entity),
            );
        });
    }
});

// ── Library cleanup suggestions (Phase C / spec §6.2) ───────────────────────
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get(
        '/library/cleanup',
        [CleanupSuggestionsController::class, 'index'],
    )->middleware('permission:cohorts.view');
});

// Catch-all for unknown API routes
Route::fallback(function () {
    return response()->json(['message' => 'Not Found'], 404);
});
