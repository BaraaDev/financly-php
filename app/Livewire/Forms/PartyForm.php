<?php

namespace App\Livewire\Forms;

use App\Enums\PartyKind;
use App\Enums\PartyRole;
use App\Models\Party;
use Illuminate\Validation\Rule;
use Livewire\Form;

class PartyForm extends Form
{
    public string $kind = 'person';

    public string $name = '';

    /** @var list<string> */
    public array $roles = ['contact'];

    public ?string $phone = null;

    public ?string $email = null;

    public ?string $notes = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(PartyKind::class)],
            'name' => ['required', 'string', 'max:160'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [Rule::enum(PartyRole::class)],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function fillFrom(Party $party): void
    {
        $this->kind = $party->kind->value;
        $this->name = $party->name;
        $this->roles = $party->roles->map(fn (PartyRole $role): string => $role->value)->values()->all();
        $this->phone = $party->phone;
        $this->email = $party->email;
        $this->notes = $party->notes;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->only(['kind', 'name', 'roles', 'phone', 'email', 'notes']);
    }
}
