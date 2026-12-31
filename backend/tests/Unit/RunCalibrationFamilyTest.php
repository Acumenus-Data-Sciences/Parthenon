<?php

declare(strict_types=1);

use App\Services\Studies\Runs\RunCalibrationFamily;
use App\Services\Studies\Runs\RunEvidenceMismatch;

beforeEach(function () {
    $this->contract = [
        'contrasts' => [['key' => 'other'], ['key' => 'main']],
        'primary_contrast_key' => 'main', 'primary_outcome_key' => 'response',
        'secondary_hypotheses' => [
            ['contrast_key' => 'other', 'outcome_key' => 'response'],
            ['contrast_key' => 'main', 'outcome_key' => 'safety'],
            ['contrast_key' => 'other', 'outcome_key' => 'safety'],
        ],
    ];
    $this->rows = [
        'other' => ['response' => ['calibrated_p' => .03], 'safety' => ['calibrated_p' => .4]],
        'main' => ['safety' => ['calibrated_p' => .01], 'response' => ['calibrated_p' => .001]],
    ];
});

it('corrects all calibrated secondaries together regardless of row order and excludes exactly the primary pair', function () {
    $result = RunCalibrationFamily::adjust($this->contract, $this->rows, []);
    expect($result['main']['response'])->toBe(['calibrated_p' => .001])
        ->and($result['main']['safety']['calibrated_adjusted_p'])->toBe(.03)
        ->and($result['other']['response']['calibrated_adjusted_p'])->toBe(.045)
        ->and($result['other']['safety']['calibrated_adjusted_p'])->toEqualWithDelta(.4, 1e-14);

    $this->contract['secondary_hypotheses'] = array_reverse($this->contract['secondary_hypotheses']);
    expect(RunCalibrationFamily::adjust($this->contract, array_reverse($this->rows, true), []))->toEqual($result);
});

it('keeps the full denominator when a secondary fails S5 and writes nothing for it', function () {
    unset($this->rows['other']);
    $result = RunCalibrationFamily::adjust($this->contract, $this->rows, ['other']);
    expect($result)->not->toHaveKey('other')
        ->and($result['main']['safety']['calibrated_adjusted_p'])->toBe(.03);
});

it('refuses to shrink or extend the family or treat missing evidence as a failed contrast', function () {
    $bad = $this->rows;
    unset($bad['main']['safety']);
    $extra = $this->rows;
    $extra['main']['undeclared'] = ['calibrated_p' => 0];
    foreach ([$bad, $extra, ['main' => $this->rows['main']]] as $rows) {
        expect(fn () => RunCalibrationFamily::adjust($this->contract, $rows, []))->toThrow(RunEvidenceMismatch::class);
    }
    expect(fn () => RunCalibrationFamily::adjust($this->contract, ['other' => $this->rows['other']], ['main']))
        ->toThrow(RunEvidenceMismatch::class);
});

it('rejects unusable secondary p values', function (mixed $p) {
    $this->rows['other']['response']['calibrated_p'] = $p;
    expect(fn () => RunCalibrationFamily::adjust($this->contract, $this->rows, []))->toThrow(RunEvidenceMismatch::class);
})->with([null, true, INF, NAN, -0.1, 1.1, '0.1']);
