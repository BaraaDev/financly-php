<?php

namespace App\Http\Requests\Debts;

use App\Enums\FollowUpChannel;
use App\Support\Finance\Clock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('pay', $this->route('debt'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::rulesFor();
    }

    /**
     * Shared by the API request and App\Livewire\Debts\FollowUpForm.
     *
     * @return array<string, array<mixed>>
     */
    public static function rulesFor(): array
    {
        return [
            'channel' => ['required', Rule::enum(FollowUpChannel::class)],
            'note' => ['nullable', 'string', 'max:2000'],
            'next_follow_up_on' => ['nullable', 'date', 'after_or_equal:'.Clock::today()->toDateString()],
        ];
    }
}
