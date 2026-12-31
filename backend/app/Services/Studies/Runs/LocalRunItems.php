<?php

declare(strict_types=1);

namespace App\Services\Studies\Runs;

use App\Enums\GateStage;
use App\Models\App\StudyRun;
use App\Models\App\StudyRunItem;
use App\Support\Hashing\DefinitionHasher;

/** All input coordinates are fixed before dispatch. Only terminal evidence is appended. */
final readonly class LocalRunItems
{
    public function __construct(private DefinitionHasher $hash) {}

    public function assertExecuting(StudyRun $run): StudyRun
    {
        $locked = StudyRun::query()->lockForUpdate()->findOrFail($run->id);
        RunEvidenceMismatch::check(config('studies.gating_enabled') && $locked->state === 'executing'
            && $locked->finished_at === null && $locked->stage === $run->stage
            && $locked->revision === $run->revision, 'active run revision');

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $reservation
     */
    public function reserve(StudyRun $run, string $key, array $input, array $reservation): StudyRunItem
    {
        $source = $run->manifest_json['sources'][0];
        $expected = [
            'run_id' => $run->id, 'run_input_digest' => $run->input_digest, 'run_started_at' => $run->started_at?->getTimestamp(),
            'stage' => $run->stage, 'item_key' => $key, 'source' => $source, 'reservation' => $reservation,
        ] + $input;

        return $run->items()->create($reservation + [
            'study_id' => $run->study_id, 'stage' => $run->stage, 'item_key' => $key,
            'source_id' => $source['source_id'], 'source_release_id' => $source['source_release_id'],
            'scope' => 'local', 'state' => 'running', 'started_at' => now(),
            'expected_input_json' => $expected, 'input_digest' => $this->hash->hashExpression($expected),
        ])->refresh();
    }

    /** @param array<string, mixed> $result */
    public function complete(StudyRunItem $item, array $result): void
    {
        $result = ['status' => 'completed'] + $result;
        RunEvidenceMismatch::check($item->state === 'running' && $item->result_digest === null && $item->update([
            'state' => 'completed', 'finished_at' => now(), 'revision' => $item->revision + 1,
            'result_manifest_json' => $result, 'result_digest' => $this->hash->hashExpression($result),
        ]), 'item completion');
    }

    /**
     * Verify the whole set, including unanticipated siblings, under the run lock.
     *
     * @param  list<string>  $keys
     * @return array<string, StudyRunItem>
     */
    public function exact(StudyRun $run, GateStage $stage, array $keys, bool $completed = true): array
    {
        $items = $run->items()->where('stage', $stage->value)->orderBy('id')->get();
        $remaining = array_fill_keys($keys, true);
        RunEvidenceMismatch::check($keys !== [] && count($keys) === count($remaining) && $items->count() === count($keys), 'item set');

        $byKey = [];
        foreach ($items as $item) {
            $expected = $item->expected_input_json;
            $source = $run->manifest_json['sources'][0];
            RunEvidenceMismatch::check(isset($remaining[$item->item_key]) && $item->scope === 'local'
                && $item->study_id === $run->study_id && $item->source_id === $source['source_id']
                && $item->source_release_id === $source['source_release_id']
                && ($expected['source'] ?? null) === $source
                && ($expected['stage'] ?? null) === $stage->value && ($expected['item_key'] ?? null) === $item->item_key
                && ($expected['run_id'] ?? null) === $run->id && ($expected['run_input_digest'] ?? null) === $run->input_digest
                && ($expected['run_started_at'] ?? null) === $run->started_at?->getTimestamp()
                && $item->input_digest === $this->hash->hashExpression($expected)
                && $run->started_at !== null && $item->started_at?->gte($run->started_at)
                && $item->started_at->lte(now()), 'item identity');
            $reserved = array_filter($item->only([
                'cohort_generation_id', 'dqd_run_id', 'study_analysis_id', 'analysis_type', 'analysis_id',
                'analysis_execution_id', 'study_execution_id',
            ]));
            RunEvidenceMismatch::check($reserved !== [] && is_array($expected['reservation'] ?? null)
                && $this->hash->hashExpression($expected['reservation']) === $this->hash->hashExpression($reserved), 'typed reservation');
            if ($completed) {
                RunEvidenceMismatch::check($item->state === 'completed' && $item->finished_at?->gte($item->started_at)
                    && $item->finished_at->lte(now()) && ($item->result_manifest_json['status'] ?? null) === 'completed'
                    && $item->result_digest === $this->hash->hashExpression($item->result_manifest_json), 'item result');
            } else {
                RunEvidenceMismatch::check($item->state === 'running' && $item->finished_at === null
                    && $item->result_digest === null && $item->result_manifest_json === null, 'unconsumed item');
            }
            unset($remaining[$item->item_key]);
            $byKey[$item->item_key] = $item;
        }

        return $byKey;
    }
}
