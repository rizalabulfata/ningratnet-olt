<?php

namespace App\Http\Requests;

use App\Domain\Olt\Drivers\OltDriver;
use App\Enums\DeviceTransport;
use App\Enums\DeviceType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeviceRequest extends FormRequest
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
        $device = $this->route('device');
        $deviceId = is_object($device) && method_exists($device, 'getKey') ? $device->getKey() : null;
        $isUpdate = $deviceId !== null;

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('devices', 'name')->ignore($deviceId)],
            'host' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'transport' => ['sometimes', 'required', Rule::enum(DeviceTransport::class)],
            'web_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'type' => ['required', Rule::enum(DeviceType::class)],
            'vendor' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'command_profile_id' => ['nullable', 'integer', 'exists:command_profiles,id'],
            'group_id' => ['nullable', 'integer', 'exists:device_groups,id'],
            'driver' => [
                'nullable',
                'string',
                'max:255',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && $value !== '' && (! class_exists($value) || ! is_subclass_of($value, OltDriver::class))) {
                        $fail('The selected driver must implement OltDriver.');
                    }
                },
            ],
            'username' => ['required', 'string', 'max:120'],
            'password' => [$isUpdate ? 'nullable' : 'required', 'string', 'max:255'],
            'enable_password' => ['nullable', 'string', 'max:255'],
            'clear_enable_password' => ['nullable', 'boolean'],
            'web_username' => ['nullable', 'string', 'max:120'],
            'web_password' => ['nullable', 'string', 'max:255'],
            'clear_web_password' => ['nullable', 'boolean'],
            'max_sessions' => ['required', 'integer', 'min:1', 'max:20'],
            'is_active' => ['boolean'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:40'],
        ];
    }
}
