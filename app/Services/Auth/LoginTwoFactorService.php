<?php

namespace App\Services\Auth;

use App\Enums\GatewayErrorCode;
use App\Exceptions\GatewayException;
use App\Mail\LoginVerificationCodeMail;
use App\Models\AdminUser;
use App\Models\LoginChallenge;
use App\Models\MerchantUser;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class LoginTwoFactorService
{
    public const TTL_SECONDS = 600;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    /**
     * @return array{requiresTwoFactor: bool, challengeId: string, emailHint: string, expiresIn: int}
     */
    public function startChallenge(AdminUser|MerchantUser $user, string $role, ?string $deviceName = null): array
    {
        $code = $this->generateCode();
        $now = now();

        $challenge = LoginChallenge::query()->create([
            'id' => (string) Str::uuid(),
            'authenticatable_type' => $user::class,
            'authenticatable_id' => $user->id,
            'code_hash' => Hash::make($code),
            'email' => $user->email,
            'role' => $role,
            'device_name' => $deviceName,
            'attempts' => 0,
            'expires_at' => $now->copy()->addSeconds(self::TTL_SECONDS),
            'code_sent_at' => $now,
        ]);

        $this->sendCode($challenge, $user->name ?? 'there', $code);

        return [
            'requiresTwoFactor' => true,
            'challengeId' => $challenge->id,
            'emailHint' => $this->maskEmail($user->email),
            'expiresIn' => self::TTL_SECONDS,
        ];
    }

    /**
     * @return array{token: string, tokenType: string, role: string, user: array<string, mixed>}
     */
    public function verify(string $challengeId, string $code, ?string $deviceName = null): array
    {
        $challenge = $this->findActiveChallenge($challengeId);

        if ($challenge->attempts >= self::MAX_ATTEMPTS) {
            throw new GatewayException(
                GatewayErrorCode::AuthenticationFailed,
                'Too many invalid verification attempts. Please sign in again.',
                httpStatus: 401,
            );
        }

        if (! Hash::check($code, $challenge->code_hash)) {
            $challenge->increment('attempts');

            if ($challenge->fresh()->attempts >= self::MAX_ATTEMPTS) {
                $challenge->update(['consumed_at' => now()]);
            }

            throw new GatewayException(
                GatewayErrorCode::AuthenticationFailed,
                'Invalid verification code.',
                httpStatus: 401,
            );
        }

        $user = $challenge->authenticatable;
        if ($user === null || ! ($user instanceof AdminUser || $user instanceof MerchantUser) || ! $user->is_active) {
            throw new GatewayException(
                GatewayErrorCode::AuthenticationFailed,
                'Invalid credentials.',
                httpStatus: 401,
            );
        }

        $challenge->update(['consumed_at' => now()]);

        $tokenName = $deviceName ?: ($challenge->device_name ?: 'portal');

        return $this->tokenPayload($user, $challenge->role, $tokenName);
    }

    /**
     * @return array{requiresTwoFactor: bool, challengeId: string, emailHint: string, expiresIn: int}
     */
    public function resend(string $challengeId): array
    {
        $challenge = $this->findActiveChallenge($challengeId);

        if ($challenge->code_sent_at !== null
            && $challenge->code_sent_at->gt(now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))) {
            $elapsed = (int) $challenge->code_sent_at->diffInSeconds(now());
            $wait = max(1, self::RESEND_COOLDOWN_SECONDS - $elapsed);

            throw new GatewayException(
                GatewayErrorCode::InvalidPayload,
                'Please wait '.$wait.' second(s) before requesting another code.',
                httpStatus: 400,
            );
        }

        $code = $this->generateCode();
        $now = now();

        $challenge->update([
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => $now->copy()->addSeconds(self::TTL_SECONDS),
            'code_sent_at' => $now,
        ]);

        $user = $challenge->authenticatable;
        $name = $user instanceof AdminUser || $user instanceof MerchantUser
            ? ($user->name ?? 'there')
            : 'there';

        $this->sendCode($challenge, $name, $code);

        return [
            'requiresTwoFactor' => true,
            'challengeId' => $challenge->id,
            'emailHint' => $this->maskEmail($challenge->email),
            'expiresIn' => self::TTL_SECONDS,
        ];
    }

    private function findActiveChallenge(string $challengeId): LoginChallenge
    {
        $challenge = LoginChallenge::query()->find($challengeId);

        if ($challenge === null || $challenge->isConsumed()) {
            throw new GatewayException(
                GatewayErrorCode::AuthenticationFailed,
                'Verification session expired. Please sign in again.',
                httpStatus: 401,
            );
        }

        if ($challenge->isExpired()) {
            throw new GatewayException(
                GatewayErrorCode::AuthenticationFailed,
                'Verification code expired. Please sign in again.',
                httpStatus: 401,
            );
        }

        return $challenge;
    }

    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function sendCode(LoginChallenge $challenge, string $userName, string $code): void
    {
        Mail::to($challenge->email)->send(new LoginVerificationCodeMail(
            code: $code,
            userName: $userName,
            expiresInMinutes: (int) ceil(self::TTL_SECONDS / 60),
        ));
    }

    public function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        if ($local === '' || $domain === '') {
            return '***';
        }

        $visible = substr($local, 0, 1);

        return $visible.'***@'.$domain;
    }

    /**
     * @return array{token: string, tokenType: string, role: string, user: array<string, mixed>}
     */
    private function tokenPayload(AdminUser|MerchantUser $user, string $role, string $deviceName): array
    {
        if ($user instanceof AdminUser) {
            return [
                'token' => $user->createToken($deviceName)->plainTextToken,
                'tokenType' => 'Bearer',
                'role' => 'admin',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
            ];
        }

        return [
            'token' => $user->createToken($deviceName)->plainTextToken,
            'tokenType' => 'Bearer',
            'role' => 'merchant',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'merchantId' => $user->merchant_id,
            ],
        ];
    }
}
