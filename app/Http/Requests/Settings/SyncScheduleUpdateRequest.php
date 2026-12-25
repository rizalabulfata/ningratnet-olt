<?php

namespace App\Http\Requests\Settings;

use App\Services\Ops\OnuSyncSchedule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncScheduleUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.update') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'interval' => ['required', 'string', Rule::in(OnuSyncSchedule::allowedIntervals())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'interval.in' => 'Select a supported sync interval (disabled, or 5, 10, 15, 30, or 60 minutes). Sub-5-minute intervals are disallowed to protect OLT Telnet/Web sessions and queue stability.',
        ];
    }
}
