<?php

namespace App\Http\Requests;

use App\Models\CommandProfile;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CommandProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $profile = $this->route('commandProfile');
        $profileId = $profile instanceof CommandProfile ? $profile->id : null;

        $regexRule = static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            if (! is_string($value) || @preg_match($value, '') === false) {
                $fail('The regex pattern is invalid.');
            }
        };

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('command_profiles', 'name')->ignore($profileId)],
            'vendor' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:1000'],
            'extends_id' => [
                'nullable',
                'integer',
                'exists:command_profiles,id',
                static function (string $attribute, mixed $value, Closure $fail) use ($profileId): void {
                    if ($profileId === null || $value === null || $value === '') {
                        return;
                    }

                    $candidateId = (int) $value;

                    if ($candidateId === $profileId) {
                        $fail('A profile cannot extend itself.');

                        return;
                    }

                    $visited = [$profileId => true];
                    $currentId = $candidateId;

                    while ($currentId !== null) {
                        if (isset($visited[$currentId])) {
                            $fail('Circular profile inheritance is not allowed.');

                            return;
                        }

                        $visited[$currentId] = true;
                        $currentId = CommandProfile::query()->whereKey($currentId)->value('extends_id');
                        $currentId = $currentId !== null ? (int) $currentId : null;
                    }
                },
            ],
            'login' => ['nullable', 'array'],
            'login.username_prompt' => ['nullable', 'string', $regexRule],
            'login.password_prompt' => ['nullable', 'string', $regexRule],
            'login.prompt_pattern' => ['nullable', 'string', $regexRule],
            'login.privileged_prompt_pattern' => ['nullable', 'string', $regexRule],
            'login.enable_command' => ['nullable', 'string', 'max:80'],
            'login.enable_prompt' => ['nullable', 'string', $regexRule],
            'login.pager_pattern' => ['nullable', 'string', $regexRule],
            'login.pager_continue' => ['nullable', 'string', 'max:10'],
            'login.error_pattern' => ['nullable', 'string', $regexRule],
            'login.auth_failure_pattern' => ['nullable', 'string', $regexRule],
            'login.post_login' => ['nullable', 'array'],
            'login.post_login.*' => ['string', 'max:255'],
            'timeouts' => ['nullable', 'array'],
            'timeouts.connect' => ['nullable', 'integer', 'min:1', 'max:120'],
            'timeouts.login' => ['nullable', 'integer', 'min:1', 'max:120'],
            'timeouts.command' => ['nullable', 'integer', 'min:1', 'max:120'],
        ];
    }
}
