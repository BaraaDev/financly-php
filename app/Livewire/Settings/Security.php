<?php

namespace App\Livewire\Settings;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Settings › Security: password, two-step verification, web sessions and mobile devices (FR-003 to FR-005).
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
     * End one of the user's other web sessions.
     */
    public function endSession(string $sessionId): void
    {
        DB::table(config('session.table', 'sessions'))
            ->where('id', $sessionId)
            ->where('user_id', Auth::id())
            ->where('id', '!=', session()->getId())
            ->delete();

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
        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', Auth::id())
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn (object $session): object => (object) [
                'id' => $session->id,
                'ip_address' => $session->ip_address,
                'agent' => $this->describeAgent((string) $session->user_agent),
                'last_active' => now()->setTimestamp($session->last_activity)->diffForHumans(),
                'current' => $session->id === session()->getId(),
            ]);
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
