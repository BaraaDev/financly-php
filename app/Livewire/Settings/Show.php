<?php

namespace App\Livewire\Settings;

use App\Enums\Appearance;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;
use Livewire\Component;

/**
 * Settings: profile, language, appearance and accountant mode (artboard 33, FR-035, FR-039, FR-040).
 */
class Show extends Component
{
    public string $name = '';

    public string $email = '';

    public string $locale = 'ar';

    public string $appearance = 'system';

    public bool $accountant_mode = false;

    public function mount(): void
    {
        $user = Auth::user();

        $this->name = $user->name;
        $this->email = $user->email;
        $this->locale = $user->locale;
        $this->appearance = $user->appearance?->value ?? 'system';
        $this->accountant_mode = (bool) $user->accountant_mode;
    }

    public function save(UpdatesUserProfileInformation $updateProfile): void
    {
        $this->validate([
            'locale' => ['required', Rule::in(SetLocale::SUPPORTED)],
            'appearance' => ['required', Rule::enum(Appearance::class)],
            'accountant_mode' => ['boolean'],
        ]);

        $user = Auth::user();

        try {
            $updateProfile->update($user, ['name' => $this->name, 'email' => $this->email]);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }

        $user->update([
            'locale' => $this->locale,
            'appearance' => $this->appearance,
            'accountant_mode' => $this->accountant_mode,
        ]);

        $this->redirect(route('settings'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.settings.show')->title(__('settings.title'));
    }
}
