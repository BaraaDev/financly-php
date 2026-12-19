<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable as FortifyRedirect;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Lets a user with two-step verification type the code on the sign-in form itself.
 * Without a code the user is sent to the challenge page as before.
 */
class RedirectIfTwoFactorAuthenticatable extends FortifyRedirect
{
    public function __construct(StatefulGuard $guard, LoginRateLimiter $limiter, private TwoFactorAuthenticationProvider $provider)
    {
        parent::__construct($guard, $limiter);
    }

    /**
     * @param  callable(Request): mixed  $next
     */
    public function handle($request, $next): mixed
    {
        $code = trim((string) $request->input('code'));

        if ($code === '') {
            return parent::handle($request, $next);
        }

        /** @var User $user */
        $user = $this->validateCredentials($request);

        if (! $user->hasTwoFactorEnabled()) {
            return $next($request);
        }

        if (! $this->passesTwoFactor($user, $code)) {
            $this->limiter->increment($request);

            throw ValidationException::withMessages(['code' => [__('auth_ui.two_factor_invalid')]]);
        }

        return $next($request);
    }

    /**
     * Six digits are checked as the authenticator code, anything else as a recovery code (used once).
     */
    private function passesTwoFactor(User $user, string $code): bool
    {
        if (preg_match('/^\d{6}$/', $code) === 1) {
            return $this->provider->verify(decrypt($user->two_factor_secret), $code);
        }

        $recoveryCode = collect($user->recoveryCodes())->first(fn (string $candidate): bool => hash_equals($candidate, $code));

        if ($recoveryCode === null) {
            return false;
        }

        $user->replaceRecoveryCode($recoveryCode);

        return true;
    }
}
