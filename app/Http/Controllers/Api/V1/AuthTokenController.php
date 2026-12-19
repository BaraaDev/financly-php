<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IssueTokenRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * Sign-in for the mobile app with Sanctum tokens (contracts/api-v1.md, research C4).
 */
class AuthTokenController extends Controller
{
    public function store(IssueTokenRequest $request, TwoFactorAuthenticationProvider $twoFactor): JsonResponse
    {
        $user = User::query()->where('email', $request->string('email')->lower()->toString())->first();

        if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if (! $user->hasVerifiedEmail()) {
            return response()->json(['message' => __('auth_ui.verify_text'), 'email_unverified' => true], 403);
        }

        if ($user->hasTwoFactorEnabled() && ! $this->passesTwoFactor($request, $user, $twoFactor)) {
            if (! $request->filled('code') && ! $request->filled('recovery_code')) {
                return response()->json(['message' => __('auth_ui.two_factor_text'), 'two_factor_required' => true], 423);
            }

            throw ValidationException::withMessages([
                $request->filled('recovery_code') ? 'recovery_code' : 'code' => __('auth_ui.two_factor_invalid'),
            ]);
        }

        $token = $user->createToken($request->string('device_name')->toString(), ['api:read', 'api:write']);

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => new UserResource($user->load('workspaces')),
        ], 201);
    }

    public function destroy(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function passesTwoFactor(IssueTokenRequest $request, User $user, TwoFactorAuthenticationProvider $twoFactor): bool
    {
        if ($request->filled('code')) {
            return $twoFactor->verify(decrypt($user->two_factor_secret), $request->string('code')->toString());
        }

        if ($request->filled('recovery_code')) {
            $code = collect($user->recoveryCodes())->first(
                fn (string $code): bool => hash_equals($code, $request->string('recovery_code')->toString())
            );

            if ($code === null) {
                return false;
            }

            $user->replaceRecoveryCode($code);

            return true;
        }

        return false;
    }
}
