<?php

namespace App\Http\Requests;

use App\Services\WhatsAppService;
use Illuminate\Foundation\Http\FormRequest;

class SendTemplateMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('to') && is_string($this->input('to'))) {
            $this->merge([
                'to' => WhatsAppService::normalizePhoneNumber($this->input('to')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'to' => ['required', 'string', 'regex:/^[1-9]\d{7,14}$/'],
            'template_name' => ['required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'language_code' => ['required', 'string', 'max:20', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/'],
            'parameters' => ['sometimes', 'array'],
            'parameters.*' => ['nullable'],
            'components' => ['sometimes', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'to.regex' => 'The recipient phone number must include country code and contain 8 to 15 digits (e.g., 919876543210).',
            'template_name.regex' => 'Template name must contain lowercase alphanumeric characters and underscores only.',
            'language_code.regex' => 'Language code must be a valid Meta locale (e.g., en_US, en, hi).',
        ];
    }
}
