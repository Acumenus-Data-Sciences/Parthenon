<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CohortDomain;
use App\Enums\ExecutionStatus;
use App\Http\Controllers\Concerns\AppliesLibraryListFilters;
use App\Http\Controllers\Controller;
use App\Jobs\Cohort\GenerateCohortJob;
use App\Models\App\CohortDefinition;
use App\Models\App\CohortGeneration;
use App\Models\App\ConditionBundle;
use App\Models\App\Source;
use App\Scopes\LibraryDefaultScope;
use App\Services\Analysis\CohortDiagnosticsService;
use App\Services\Analysis\CohortOverlapService;
use App\Services\Cohort\CohortGenerationService;
use App\Services\Cohort\CohortSqlCompiler;
use App\Services\Cohort\CohortWriteReservation;
use App\Services\Cohort\Schema\CohortExpressionSchema;
use App\Services\Solr\CohortSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * @group Cohort Definitions
 */
class CohortDefinitionController extends Controller
{
    use AppliesLibraryListFilters;

    public function __construct(
        private readonly CohortSqlCompiler $compiler,
        private readonly CohortGenerationService $generationService,
        private readonly CohortExpressionSchema $schema,
        private readonly CohortOverlapService $overlapService,
        private readonly CohortDiagnosticsService $diagnosticsService,
        private readonly CohortSearchService $cohortSearch,
    ) {}

    /**
     * GET /v1/cohort-definitions
     *
     * List all cohort definitions (paginated), with latest generation info.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $search = $request->input('search', '');
            $perPage = $request->integer('per_page', 0) ?: $request->integer('limit', 20);
            $page = $request->integer('page', 1);
            $offset = ($page - 1) * $perPage;
            $tags = $request->filled('tags') ? (array) $request->input('tags') : [];
            $filterIsPublic = $request->boolean('is_public');
            $filterWithGenerations = $request->boolean('with_generations');
            $filterAuthorId = $request->integer('author_id') ?: null;
            $filterDomain = $request->input('domain');
            $filterTier = $request->input('quality_tier');
            $groupBy = $request->input('group_by');

            // Try Solr when search is active (skip for grouped responses — Solr returns flat)
            if ($search && ! $groupBy && $this->cohortSearch->isAvailable()) {
                $solrResult = $this->cohortSearch->search($search, [
                    'type' => 'cohort',
                    'tags' => $tags ?: null,
                    'domain' => $filterDomain ?: null,
                    'quality_tier' => $filterTier ?: null,
                ], $perPage, $offset);

                if ($solrResult !== null) {
                    // Hydrate full models from database using Solr IDs
                    $solrIds = collect($solrResult['items'])->pluck('id')
                        ->map(fn (string $id) => (int) str_replace('cohort_', '', $id))
                        ->all();

                    $cohorts = CohortDefinition::withCount('generations')
                        ->with(['author:id,name,email'])
                        ->whereIn('id', $solrIds)
                        ->get()
                        ->keyBy('id');

                    // Preserve Solr relevance order + append generation metadata
                    $ordered = collect($solrIds)
                        ->map(fn (int $id) => $cohorts->get($id))
                        ->filter()
                        ->map(function (CohortDefinition $def) {
                            $latestGeneration = $def->generations()
                                ->where('status', 'completed')
                                ->orderByDesc('completed_at')->orderByDesc('id')
                                ->first(['id', 'status', 'person_count', 'completed_at', 'source_id']);

                            if (! $latestGeneration) {
                                $latestGeneration = $def->generations()
                                    ->orderByDesc('created_at')->orderByDesc('id')
                                    ->first(['id', 'status', 'person_count', 'completed_at', 'source_id']);
                            }
                            $def->setAttribute('latest_generation', $latestGeneration);

                            $generationSources = $def->generations()
                                ->where('status', 'completed')
                                ->with('source:id,source_name,source_key')
                                ->orderByDesc('completed_at')->orderByDesc('id')
                                ->get(['id', 'source_id', 'person_count', 'completed_at'])
                                ->unique('source_id')
                                ->map(fn (CohortGeneration $gen) => [
                                    'source_id' => $gen->source_id,
                                    'source_name' => $gen->source?->source_name,
                                    'source_key' => $gen->source?->source_key,
                                    'person_count' => $gen->person_count,
                                    'completed_at' => $gen->completed_at,
                                ])
                                ->values();
                            $def->setAttribute('generation_sources', $generationSources);

                            return $def;
                        })
                        ->values();

                    return response()->json([
                        'data' => $ordered,
                        'total' => $solrResult['total'],
                        'current_page' => $page,
                        'per_page' => $perPage,
                        'last_page' => max(1, (int) ceil($solrResult['total'] / $perPage)),
                        'facets' => $solrResult['facets'] ?? null,
                        'engine' => 'solr',
                    ]);
                }
            }

            // PostgreSQL fallback — apply lifecycle status filter + super-admin scope=all.
            $query = CohortDefinition::withCount('generations')
                ->with(['author:id,name,email'])
                ->orderByDesc('updated_at');

            $query = $this->applyLibraryListFilters($query, $request);

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'ilike', "%{$search}%")
                        ->orWhere('description', 'ilike', "%{$search}%");
                });
            }

            foreach ($tags as $tag) {
                $query->whereRaw('tags @> ?::jsonb', [json_encode([$tag])]);
            }

            if ($filterIsPublic) {
                $query->where('is_public', true);
            }

            if ($filterWithGenerations) {
                $query->whereHas('generations');
            }

            if ($filterAuthorId) {
                $query->where('author_id', $filterAuthorId);
            }

            if ($filterDomain) {
                $query->where('domain', $filterDomain);
            }

            if ($filterTier) {
                $query->where('quality_tier', $filterTier);
            }

            // Grouped response by domain
            if ($groupBy === 'domain') {
                $domainLabels = collect(CohortDomain::cases())
                    ->mapWithKeys(fn (CohortDomain $d) => [$d->value => $d->label()])
                    ->all();

                $allCohorts = $query->get();

                // Transform each cohort with generation metadata
                $allCohorts->transform(function (CohortDefinition $def) {
                    $latestGeneration = $def->generations()
                        ->where('status', 'completed')
                        ->orderByDesc('completed_at')->orderByDesc('id')
                        ->first(['id', 'status', 'person_count', 'completed_at', 'source_id']);

                    if (! $latestGeneration) {
                        $latestGeneration = $def->generations()
                            ->orderByDesc('created_at')->orderByDesc('id')
                            ->first(['id', 'status', 'person_count', 'completed_at', 'source_id']);
                    }

                    $def->setAttribute('latest_generation', $latestGeneration);

                    $generationSources = $def->generations()
                        ->where('status', 'completed')
                        ->with('source:id,source_name,source_key')
                        ->orderByDesc('completed_at')->orderByDesc('id')
                        ->get(['id', 'source_id', 'person_count', 'completed_at'])
                        ->unique('source_id')
                        ->map(fn (CohortGeneration $gen) => [
                            'source_id' => $gen->source_id,
                            'source_name' => $gen->source?->source_name,
                            'source_key' => $gen->source?->source_key,
                            'person_count' => $gen->person_count,
                            'completed_at' => $gen->completed_at,
                        ])
                        ->values();

                    $def->setAttribute('generation_sources', $generationSources);

                    return $def;
                });

                $grouped = $allCohorts->groupBy('domain');

                $groups = collect($domainLabels)->map(fn (string $label, string $key) => [
                    'key' => $key,
                    'label' => $label,
                    'count' => $grouped->has($key) ? $grouped->get($key)->count() : 0,
                    'cohorts' => $grouped->has($key) ? $grouped->get($key)->values() : [],
                ])->filter(fn (array $g) => $g['count'] > 0)->values();

                $tierCounts = [
                    'study-ready' => $allCohorts->where('quality_tier', 'study-ready')->count(),
                    'validated' => $allCohorts->where('quality_tier', 'validated')->count(),
                    'draft' => $allCohorts->where('quality_tier', 'draft')->count(),
                ];

                return response()->json([
                    'data' => [
                        'groups' => $groups,
                        'tier_counts' => $tierCounts,
                    ],
                    'engine' => 'postgresql',
                ]);
            }

            $cohortDefinitions = $query->paginate($perPage);

            $cohortDefinitions->getCollection()->transform(function (CohortDefinition $def) {
                // Prefer the latest completed generation; fall back to latest overall
                $latestGeneration = $def->generations()
                    ->where('status', 'completed')
                    ->orderByDesc('completed_at')->orderByDesc('id')
                    ->first(['id', 'status', 'person_count', 'completed_at', 'source_id']);

                if (! $latestGeneration) {
                    $latestGeneration = $def->generations()
                        ->orderByDesc('created_at')->orderByDesc('id')
                        ->first(['id', 'status', 'person_count', 'completed_at', 'source_id']);
                }

                $def->setAttribute('latest_generation', $latestGeneration);

                // Latest completed generation per source (deduplicated)
                $generationSources = $def->generations()
                    ->where('status', 'completed')
                    ->with('source:id,source_name,source_key')
                    ->orderByDesc('completed_at')->orderByDesc('id')
                    ->get(['id', 'source_id', 'person_count', 'completed_at'])
                    ->unique('source_id')
                    ->map(fn (CohortGeneration $gen) => [
                        'source_id' => $gen->source_id,
                        'source_name' => $gen->source?->source_name,
                        'source_key' => $gen->source?->source_key,
                        'person_count' => $gen->person_count,
                        'completed_at' => $gen->completed_at,
                    ])
                    ->values();

                $def->setAttribute('generation_sources', $generationSources);

                return $def;
            });

            $result = $cohortDefinitions->toArray();
            $result['engine'] = 'postgresql';

            $userId = $request->user()?->id;
            $result['counts'] = [
                'active' => CohortDefinition::query()->where('author_id', $userId)->where('status', 'active')->count(),
                'draft' => CohortDefinition::query()->withoutGlobalScope(LibraryDefaultScope::class)
                    ->where('author_id', $userId)->where('status', 'draft')->count(),
                'archived' => CohortDefinition::query()->withoutGlobalScope(LibraryDefaultScope::class)
                    ->where('author_id', $userId)->where('status', 'archived')->count(),
                'all' => CohortDefinition::query()->withoutGlobalScope(LibraryDefaultScope::class)
                    ->where('author_id', $userId)->count(),
            ];

            return response()->json($result);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve cohort definitions', $e);
        }
    }

    /**
     * POST /v1/cohort-definitions
     *
     * Create a new cohort definition.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'expression_json' => 'required|array',
            'is_public' => 'boolean',
            'domain' => ['nullable', 'string', Rule::in(array_column(CohortDomain::cases(), 'value'))],
        ]);

        try {
            // Validate the expression structure
            $this->schema->validate($validated['expression_json']);

            $cohortDef = CohortDefinition::create([
                ...$validated,
                'author_id' => $request->user()->id,
            ]);

            $cohortDef->load('author:id,name,email');

            return response()->json([
                'data' => $cohortDef,
                'message' => 'Cohort definition created.',
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => 'Invalid cohort expression',
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to create cohort definition', $e);
        }
    }

    /**
     * GET /v1/cohort-definitions/{cohortDefinition}
     *
     * Show a cohort definition with its generations.
     */
    public function show(CohortDefinition $cohortDefinition): JsonResponse
    {
        try {
            $cohortDefinition->load([
                'author:id,name,email',
                'supersededByCohort:id,name',
                'generations' => fn ($q) => $q->orderByDesc('created_at')->orderByDesc('id')->limit(10),
                'generations.source:id,source_name,source_key',
            ]);

            // Prefer latest completed generation; fall back to latest overall
            $latestGeneration = $cohortDefinition->generations
                ->where('status', 'completed')
                ->sortBy([['completed_at', 'desc'], ['id', 'desc']])
                ->first();

            if (! $latestGeneration) {
                $latestGeneration = $cohortDefinition->generations->first();
            }
            $cohortDefinition->setAttribute('latest_generation', $latestGeneration);

            // Latest completed generation per source (deduplicated)
            $generationSources = $cohortDefinition->generations
                ->where('status', 'completed')
                ->sortBy([['completed_at', 'desc'], ['id', 'desc']])
                ->unique('source_id')
                ->map(fn (CohortGeneration $gen) => [
                    'source_id' => $gen->source_id,
                    'source_name' => $gen->source?->source_name,
                    'source_key' => $gen->source?->source_key,
                    'person_count' => $gen->person_count,
                    'completed_at' => $gen->completed_at,
                ])
                ->values();
            $cohortDefinition->setAttribute('generation_sources', $generationSources);

            return response()->json([
                'data' => $cohortDefinition,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve cohort definition', $e);
        }
    }

    /**
     * PUT /v1/cohort-definitions/{cohortDefinition}
     *
     * Update a cohort definition.
     */
    public function update(Request $request, CohortDefinition $cohortDefinition): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'expression_json' => 'sometimes|required|array',
            'is_public' => 'boolean',
            'tags' => 'sometimes|array',
            'tags.*' => 'string|max:50',
            'domain' => ['sometimes', 'nullable', 'string', Rule::in(array_column(CohortDomain::cases(), 'value'))],
        ]);

        try {
            // Validate expression if provided
            if (isset($validated['expression_json'])) {
                $this->schema->validate($validated['expression_json']);
                // Increment version when expression changes
                $validated['version'] = $cohortDefinition->version + 1;
            }

            $cohortDefinition->update($validated);

            return response()->json([
                'data' => $cohortDefinition->fresh('author:id,name,email'),
                'message' => 'Cohort definition updated.',
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => 'Invalid cohort expression',
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to update cohort definition', $e);
        }
    }

    /**
     * DELETE /v1/cohort-definitions/{cohortDefinition}
     *
     * Soft delete a cohort definition.
     */
    public function destroy(CohortDefinition $cohortDefinition): JsonResponse
    {
        try {
            $cohortDefinition->delete();

            return response()->json([
                'message' => 'Cohort definition deleted.',
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to delete cohort definition', $e);
        }
    }

    /**
     * POST /v1/cohort-definitions/{cohortDefinition}/generate
     *
     * Dispatch a cohort generation job for the given definition and source.
     * Returns 202 Accepted with the generation record.
     */
    public function generate(Request $request, CohortDefinition $cohortDefinition): JsonResponse
    {
        $validated = $request->validate([
            'source_id' => 'required|integer|exists:sources,id',
        ]);

        try {
            $source = Source::with('daimons')->findOrFail($validated['source_id']);

            // Duplicate clicks must refer to the same queued attempt as the unique job.
            $generation = CohortWriteReservation::guard($source->id, [$cohortDefinition->id],
                fn () => CohortWriteReservation::queued($source->id, $cohortDefinition->id)
                    ?? CohortGeneration::create([
                        'cohort_definition_id' => $cohortDefinition->id,
                        'source_id' => $source->id,
                        'status' => ExecutionStatus::Queued,
                        'started_at' => now(),
                    ]));

            if ($generation->wasRecentlyCreated) {
                GenerateCohortJob::dispatch($cohortDefinition, $source);
            }

            return response()->json([
                'data' => $generation,
                'message' => 'Cohort generation queued.',
            ], 202);
        } catch (ConflictHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to queue cohort generation', $e);
        }
    }

    /**
     * GET /v1/cohort-definitions/{cohortDefinition}/generations
     *
     * List all generations for a cohort definition.
     */
    public function generations(CohortDefinition $cohortDefinition): JsonResponse
    {
        try {
            $generations = $cohortDefinition->generations()
                ->with('source:id,source_name,source_key')
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(20);

            return response()->json($generations);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve generations', $e);
        }
    }

    /**
     * GET /v1/cohort-definitions/{cohortDefinition}/generations/{generation}
     *
     * Show a specific generation with details.
     */
    public function showGeneration(CohortDefinition $cohortDefinition, CohortGeneration $generation): JsonResponse
    {
        if ($generation->cohort_definition_id !== $cohortDefinition->id) {
            return response()->json(['message' => 'Generation does not belong to this cohort definition.'], 404);
        }

        try {
            $generation->load('source:id,source_name,source_key');

            $response = [
                'data' => $generation,
            ];

            // Include member count breakdown if completed
            if ($generation->status === ExecutionStatus::Completed) {
                $members = $this->generationService->getMembers($generation, limit: 10);
                $response['data'] = array_merge($generation->toArray(), [
                    'member_preview' => $members['members'],
                    'total_records' => $members['total'],
                ]);
            }

            return response()->json($response);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve generation', $e);
        }
    }

    /**
     * GET /v1/cohort-definitions/{cohortDefinition}/sql
     *
     * Preview the compiled SQL for a cohort definition without executing it.
     */
    public function previewSql(Request $request, CohortDefinition $cohortDefinition): JsonResponse
    {
        try {
            $sourceId = $request->input('source_id');

            if ($sourceId) {
                $source = Source::with('daimons')->findOrFail($sourceId);
                $sql = $this->generationService->previewSql($cohortDefinition, $source);
            } else {
                // Use placeholder schemas for preview
                $sql = $this->compiler->preview(
                    expression: $cohortDefinition->expression_json,
                    cdmSchema: '{cdm_schema}',
                    vocabSchema: '{vocab_schema}',
                );
            }

            return response()->json([
                'data' => [
                    'cohort_definition_id' => $cohortDefinition->id,
                    'sql' => $sql,
                ],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => 'Invalid cohort expression',
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to generate SQL preview', $e);
        }
    }

    /**
     * POST /v1/cohort-definitions/{cohortDefinition}/copy
     *
     * Duplicate a cohort definition.
     */
    public function copy(Request $request, CohortDefinition $cohortDefinition): JsonResponse
    {
        try {
            $copy = $cohortDefinition->replicate(['id', 'created_at', 'updated_at', 'deleted_at']);
            $copy->name = "Copy of {$cohortDefinition->name}";
            $copy->author_id = $request->user()->id;
            $copy->version = 1;
            $copy->save();

            $copy->load('author:id,name,email');

            return response()->json([
                'data' => $copy,
                'message' => 'Cohort definition copied.',
            ], 201);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to copy cohort definition', $e);
        }
    }

    /**
     * POST /v1/cohort-definitions/import
     *
     * Import one or more Atlas-format cohort definitions.
     * Accepts: {name, description, expression} or [{...}, ...]
     */
    public function import(Request $request): JsonResponse
    {
        $payload = $request->json()->all();

        // Normalize to array of items
        $items = isset($payload['name']) ? [$payload] : array_values($payload);

        if (empty($items)) {
            return response()->json(['error' => 'No cohort definitions provided'], 422);
        }

        $imported = 0;
        $skipped = 0;
        $failed = 0;
        $results = [];

        foreach ($items as $item) {
            $name = trim($item['name'] ?? '');
            $description = $item['description'] ?? null;
            $expression = $item['expression'] ?? $item['expression_json'] ?? null;

            if (! $name || ! $expression) {
                $failed++;
                $results[] = ['name' => $name ?: '(unknown)', 'status' => 'failed', 'reason' => 'Missing name or expression'];

                continue;
            }

            // Duplicate check (case-insensitive)
            $exists = CohortDefinition::whereRaw('lower(name) = ?', [strtolower($name)])->exists();
            if ($exists) {
                $skipped++;
                $results[] = ['name' => $name, 'status' => 'skipped', 'reason' => 'Duplicate name'];

                continue;
            }

            try {
                $this->schema->validate($expression);

                $def = CohortDefinition::create([
                    'name' => $name,
                    'description' => $description,
                    'expression_json' => $expression,
                    'author_id' => $request->user()->id,
                ]);

                $imported++;
                $results[] = ['name' => $name, 'status' => 'imported', 'id' => $def->id];
            } catch (\Throwable $e) {
                $failed++;
                $results[] = ['name' => $name, 'status' => 'failed', 'reason' => $e->getMessage()];
            }
        }

        return response()->json([
            'imported' => $imported,
            'skipped' => $skipped,
            'failed' => $failed,
            'results' => $results,
        ], 201);
    }

    /**
     * GET /v1/cohort-definitions/{cohortDefinition}/export
     *
     * Export a cohort definition in Atlas-compatible format.
     */
    public function export(CohortDefinition $cohortDefinition): JsonResponse
    {
        return response()->json([
            'name' => $cohortDefinition->name,
            'description' => $cohortDefinition->description,
            'expression' => $cohortDefinition->expression_json,
        ]);
    }

    /**
     * GET /v1/cohort-definitions/tags
     *
     * Return distinct tag values across all non-deleted definitions.
     */
    public function tags(): JsonResponse
    {
        try {
            $tags = \DB::select('
                SELECT DISTINCT jsonb_array_elements_text(tags) AS tag
                FROM cohort_definitions
                WHERE deleted_at IS NULL
                  AND tags IS NOT NULL
                ORDER BY tag
            ');

            return response()->json(array_column($tags, 'tag'));
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve tags', $e);
        }
    }

    /**
     * POST /v1/cohort-definitions/{cohortDefinition}/share
     *
     * Generate a read-only share token for a cohort definition.
     */
    public function share(Request $request, CohortDefinition $cohortDefinition): JsonResponse
    {
        $days = $request->integer('days', 30);
        $days = max(1, min(365, $days));

        try {
            $token = Str::random(64);
            $expiresAt = now()->addDays($days);

            $cohortDefinition->update([
                'share_token' => $token,
                'share_expires_at' => $expiresAt,
            ]);

            $url = url("/shared/{$token}");

            return response()->json([
                'token' => $token,
                'url' => $url,
                'expires_at' => $expiresAt->toIso8601String(),
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to generate share token', $e);
        }
    }

    /**
     * GET /v1/cohort-definitions/shared/{token}
     *
     * Public endpoint — returns definition for a valid, non-expired share token.
     */
    public function showShared(string $token): JsonResponse
    {
        $def = CohortDefinition::where('share_token', $token)
            ->whereNotNull('share_expires_at')
            ->where('share_expires_at', '>', now())
            ->first(['id', 'name', 'description', 'expression_json', 'share_expires_at']);

        if (! $def) {
            return response()->json(['error' => 'Not found or expired'], 404);
        }

        return response()->json([
            'id' => $def->id,
            'name' => $def->name,
            'description' => $def->description,
            'expression' => $def->expression_json,
            'expires_at' => $def->share_expires_at->toIso8601String(),
        ]);
    }

    /**
     * POST /v1/cohort-definitions/{cohortDefinition}/diagnostics
     *
     * Run SQL-based cohort diagnostics (counts, visit context, time distributions, age).
     */
    public function diagnostics(Request $request, CohortDefinition $cohortDefinition): JsonResponse
    {
        $validated = $request->validate([
            'source_id' => 'required|integer|exists:sources,id',
        ]);

        try {
            $source = Source::with('daimons')->findOrFail($validated['source_id']);
            $result = $this->diagnosticsService->run($cohortDefinition, $source);

            return response()->json(['data' => $result]);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to run cohort diagnostics', $e);
        }
    }

    /**
     * POST /v1/cohort-definitions/compare
     *
     * Compute pairwise overlap between 2-4 generated cohorts.
     */
    public function compare(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cohort_ids' => 'required|array|min:2|max:4',
            'cohort_ids.*' => 'integer',
            'source_id' => 'required|integer|exists:sources,id',
        ]);

        try {
            $source = Source::with('daimons')->findOrFail($validated['source_id']);
            $result = $this->overlapService->computeOverlap(
                $validated['cohort_ids'],
                $source,
            );

            return response()->json(['data' => $result]);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to compute cohort overlap', $e);
        }
    }

    /**
     * GET /v1/cohort-definitions/stats
     *
     * Quick aggregate stats for cohort definitions.
     */
    public function stats(): JsonResponse
    {
        try {
            return response()->json([
                'total' => CohortDefinition::count(),
                'with_generations' => CohortDefinition::whereHas('generations', fn ($q) => $q->where('status', 'completed'))->count(),
                'public' => CohortDefinition::where('is_public', true)->count(),
                'tier_counts' => [
                    'study-ready' => CohortDefinition::where('quality_tier', 'study-ready')->count(),
                    'validated' => CohortDefinition::where('quality_tier', 'validated')->count(),
                    'draft' => CohortDefinition::where('quality_tier', 'draft')->count(),
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve stats', $e);
        }
    }

    /**
     * GET /v1/cohort-definitions/domains
     *
     * Return domain vocabulary with cohort counts per domain.
     */
    public function domains(): JsonResponse
    {
        try {
            $counts = CohortDefinition::whereNotNull('domain')
                ->selectRaw('domain, count(*) as count')
                ->groupBy('domain')
                ->pluck('count', 'domain');

            $result = collect(CohortDomain::cases())->map(fn (CohortDomain $d) => [
                'key' => $d->value,
                'label' => $d->label(),
                'count' => (int) ($counts[$d->value] ?? 0),
            ])->sortByDesc('count')->values();

            return response()->json($result);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve domains', $e);
        }
    }

    /**
     * POST /v1/cohort-definitions/from-bundle
     *
     * Create a cohort definition from a Care Gap condition bundle.
     * Builds concept sets and criteria from the bundle's condition concepts
     * and quality measure criteria.
     */
    public function createFromBundle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bundle_id' => 'required|integer|exists:condition_bundles,id',
            'include_measures' => 'boolean',
            'name' => 'nullable|string|max:255',
        ]);

        try {
            $bundle = ConditionBundle::with('measures')->findOrFail($validated['bundle_id']);
            // Default false: include_measures=true requires patients to satisfy ALL measure
            // criteria (Circe Type=ALL semantics), which produces empty cohorts for most
            // bundles since few patients have every quality measure documented in lookback.
            // Users who want compliant-population cohorts can opt in explicitly.
            $includeMeasures = $validated['include_measures'] ?? false;
            $name = $validated['name'] ?? "{$bundle->condition_name} Cohort";

            // Build concept sets
            $conceptSets = [];
            $conceptSetIndex = 0;

            // Resolve primary condition concept metadata from vocab
            $primaryMeta = DB::connection('vocab')
                ->table('vocab.concept')
                ->whereIn('concept_id', $bundle->omop_concept_ids)
                ->get(['concept_id', 'concept_name', 'domain_id', 'vocabulary_id', 'concept_class_id', 'standard_concept', 'concept_code'])
                ->keyBy('concept_id');

            // ConceptSet 0: Primary condition concepts from bundle
            $conditionItems = collect($bundle->omop_concept_ids)->map(function (int $id) use ($primaryMeta, $bundle) {
                $meta = $primaryMeta->get($id);

                return [
                    'concept' => [
                        'CONCEPT_ID' => $id,
                        'CONCEPT_NAME' => $meta->concept_name ?? $bundle->condition_name,
                        'DOMAIN_ID' => $meta->domain_id ?? 'Condition',
                        'VOCABULARY_ID' => $meta->vocabulary_id ?? 'SNOMED',
                        'CONCEPT_CLASS_ID' => $meta->concept_class_id ?? 'Clinical Finding',
                        'STANDARD_CONCEPT' => $meta->standard_concept ?? 'S',
                        'CONCEPT_CODE' => $meta->concept_code ?? '',
                    ],
                    'isExcluded' => false,
                    'includeDescendants' => true,
                    'includeMapped' => false,
                ];
            })->values()->all();

            $conceptSets[] = [
                'id' => $conceptSetIndex,
                'name' => "{$bundle->condition_name} Conditions",
                'expression' => ['items' => $conditionItems],
            ];
            $conceptSetIndex++;

            // Build additional criteria from measures
            $additionalCriteriaList = [];

            if ($includeMeasures && $bundle->measures->isNotEmpty()) {
                foreach ($bundle->measures as $measure) {
                    $conceptIds = $measure->numerator_criteria['concept_ids'] ?? [];
                    if (empty($conceptIds)) {
                        continue;
                    }

                    $domainType = $this->mapMeasureDomainToCriterionType($measure->domain);
                    if (! $domainType) {
                        continue;
                    }

                    // Resolve concept metadata from vocab for accurate names/vocabs
                    $conceptMeta = DB::connection('vocab')
                        ->table('vocab.concept')
                        ->whereIn('concept_id', $conceptIds)
                        ->get(['concept_id', 'concept_name', 'domain_id', 'vocabulary_id', 'concept_class_id', 'standard_concept', 'concept_code'])
                        ->keyBy('concept_id');

                    // Build concept set for this measure (OHDSI Circe ConceptSet format)
                    $measureItems = collect($conceptIds)->map(function (int $id) use ($conceptMeta, $measure) {
                        $meta = $conceptMeta->get($id);

                        return [
                            'concept' => [
                                'CONCEPT_ID' => $id,
                                'CONCEPT_NAME' => $meta->concept_name ?? $measure->measure_name,
                                'DOMAIN_ID' => $meta->domain_id ?? $this->mapDomainToOmop($measure->domain),
                                'VOCABULARY_ID' => $meta->vocabulary_id ?? null,
                                'CONCEPT_CLASS_ID' => $meta->concept_class_id ?? null,
                                'STANDARD_CONCEPT' => $meta->standard_concept ?? 'S',
                                'CONCEPT_CODE' => $meta->concept_code ?? '',
                            ],
                            'isExcluded' => false,
                            'includeDescendants' => true,
                            'includeMapped' => false,
                        ];
                    })->values()->all();

                    $conceptSets[] = [
                        'id' => $conceptSetIndex,
                        'name' => $measure->measure_name,
                        'expression' => ['items' => $measureItems],
                    ];

                    $lookbackDays = $measure->numerator_criteria['lookback_days'] ?? 365;

                    // OHDSI Circe StartWindow: look BACK from index date only.
                    // Start.Days = lookbackDays before index (Coeff -1 means "before")
                    // End.Days = 0 at index date (Coeff 1 means "after" by 0 days)
                    $additionalCriteriaList[] = [
                        'Criteria' => [$domainType => ['CodesetId' => $conceptSetIndex]],
                        'StartWindow' => [
                            'Start' => ['Days' => $lookbackDays, 'Coeff' => -1],
                            'End' => ['Days' => 0, 'Coeff' => 1],
                            'UseIndexEnd' => false,
                            'UseEventEnd' => false,
                        ],
                        'Occurrence' => ['Type' => 2, 'Count' => 1, 'IsDistinct' => false],
                        'RestrictVisit' => false,
                        'IgnoreObservationPeriod' => false,
                    ];

                    $conceptSetIndex++;
                }
            }

            // Assemble the expression
            $expression = [
                'ConceptSets' => $conceptSets,
                'PrimaryCriteria' => [
                    'CriteriaList' => [
                        ['ConditionOccurrence' => ['CodesetId' => 0, 'First' => true]],
                    ],
                    'ObservationWindow' => ['PriorDays' => 365, 'PostDays' => 0],
                ],
                'QualifiedLimit' => ['Type' => 'First'],
                'ExpressionLimit' => ['Type' => 'First'],
                'CollapseSettings' => ['CollapseType' => 'ERA', 'EraPad' => 0],
            ];

            if (! empty($additionalCriteriaList)) {
                $expression['AdditionalCriteria'] = [
                    'Type' => 'ALL',
                    'CriteriaList' => $additionalCriteriaList,
                    'Groups' => [],
                ];
            }

            $tags = array_filter([
                strtolower($bundle->bundle_code),
                strtolower($bundle->disease_category ?? ''),
                'from-bundle',
            ]);

            $cohortDef = CohortDefinition::create([
                'name' => $name,
                'description' => "Auto-generated from {$bundle->condition_name} care bundle. Includes primary condition criteria"
                    .($includeMeasures ? ' and quality measure inclusion rules.' : '.'),
                'expression_json' => $expression,
                'author_id' => $request->user()->id,
                'is_public' => false,
                'tags' => array_values($tags),
            ]);

            $cohortDef->load('author:id,name,email');

            return response()->json([
                'data' => $cohortDef,
                'message' => "Cohort definition created from {$bundle->condition_name} bundle.",
            ], 201);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to create cohort from bundle', $e);
        }
    }

    /**
     * Map quality measure domain to OHDSI criterion type.
     */
    private function mapMeasureDomainToCriterionType(string $domain): ?string
    {
        return match ($domain) {
            'measurement' => 'Measurement',
            'drug' => 'DrugExposure',
            'procedure' => 'ProcedureOccurrence',
            'observation' => 'Observation',
            'condition' => 'ConditionOccurrence',
            default => null,
        };
    }

    /**
     * Map quality measure domain to OMOP domain_id.
     */
    private function mapDomainToOmop(string $domain): string
    {
        return match ($domain) {
            'measurement' => 'Measurement',
            'drug' => 'Drug',
            'procedure' => 'Procedure',
            'observation' => 'Observation',
            'condition' => 'Condition',
            default => 'Observation',
        };
    }

    /**
     * POST /v1/cohort-definitions/{cohortDefinition}/deprecate
     *
     * Mark a cohort definition as deprecated, optionally pointing to a replacement.
     */
    public function deprecate(Request $request, CohortDefinition $cohortDefinition): JsonResponse
    {
        $validated = $request->validate([
            'superseded_by' => 'nullable|integer|exists:cohort_definitions,id',
        ]);

        if ($cohortDefinition->isDeprecated()) {
            return response()->json(['message' => 'Cohort is already deprecated.'], 422);
        }

        // Validate replacement is not itself deprecated
        if (! empty($validated['superseded_by'])) {
            /** @var CohortDefinition $replacement */
            $replacement = CohortDefinition::findOrFail($validated['superseded_by']);
            if ($replacement->isDeprecated()) {
                return response()->json([
                    'message' => 'Cannot supersede with a deprecated cohort.',
                ], 422);
            }
        }

        $cohortDefinition->update([
            'deprecated_at' => now(),
            'superseded_by' => $validated['superseded_by'] ?? null,
        ]);

        return response()->json([
            'data' => $cohortDefinition->fresh(['author:id,name,email', 'supersededByCohort:id,name']),
            'message' => 'Cohort deprecated.',
        ]);
    }

    /**
     * POST /v1/cohort-definitions/{cohortDefinition}/restore-active
     *
     * Restore a deprecated cohort definition to active status.
     */
    public function restoreActive(CohortDefinition $cohortDefinition): JsonResponse
    {
        if (! $cohortDefinition->isDeprecated()) {
            return response()->json(['message' => 'Cohort is not deprecated.'], 422);
        }

        $cohortDefinition->update([
            'deprecated_at' => null,
            'superseded_by' => null,
        ]);

        return response()->json([
            'data' => $cohortDefinition->fresh('author:id,name,email'),
            'message' => 'Cohort restored to active.',
        ]);
    }

    /**
     * Build a standardized error response for database/service failures.
     */
    private function errorResponse(string $message, \Throwable $exception): JsonResponse
    {
        $response = [
            'error' => $message,
            'message' => $exception->getMessage(),
        ];

        if (config('app.debug')) {
            $response['trace'] = $exception->getTraceAsString();
        }

        return response()->json($response, 500);
    }
}
