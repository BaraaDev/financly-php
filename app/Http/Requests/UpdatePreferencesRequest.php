<?php

namespace App\Http\Requests;

use App\Enums\Appearance;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'locale' => ['sometimes', Rule::in(SetLocale::SUPPORTED)],
            'appearance' => ['sometimes', Rule::enum(Appearance::class)],
        ];
    }
}
