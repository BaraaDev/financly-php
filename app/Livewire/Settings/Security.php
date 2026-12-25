<?php

namespace App\Livewire\Settings;

use App\Support\SessionRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Passkey;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Settings › Security: password, two-step verification, passkeys, web sessions and mobile devices (FR-003 to FR-005).
 */
class Security extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $code = '';

    public bool $showingRecoveryCodes = false;

    public function updatePassword(UpdatesUserPasswords $updater): void
    {
        try {
            $updater->update(Auth::user(), [
                'current_password' => $this->current_password,
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
            ]);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('toast', message: __('settings.password_updated'));
    }

    public function enableTwoFactor(EnableTwoFactorAuthentication $enable): void
    {
        if ($this->redirectIfPasswordNotConfirmed()) {
            return;
        }

        $enable(Auth::user());
    }

    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirm): void
    {
        if ($this->redirectIfPasswordNotConfirmed()) {
            return;
        }

        try {
            $confirm(Auth::user(), $this->code);
        } catch (ValidationException) {
            $this->addError('code', __('auth_ui.two_factor_invalid'));

            return;
        }

        $this->reset('code');
        $this->showingRecoveryCodes = true;
    }

    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generate): void
    {
        if ($this->redirectIfPasswordNotConfirmed()) {
            return;
        }

        $generate(Auth::user());
        $this->showingRecoveryCodes = true;
    }

    public function disableTwoFactor(DisableTwoFactorAuthentication $disable): void
    {
        if ($this->redirectIfPasswordNotConfirmed()) {
            return;
        }

        $disable(Auth::user());
        $this->showingRecoveryCodes = false;
    }

    /**
     * Ask the browser to create a passkey (fingerprint, face or device PIN), named after this browser and system.
     */
    public function addPasskey(): void
    {
        if ($this->redirectIfPasswordNotConfirmed()) {
            return;
        }

        $this->dispatch('register-passkey', name: $this->describeAgent((string) request()->userAgent()));
    }

    /**
     * Refresh the list after the browser registered a passkey through Fortify's route.
     */
    public function passkeyAdded(): void
    {
        unset($this->passkeys);
        $this->dispatch('toast', message: __('settings.passkey_added'));
    }

    public function deletePasskey(DeletePasskey $delete, int $passkeyId): void
    {
        if ($this->redirectIfPasswordNotConfirmed()) {
            return;
        }

        $delete(Auth::user(), Auth::user()->passkeys()->findOrFail($passkeyId));

        unset($this->passkeys);
        $this->dispatch('toast', message: __('settings.passkey_removed'));
    }

    /**
     * End one of the user's other web sessions.
     */
    public function endSession(SessionRegistry $registry, string $sessionId): void
    {
        if ($sessionId !== session()->getId()) {
            $registry->end((int) Auth::id(), $sessionId);
        }

        unset($this->sessions);
    }

    /**
     * Sign a mobile device out by revoking its API token.
     */
    public function revokeDevice(int $tokenId): void
    {
        Auth::user()->tokens()->whereKey($tokenId)->delete();

        unset($this->devices);
    }

    /**
     * @return Collection<int, object{id: string, ip_address: ?string, agent: string, last_active: string, current: bool}>
     */
    #[Computed]
    public function sessions(): Collection
    {
        return collect(app(SessionRegistry::class)->sessionsOf((int) Auth::id(), session()->getId()))
            ->map(fn (array $session, string $id): object => (object) [
                'id' => $id,
                'ip_address' => $session['ip_address'],
                'agent' => $this->describeAgent($session['user_agent']),
                'last_active' => now()->setTimestamp($session['last_activity'])->diffForHumans(),
                'current' => $id === session()->getId(),
            ])
            ->values();
    }

    /**
     * @return Collection<int, Passkey>
     */
    #[Computed]
    public function passkeys(): Collection
    {
        return Auth::user()->passkeys()->latest()->get();
    }

    /**
     * @return Collection<int, PersonalAccessToken>
     */
    #[Computed]
    public function devices(): Collection
    {
        return Auth::user()->tokens()->latest()->get();
    }

    public function render(): View
    {
        return view('livewire.settings.security', [
            'user' => Auth::user(),
        ])->title(__('settings.security'));
    }

    private function redirectIfPasswordNotConfirmed(): bool
    {
        $confirmedAt = (int) session('auth.password_confirmed_at', 0);

        if (time() - $confirmedAt <= (int) config('auth.password_timeout', 10800)) {
            return false;
        }

        session()->put('url.intended', route('settings.security'));
        $this->redirect(route('password.confirm'));

        return true;
    }

    private function describeAgent(string $agent): string
    {
        $browser = collect(['Edg' => 'Edge', 'Chrome' => 'Chrome', 'Firefox' => 'Firefox', 'Safari' => 'Safari'])
            ->first(fn (string $name, string $needle): bool => str_contains($agent, $needle), __('settings.unknown_browser'));
        $system = collect(['iPhone' => 'iPhone', 'Android' => 'Android', 'Macintosh' => 'macOS', 'Windows' => 'Windows', 'Linux' => 'Linux'])
            ->first(fn (string $name, string $needle): bool => str_contains($agent, $needle), '');

        return trim($browser.($system !== '' ? ' · '.$system : ''));
    }
}
