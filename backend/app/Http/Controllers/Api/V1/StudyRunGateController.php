<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Audit\Exceptions\AuditWriteException;
use App\Http\Controllers\Controller;
use App\Models\App\Study;
use App\Models\App\StudyGate;
use App\Models\App\StudyRun;
use App\Models\User;
use App\Services\Studies\Gates\RunGateEvidence;
use App\Services\Studies\Gates\StudyRunGateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StudyRunGateController extends Controller
{
    public function __construct(
        private readonly StudyRunGateService $gates,
        private readonly RunGateEvidence $evidence,
    ) {}

    public function index(Request $request, Study $study, StudyRun $run): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasRole(['admin', 'super-admin'])
            || Study::query()->whereKey($study->id)->accessibleBy($actor->id)->exists(), 404);
        $this->evidence->assertTenant($run);

        // A concurrent decision increments the run revision in the same
        // transaction as the insert. Never label a newer row with an older cursor.
        $history = $run->gates()->where('study_id', $study->id)
            ->whereRaw("(evidence_json->>'run_revision')::integer <= ?", [$run->revision])
            ->orderByDesc('revision')->orderByDesc('id')->get();
        $seen = [];
        $data = [];
        foreach ($history as $gate) {
            $key = implode('|', [$gate->scope, $gate->site_id, $gate->stage->value, $gate->gate_key]);
            $data[] = $this->present($gate) + ['current' => ! isset($seen[$key])];
            $seen[$key] = true;
        }

        return response()->json([
            'study_id' => $study->id, 'run_id' => $run->id, 'revision' => $run->revision,
            'gating_enabled' => (bool) config('studies.gating_enabled'), 'data' => $data,
        ]);
    }

    public function approve(Request $request, Study $study, StudyRun $run, int $gateId): JsonResponse
    {
        return $this->decide($request, $run, $gateId, false);
    }

    public function override(Request $request, Study $study, StudyRun $run, int $gateId): JsonResponse
    {
        return $this->decide($request, $run, $gateId, true);
    }

    private function decide(Request $request, StudyRun $run, int $gateId, bool $override): JsonResponse
    {
        $input = $request->validate([
            'command_id' => ['required', 'uuid'],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'rationale' => [$override ? 'required' : 'nullable', 'string', 'min:10', 'max:2000'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $revision = (int) $input['expected_revision'];
        try {
            $gate = $override
                ? $this->gates->override($run, $gateId, $actor, $revision, $input['command_id'], $input['rationale'])
                : $this->gates->approve($run, $gateId, $actor, $revision, $input['command_id'], $input['rationale'] ?? null);
        } catch (AuditWriteException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json([
            'study_id' => $run->study_id, 'run_id' => $run->id, 'revision' => $gate->evidence_json['run_revision'],
            'data' => $this->present($gate),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(StudyGate $gate): array
    {
        // No raw results, command hashes, input manifests or artifact contents.
        return $gate->only([
            'id', 'stage', 'gate_key', 'scope', 'site_id', 'revision', 'status', 'decision',
            'decided_by', 'decided_at', 'override_rationale', 'metrics_json', 'threshold_json',
        ]) + [
            'previous_gate_id' => $gate->evidence_json['previous_gate_id'] ?? null,
            'origin_gate_id' => $gate->evidence_json['origin_gate_id'] ?? null,
            'origin_run_id' => $gate->evidence_json['origin_run_id'] ?? null,
        ];
    }
}
