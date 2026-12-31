<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class RService
{
    private string $baseUrl;

    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = (string) config('services.darkstar.url');
        $this->timeout = (int) config('services.darkstar.timeout', 7200);
    }

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $response = Http::timeout(5)->get("{$this->baseUrl}/health");

        return $response->json();
    }

    /**
     * Run CohortMethod estimation via the R sidecar.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public function runEstimation(array $spec): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/analysis/estimation/run", $spec);

        if (isset($spec['study_run']) && ! $response->successful()) {
            throw new \RuntimeException('The reserved estimation request did not complete successfully.');
        }

        return $response->json() ?? [
            'status' => 'error',
            'message' => 'Darkstar returned a non-JSON or empty response for estimation (HTTP '.$response->status().'). Check the Darkstar/R sidecar logs and HADES CohortMethod availability.',
        ];
    }

    /**
     * Run an overlap-weighted (ATO) population-level estimation. Returns the same
     * normalized shape as runEstimation (estimates / propensity_score / calibration
     * / covariate_balance) but with exact ATO overlap weights + a weighted Cox.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public function runOverlapWeighting(array $spec): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/analysis/overlap-weighting/run", $spec);

        return $response->json() ?? [
            'status' => 'error',
            'message' => 'Darkstar returned a non-JSON or empty response for overlap weighting (HTTP '.$response->status().').',
        ];
    }

    /**
     * Empirically calibrate effect estimates against negative controls.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public function runCalibration(array $spec): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/analysis/calibrate", $spec);

        return $response->json() ?? [
            'status' => 'error',
            'message' => 'Darkstar returned empty response (HTTP '.$response->status().')',
        ];
    }

    /**
     * Run PatientLevelPrediction via the R sidecar.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public function runPrediction(array $spec): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/analysis/prediction/run", $spec);

        return $response->json() ?? [
            'status' => 'error',
            'message' => 'Darkstar returned empty response (HTTP '.$response->status().')',
        ];
    }

    /**
     * Run Self-Controlled Case Series via the R sidecar.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public function runSccs(array $spec): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/analysis/sccs/run", $spec);

        return $response->json() ?? [
            'status' => 'error',
            'message' => 'Darkstar returned a non-JSON or empty response for SCCS (HTTP '.$response->status().'). Check the Darkstar/R sidecar logs and HADES SelfControlledCaseSeries availability.',
        ];
    }

    /**
     * Run SelfControlledCohort via the R sidecar.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public function runSelfControlledCohort(array $spec): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/analysis/self-controlled-cohort/run", $spec);

        return $response->json() ?? [
            'status' => 'error',
            'message' => 'Darkstar returned empty response (HTTP '.$response->status().')',
        ];
    }

    /**
     * Run PheValuator phenotype validation via the R sidecar.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public function runPhenotypeValidation(array $spec): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/analysis/phenotype-validation/run", $spec);

        return $response->json() ?? [
            'status' => 'error',
            'message' => 'Darkstar returned empty response (HTTP '.$response->status().')',
        ];
    }

    /**
     * Run Evidence Synthesis meta-analysis via the R sidecar.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public function runEvidenceSynthesis(array $spec): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/analysis/evidence-synthesis/run", $spec);

        return $response->json() ?? [
            'status' => 'error',
            'message' => 'Darkstar returned a non-JSON or empty response for evidence synthesis (HTTP '.$response->status().'). Check the Darkstar/R sidecar logs and HADES EvidenceSynthesis availability.',
        ];
    }

    /**
     * Submit an analysis job for async execution.
     *
     * @param  string  $type  Analysis type: estimation, prediction, sccs
     * @param  array<string, mixed>  $spec
     * @return array{status: string, job_id: string}
     */
    public function submitAsync(string $type, array $spec): array
    {
        try {
            $response = Http::timeout(30)
                ->post("{$this->baseUrl}/jobs/submit", array_merge($spec, ['type' => $type]));

            return $response->json() ?? ['status' => 'error', 'message' => 'Empty response'];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => 'Darkstar unavailable: '.$e->getMessage()];
        }
    }

    /**
     * Poll for async job status/result.
     *
     * @return array{status: string, job_id: string, result?: array}
     */
    public function pollJob(string $jobId): array
    {
        try {
            $response = Http::timeout(10)
                ->get("{$this->baseUrl}/jobs/status/{$jobId}");

            return $response->json() ?? ['status' => 'error', 'message' => 'Empty response'];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => 'Darkstar unavailable: '.$e->getMessage()];
        }
    }

    /**
     * Cancel an async job.
     *
     * @return array{status: string, job_id: string}
     */
    public function cancelJob(string $jobId): array
    {
        try {
            $response = Http::timeout(10)
                ->post("{$this->baseUrl}/jobs/cancel/{$jobId}");

            return $response->json() ?? ['status' => 'error', 'message' => 'Empty response'];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => 'Darkstar unavailable: '.$e->getMessage()];
        }
    }
}
