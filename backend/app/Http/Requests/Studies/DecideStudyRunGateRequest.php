<?php

declare(strict_types=1);

namespace App\Http\Requests\Studies;

use Illuminate\Foundation\Http\FormRequest;

final class DecideStudyRunGateRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The gate service rechecks the study role inside the transaction.
        return $this->user()?->can('studies.edit') === true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $requiresRationale = $this->route()?->getActionMethod() === 'override'
            || $this->user()?->hasRole('super-admin');

        return [
            'command_id' => ['required', 'uuid'],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'rationale' => [$requiresRationale ? 'required' : 'nullable', 'string', 'min:10', 'max:2000'],
        ];
    }
}
