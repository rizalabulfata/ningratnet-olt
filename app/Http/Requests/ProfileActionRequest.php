<?php

namespace App\Http\Requests;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Parsers\ParserFactory;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileActionRequest extends FormRequest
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
        $supportedParsers = app(ParserFactory::class)->supportedTypes();

        $regexRule = static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            if (! is_string($value) || @preg_match($value, '') === false) {
                $fail("The {$attribute} regex pattern is invalid.");
            }
        };

        return [
            'action_key' => ['required', Rule::enum(ActionKey::class)],
            'commands' => ['required', 'array', 'min:1'],
            'commands.*' => ['required', 'string', 'max:500'],
            'parser' => ['nullable', 'array'],
            'parser.type' => ['nullable', 'string', Rule::in($supportedParsers)],
            'parser.pattern' => ['nullable', 'string', $regexRule],
            'parser.header_pattern' => ['nullable', 'string', $regexRule],
            'parser.mode' => ['nullable', 'string', Rule::in(['whitespace', 'fixed'])],
            'parser.skip_patterns' => ['nullable', 'array'],
            'parser.skip_patterns.*' => ['string', $regexRule],
            'parser.columns' => ['nullable', 'array'],
            'parser.casts' => ['nullable', 'array'],
            'parser.fields' => ['nullable', 'array'],
            'is_write' => ['boolean'],
            'cache_ttl' => ['required', 'integer', 'min:0', 'max:86400'],
            'sample_output' => ['nullable', 'string'],
        ];
    }
}
