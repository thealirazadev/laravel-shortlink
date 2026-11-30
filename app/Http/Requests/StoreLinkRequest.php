<?php

namespace App\Http\Requests;

use App\Rules\SafeTargetUrl;
use Illuminate\Foundation\Http\FormRequest;

class StoreLinkRequest extends FormRequest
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
        return [
            'target_url' => ['bail', 'required', 'string', 'max:2048', 'url:http,https', new SafeTargetUrl($this)],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
