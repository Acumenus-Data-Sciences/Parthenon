<?php

declare(strict_types=1);

namespace App\Services\Studies\Gates;

use App\Enums\GateStage;
use App\Models\App\StudyGate;
use App\Models\App\StudyRun;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** All coordinates of a decision within one run, excluding its revision. */
final readonly class RunGateKey
{
    public function __construct(
        public GateStage $stage,
        public string $key = 'default',
        public string $scope = 'local',
        public ?int $siteId = null,
    ) {
        if (! preg_match('/^[a-zA-Z0-9_:-]{1,64}$/D', $key)
            || ! in_array($scope, ['local', 'site', 'pooled'], true)
            || ($scope === 'site') !== ($siteId !== null) || ($siteId !== null && $siteId < 1)) {
            throw ValidationException::withMessages(['gate' => 'Invalid key, scope or site for this run.']);
        }
    }

    public static function fromGate(StudyGate $gate): self
    {
        return new self($gate->getAttribute('stage'), $gate->gate_key, $gate->scope, $gate->site_id);
    }

    /** @return array{stage: string, gate_key: string, scope: string, site_id: int|null} */
    public function attributes(): array
    {
        return ['stage' => $this->stage->value, 'gate_key' => $this->key, 'scope' => $this->scope, 'site_id' => $this->siteId];
    }

    /** @return HasMany<StudyGate, StudyRun> */
    public function history(StudyRun $run): HasMany
    {
        return $run->gates()->where('study_id', $run->study_id)
            ->where($this->attributes())->orderByDesc('revision');
    }

    public function isReview(): bool
    {
        return in_array($this->stage, [GateStage::Design, GateStage::Phenotype, GateStage::Publication], true);
    }

    public function canOverride(): bool
    {
        return in_array($this->stage, [GateStage::CohortDiagnostics, GateStage::DataQuality], true);
    }
}
