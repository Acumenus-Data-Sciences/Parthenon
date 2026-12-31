<?php

declare(strict_types=1);

namespace App\Services\Studies\Runs;

use App\Enums\DaimonType;
use App\Enums\GateStage;
use App\Models\App\DqdResult;
use App\Models\App\Source;
use App\Models\App\StudyRun;
use App\Models\App\StudyRunItem;
use App\Services\Dqd\DqdCheckRegistry;
use App\Services\Dqd\DqdEngineService;
use App\Support\Hashing\DefinitionHasher;
use Illuminate\Support\Str;

final readonly class RunQualityEvidence
{
    public function __construct(
        private DqdCheckRegistry $registry,
        private DqdEngineService $engine,
        private LocalRunItems $items,
        private DefinitionHasher $hash,
    ) {}

    /** @return array<string, array<string, mixed>> */
    public function plan(Source $source): array
    {
        $cdm = $source->getTableQualifier(DaimonType::CDM);
        $vocab = $source->getTableQualifier(DaimonType::Vocabulary);
        RunEvidenceMismatch::check($cdm !== null && $vocab !== null, 'check source');
        $plan = [];
        foreach ($this->registry->all() as $check) {
            $id = $check->checkId();
            RunEvidenceMismatch::check(trim($id) !== '' && ! isset($plan[$id]), 'unique check ID');
            $plan[$id] = [
                'severity' => $check->severity(), 'threshold' => $check->threshold(),
                'sql_digest' => $this->hash->hashExpression([$check->sqlTotal($cdm, $vocab), $check->sqlViolated($cdm, $vocab)]),
            ];
        }
        RunEvidenceMismatch::check($plan !== [], 'DQD registry');
        ksort($plan);

        return $plan;
    }

    public function reserve(StudyRun $run): void
    {
        $this->items->reserve($run, 'default', ['check_ids' => array_keys($run->manifest_json['checks'])],
            ['dqd_run_id' => (string) Str::uuid()]);
    }

    public function execute(StudyRun $run, Source $source): void
    {
        $item = $this->items->exact($run, GateStage::DataQuality, ['default'], false)['default'];
        $ids = $item->expected_input_json['check_ids'];
        RunEvidenceMismatch::check($item->dqd_run_id !== null && ! DqdResult::where('run_id', $item->dqd_run_id)->exists(), 'fresh DQD UUID');
        $job = $this->engine->runAll($source, $item->dqd_run_id, $item->source_release_id);
        RunEvidenceMismatch::check($job['runId'] === $item->dqd_run_id && $job['failed'] === 0
            && $job['completed'] === count($ids) && count($job['results']) === count($ids), 'terminal DQD job');
        $left = array_fill_keys($ids, true);
        foreach ($job['results'] as $result) {
            $id = $result['check_id'] ?? null;
            RunEvidenceMismatch::check(is_string($id) && isset($left[$id]) && ($result['status'] ?? null) === 'completed'
                && ! isset($result['error']), 'DQD execution');
            unset($left[$id]);
        }
    }

    public function verify(StudyRun $run, bool $complete = false): void
    {
        $item = $this->items->exact($run, GateStage::DataQuality, ['default'], ! $complete)['default'];
        $checks = $this->checks($run, $item);
        if ($complete) {
            $this->items->complete($item, ['checks' => $checks]);
        } else {
            RunEvidenceMismatch::check($item->result_digest === $this->hash->hashExpression([
                'status' => 'completed', 'checks' => $checks,
            ]), 'unchanged DQD results');
        }
    }

    /** @return list<array<string, mixed>> */
    private function checks(StudyRun $run, StudyRunItem $item): array
    {
        $plan = $run->manifest_json['checks'];
        $checks = [];
        $rows = DqdResult::where('run_id', $item->dqd_run_id)->orderBy('check_id')->sharedLock()->get();
        foreach ($rows as $row) {
            $id = $row->check_id;
            $percentage = $row->total_rows > 0 ? $row->violated_rows / $row->total_rows * 100 : 0.0;
            RunEvidenceMismatch::check(isset($plan[$id]) && $row->source_id === $item->source_id
                && $row->release_id === $item->source_release_id && $row->created_at?->gte($item->started_at)
                && $row->created_at->lte($item->finished_at ?? now()) && ! isset($row->details['error'])
                && $row->violation_percentage === round($percentage, 4) && $row->passed === ($percentage <= $row->threshold)
                && $row->severity === $plan[$id]['severity'] && $row->threshold === (float) $plan[$id]['threshold'],
                'completed check on the pinned release');
            $checks[] = [
                'id' => $row->id, 'check_id' => $id, 'status' => 'completed', 'passed' => $row->passed,
                'severity' => $row->severity, 'threshold' => $row->threshold, 'violated_rows' => $row->violated_rows,
                'total_rows' => $row->total_rows, 'violation_percentage' => $row->violation_percentage,
            ];
            unset($plan[$id]);
        }
        RunEvidenceMismatch::check($plan === [], 'complete DQD check set');

        return $checks;
    }
}
