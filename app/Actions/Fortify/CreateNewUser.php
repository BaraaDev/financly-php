<?php

namespace App\Actions\Fortify;

use App\Actions\Workspaces\CreateWorkspace;
use App\Enums\WorkspaceType;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(private CreateWorkspace $createWorkspace) {}

    /**
     * Validate and create a newly registered user together with their personal workspace (FR-001, FR-008).
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
            'locale' => ['nullable', Rule::in(SetLocale::SUPPORTED)],
            'base_currency' => ['nullable', 'string', 'size:3', Rule::exists('currencies', 'code')],
        ])->validate();

        return DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'locale' => $validated['locale'] ?? app()->getLocale(),
            ]);

            $workspace = $this->createWorkspace->handle(
                $user,
                WorkspaceType::Personal,
                __('workspaces.personal_default_name', [], $user->locale),
                $validated['base_currency'] ?? 'EGP',
            );

            $user->forceFill(['default_workspace_id' => $workspace->id])->save();

            return $user;
        });
    }
}
