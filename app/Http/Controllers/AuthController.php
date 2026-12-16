<?php

namespace App\Http\Controllers;

use App\Enums\GatewayErrorCode;
use App\Exceptions\GatewayException;
use App\Models\AdminUser;
use App\Models\MerchantUser;
use App\Services\Auth\LoginTwoFactorService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(
        private readonly LoginTwoFactorService $loginTwoFactorService,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:255'],
        ]);

        $email = $request->input('email');
        $password = $request->input('password');
        $deviceName = $request->input('device_name', 'portal');

        $admin = AdminUser::query()
            ->where('email', $email)
            ->where('is_active', true)
            ->first();

        if ($admin !== null) {
            if (! Hash::check($password, $admin->password)) {
                throw new GatewayException(GatewayErrorCode::AuthenticationFailed, 'Invalid credentials.', httpStatus: 401);
            }

            return ApiResponse::success(
                $this->loginTwoFactorService->startChallenge($admin, 'admin', $deviceName),
                'Verification code sent to your email.',
            );
        }

        $merchantUser = MerchantUser::query()
            ->where('email', $email)
            ->where('is_active', true)
            ->first();

        if ($merchantUser === null || ! Hash::check($password, $merchantUser->password)) {
            throw new GatewayException(GatewayErrorCode::AuthenticationFailed, 'Invalid credentials.', httpStatus: 401);
        }

        return ApiResponse::success(
            $this->loginTwoFactorService->startChallenge($merchantUser, 'merchant', $deviceName),
            'Verification code sent to your email.',
        );
    }

    public function verify(Request $request): JsonResponse
    {
        $request->validate([
            'challengeId' => ['required', 'uuid'],
            'code' => ['required', 'string', 'size:6', 'regex:/^\d{6}$/'],
            'device_name' => ['sometimes', 'string', 'max:255'],
        ]);

        $payload = $this->loginTwoFactorService->verify(
            (string) $request->input('challengeId'),
            (string) $request->input('code'),
            $request->input('device_name'),
        );

        return ApiResponse::success($payload, 'Login successful.');
    }

    public function resendCode(Request $request): JsonResponse
    {
        $request->validate([
            'challengeId' => ['required', 'uuid'],
        ]);

        $payload = $this->loginTwoFactorService->resend((string) $request->input('challengeId'));

        return ApiResponse::success($payload, 'Verification code resent.');
    }
}
