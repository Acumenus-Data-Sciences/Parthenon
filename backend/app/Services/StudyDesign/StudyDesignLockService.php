<?php

namespace App\Services\StudyDesign;

use App\Models\App\Study;
use App\Models\App\StudyArtifact;
use App\Models\App\StudyDesignAsset;
use App\Models\App\StudyDesignSession;
use App\Models\App\StudyDesignVersion;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class StudyDesignLockService
{
    public function __construct(
        private readonly StudyDesignReadinessService $readinessService,
        private readonly StudyExecutionContract $contracts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function readiness(Study $study, StudyDesignSession $session, StudyDesignVersion $version): array
    {
        return $this->readinessService->lockReadiness($study, $session, $version);
    }

    /**
     * @return array{data: StudyDesignVersion, package_artifact: StudyArtifact, readiness: array<string, mixed>}
     */
    public function lock(Study $study, StudyDesignSession $session, StudyDesignVersion $version, int $userId): array
    {
        $lockedAt = now();
        $assets = StudyDesignAsset::query()->where('session_id', $session->id)->where('version_id', $version->id)->get();
        $contract = $this->contracts->prepare($study, $version, $assets);
        $provenance = $version->getAttribute('provenance_json') ?? [];
        unset($provenance['execution_contract_sha256'], $provenance['execution_contract_review']);
        $seal = [];
        if ($contract !== null) {
            $spec = $version->getAttribute('normalized_spec_json');
            $spec['validation_plan']['execution_contract'] = $contract;
            $version->setAttribute('normalized_spec_json', $spec);
            $seal = [
                'execution_contract_sha256' => $this->contracts->digest($contract),
                'execution_contract_review' => ['user_id' => $userId, 'reviewed_at' => $lockedAt->toISOString()],
            ];
        }

        $manifest = [
            'study' => ['id' => $study->id, 'slug' => $study->slug, 'title' => $study->title],
            'session' => $session->only(['id', 'title', 'source_mode']),
            'version' => $version->only(['id', 'version_number', 'intent_json', 'normalized_spec_json']),
            'assets' => $assets->toArray(),
            ...$seal,
            'locked_at' => $lockedAt->toISOString(),
            'standards' => ['OMOP CDM', 'OHDSI ATLAS/Circe', 'HADES'],
        ];
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $sha = hash('sha256', $json);
        $path = "study-packages/{$study->slug}/design-session-{$session->id}-version-{$version->id}.json";

        if (! Storage::disk('local')->put($path, $json)) {
            throw new RuntimeException('Could not save the design manifest.');
        }

        $artifact = StudyArtifact::create([
            'study_id' => $study->id,
            'artifact_type' => 'study_design_package',
            'title' => "Study Design Package v{$version->version_number}",
            'description' => 'Locked OHDSI-aligned Study Designer package manifest.',
            'version' => (string) $version->version_number,
            'file_path' => $path,
            'file_size_bytes' => strlen($json),
            'mime_type' => 'application/json',
            'url' => "/api/v1/studies/{$study->slug}/artifacts/{artifact}/download",
            'metadata' => ['sha256' => $sha, 'version_id' => $version->id, 'session_id' => $session->id, ...$seal],
            'uploaded_by' => $userId,
            'is_current' => true,
        ]);
        $artifact->update(['url' => "/api/v1/studies/{$study->slug}/artifacts/{$artifact->id}/download"]);

        $version->update([
            'status' => 'locked',
            'locked_at' => $lockedAt,
            'provenance_json' => array_merge($provenance, $seal, [
                'package_manifest_sha256' => $sha,
                'package_artifact_id' => $artifact->id,
            ]),
        ]);
        $session->update(['status' => 'locked', 'active_version_id' => $version->id]);

        $freshSession = $session->fresh() ?? $session;
        $freshVersion = $version->fresh() ?? $version;

        return [
            'data' => $freshVersion,
            'package_artifact' => $artifact->fresh() ?? $artifact,
            'readiness' => $this->readiness($study, $freshSession, $freshVersion),
        ];
    }
}
