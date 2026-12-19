<?php

namespace App\Http\Requests\Transactions;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAttachmentRequest extends FormRequest
{
    /**
     * Images or PDF, at most 10 MB (FR-012).
     *
     * @var list<string>
     */
    public const FILE_RULES = ['file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'];

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('transaction'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['file' => ['required', ...self::FILE_RULES]];
    }
}
