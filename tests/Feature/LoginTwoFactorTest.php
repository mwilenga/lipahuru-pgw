<?php

namespace Tests\Feature;

use App\Mail\LoginVerificationCodeMail;
use App\Models\LoginChallenge;
use App\Models\MerchantUser;
use Database\Seeders\GatewaySeeder;
use Illuminate\Support\Facades\Mail;
use Tests\GatewayTestCase;

class LoginTwoFactorTest extends GatewayTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GatewaySeeder::class);
        Mail::fake();
    }

    public function test_portal_login_returns_challenge_instead_of_token(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'email' => 'admin@lipahuru.test',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.requiresTwoFactor', true)
            ->assertJsonPath('data.challengeId', fn ($value) => is_string($value) && $value !== '')
            ->assertJsonMissingPath('data.token');

        Mail::assertSent(LoginVerificationCodeMail::class, function (LoginVerificationCodeMail $mail): bool {
            return strlen($mail->code) === 6 && ctype_digit($mail->code);
        });
    }

    public function test_admin_can_verify_code_and_receive_token(): void
    {
        $challengeId = $this->postJson('/api/v1/login', [
            'email' => 'admin@lipahuru.test',
            'password' => 'password',
        ])->json('data.challengeId');

        $code = $this->lastSentCode();

        $this->postJson('/api/v1/login/verify', [
            'challengeId' => $challengeId,
            'code' => $code,
        ])
            ->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.token', fn ($value) => ! empty($value));

        $this->assertNotNull(LoginChallenge::query()->find($challengeId)?->consumed_at);
    }

    public function test_merchant_can_verify_code_and_receive_token(): void
    {
        $credentials = $this->createActiveMerchantWithCredentials();

        MerchantUser::query()->create([
            'merchant_id' => $credentials['merchant']->id,
            'name' => 'Owner',
            'email' => 'owner@merchant.test',
            'password' => 'password',
            'role' => 'owner',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $challengeId = $this->postJson('/api/v1/login', [
            'email' => 'owner@merchant.test',
            'password' => 'password',
        ])->json('data.challengeId');

        $this->postJson('/api/v1/login/verify', [
            'challengeId' => $challengeId,
            'code' => $this->lastSentCode(),
        ])
            ->assertOk()
            ->assertJsonPath('data.role', 'merchant')
            ->assertJsonPath('data.user.merchantId', $credentials['merchant']->id)
            ->assertJsonPath('data.token', fn ($value) => ! empty($value));
    }

    public function test_wrong_code_is_rejected_and_increments_attempts(): void
    {
        $challengeId = $this->postJson('/api/v1/login', [
            'email' => 'admin@lipahuru.test',
            'password' => 'password',
        ])->json('data.challengeId');

        $this->postJson('/api/v1/login/verify', [
            'challengeId' => $challengeId,
            'code' => '000000',
        ])
            ->assertStatus(401)
            ->assertJsonPath('code', 'PGW-1007');

        $this->assertSame(1, LoginChallenge::query()->findOrFail($challengeId)->attempts);
    }

    public function test_expired_challenge_is_rejected(): void
    {
        $challengeId = $this->postJson('/api/v1/login', [
            'email' => 'admin@lipahuru.test',
            'password' => 'password',
        ])->json('data.challengeId');

        LoginChallenge::query()->whereKey($challengeId)->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->postJson('/api/v1/login/verify', [
            'challengeId' => $challengeId,
            'code' => $this->lastSentCode(),
        ])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Verification code expired. Please sign in again.');
    }

    public function test_resend_rotates_code(): void
    {
        $challengeId = $this->postJson('/api/v1/login', [
            'email' => 'admin@lipahuru.test',
            'password' => 'password',
        ])->json('data.challengeId');

        $firstCode = $this->lastSentCode();

        LoginChallenge::query()->whereKey($challengeId)->update([
            'code_sent_at' => now()->subMinutes(2),
        ]);

        $this->postJson('/api/v1/login/resend-code', [
            'challengeId' => $challengeId,
        ])->assertOk();

        $secondCode = $this->lastSentCode();
        $this->assertNotSame($firstCode, $secondCode);

        $this->postJson('/api/v1/login/verify', [
            'challengeId' => $challengeId,
            'code' => $firstCode,
        ])->assertStatus(401);

        $this->postJson('/api/v1/login/verify', [
            'challengeId' => $challengeId,
            'code' => $secondCode,
        ])
            ->assertOk()
            ->assertJsonPath('data.role', 'admin');
    }

    public function test_resend_is_rate_limited(): void
    {
        $challengeId = $this->postJson('/api/v1/login', [
            'email' => 'admin@lipahuru.test',
            'password' => 'password',
        ])->json('data.challengeId');

        $this->postJson('/api/v1/login/resend-code', [
            'challengeId' => $challengeId,
        ])
            ->assertStatus(400)
            ->assertJsonPath('code', 'PGW-1001');
    }

    private function lastSentCode(): string
    {
        $codes = [];
        Mail::assertSent(LoginVerificationCodeMail::class, function (LoginVerificationCodeMail $mail) use (&$codes): bool {
            $codes[] = $mail->code;

            return true;
        });

        $this->assertNotEmpty($codes);

        return (string) end($codes);
    }
}
