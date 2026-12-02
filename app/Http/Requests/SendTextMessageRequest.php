<?php

namespace App\Http\Requests;

use App\Services\WhatsAppService;
use Illuminate\Foundation\Http\FormRequest;

class SendTextMessageRequest extends FormRequest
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
            'message' => ['required', 'string', 'min:1', 'max:4096'],
            'preview_url' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'to.regex' => 'The recipient phone number must include country code and contain 8 to 15 digits (e.g., 919876543210).',
        ];
    }
}
