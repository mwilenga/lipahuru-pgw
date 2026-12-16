<?php

use App\Http\Controllers\Admin\V1\AdminAuthController;
use App\Http\Controllers\Admin\V1\AdminFloatTopupController;
use App\Http\Controllers\Admin\V1\AdminMerchantCommissionController;
use App\Http\Controllers\Admin\V1\AdminMerchantController;
use App\Http\Controllers\Admin\V1\AdminMerchantFundsController;
use App\Http\Controllers\Admin\V1\AdminMonitoringController;
use App\Http\Controllers\Admin\V1\AdminPortalController;
use App\Http\Controllers\Admin\V1\AdminProviderController;
use App\Http\Controllers\Admin\V1\AdminProviderFeeRateController;
use App\Http\Controllers\Admin\V1\AdminReportController;
use App\Http\Controllers\Admin\V1\AdminSettlementController;
use App\Http\Controllers\Admin\V1\AdminSettlementRequestController;
use App\Http\Controllers\Admin\V1\AdminTransactionController;
use App\Http\Controllers\Admin\V1\AdminWalletTransferController;
use App\Http\Controllers\Api\V1\CollectionController;
use App\Http\Controllers\Api\V1\DisbursementController;
use App\Http\Controllers\Api\V1\MerchantAuthController;
use App\Http\Controllers\Api\V1\RefundController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\WalletController;
use App\Http\Controllers\Api\V1\WebhookController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Portal\MerchantFloatTopupController;
use App\Http\Controllers\Portal\MerchantPortalController;
use App\Http\Controllers\Portal\MerchantSettlementRequestController;
use App\Http\Controllers\Portal\MerchantWalletTransferController;
use Illuminate\Support\Facades\Route;

Route::post('/admin/v1/login', [AdminAuthController::class, 'login']);
Route::post('/v1/login', [AuthController::class, 'login']);
Route::post('/v1/login/verify', [AuthController::class, 'verify']);
Route::post('/v1/login/resend-code', [AuthController::class, 'resendCode']);

Route::prefix('v1')->group(function (): void {
    Route::post('/merchant/register', [MerchantAuthController::class, 'register']);
    Route::post('/merchant/login', [MerchantAuthController::class, 'login']);

    Route::middleware([
        'auth:api',
        'gateway.client',
        'gateway.headers',
        'gateway.signature',
    ])->group(function (): void {
        Route::get('/wallets', [WalletController::class, 'index']);
        Route::get('/wallets/{providerCode}', [WalletController::class, 'show']);

        Route::get('/transactions', [TransactionController::class, 'index']);
        Route::get('/payments/{transactionId}', [TransactionController::class, 'show']);

        Route::get('/webhooks', [WebhookController::class, 'index']);
        Route::post('/webhooks', [WebhookController::class, 'store']);
        Route::post('/webhooks/{id}/retry', [WebhookController::class, 'retry']);

        Route::middleware('gateway.idempotency')->group(function (): void {
            Route::post('/payments/collections/push', [CollectionController::class, 'push'])
                ->middleware('gateway.headers:true');
            Route::post('/payments/disbursements', [DisbursementController::class, 'store'])
                ->middleware('gateway.headers:true');
            Route::post('/payments/{transactionId}/refunds', [RefundController::class, 'store'])
                ->middleware('gateway.headers:true');
        });
    });
});

Route::prefix('v1/portal')
    ->middleware(['auth:merchant', 'portal.merchant'])
    ->group(function (): void {
        Route::get('/me', [MerchantPortalController::class, 'me']);
        Route::get('/dashboard', [MerchantPortalController::class, 'dashboard']);
        Route::get('/wallets', [MerchantPortalController::class, 'wallets']);
        Route::get('/transactions', [MerchantPortalController::class, 'transactions']);
        Route::get('/float-topups', [MerchantFloatTopupController::class, 'index']);
        Route::post('/float-topups', [MerchantFloatTopupController::class, 'store']);
        Route::get('/wallet-transfers', [MerchantWalletTransferController::class, 'index']);
        Route::get('/wallet-transfers/transferable-wallets', [MerchantWalletTransferController::class, 'transferableWallets']);
        Route::post('/wallet-transfers', [MerchantWalletTransferController::class, 'store']);
        Route::get('/settlements', [MerchantSettlementRequestController::class, 'index']);
        Route::get('/settlements/wallets', [MerchantSettlementRequestController::class, 'wallets']);
        Route::post('/settlements', [MerchantSettlementRequestController::class, 'store']);
        Route::post('/settlements/{id}/cancel', [MerchantSettlementRequestController::class, 'cancel']);
    });

Route::prefix('admin/v1')
    ->middleware(['auth:admin'])
    ->group(function (): void {
        Route::get('/health', [AdminMonitoringController::class, 'health']);
        Route::get('/dashboard', [AdminPortalController::class, 'dashboard']);

        Route::apiResource('merchants', AdminMerchantController::class);
        Route::post('/merchants/{merchant}/approve', [AdminMerchantController::class, 'approve']);
        Route::post('/merchants/{merchant}/suspend', [AdminMerchantController::class, 'suspend']);
        Route::get('/merchants/{merchant}/credentials', [AdminMerchantController::class, 'credentials']);
        Route::post('/merchants/{merchant}/rotate-credentials', [AdminMerchantController::class, 'rotateCredentials']);
        Route::post('/merchants/{merchant}/reset-portal-password', [AdminMerchantController::class, 'resetPortalPassword']);
        Route::get('/merchants/{merchant}/commissions', [AdminMerchantCommissionController::class, 'index']);
        Route::put('/merchants/{merchant}/commissions', [AdminMerchantCommissionController::class, 'update']);

        Route::get('/providers', [AdminProviderController::class, 'providers']);
        Route::get('/networks', [AdminProviderController::class, 'networks']);
        Route::get('/routes', [AdminProviderController::class, 'routes']);

        Route::get('/settings/provider-fee-rates', [AdminProviderFeeRateController::class, 'index']);
        Route::post('/settings/provider-fee-rates', [AdminProviderFeeRateController::class, 'store']);
        Route::put('/settings/provider-fee-rates/{id}', [AdminProviderFeeRateController::class, 'update']);
        Route::delete('/settings/provider-fee-rates/{id}', [AdminProviderFeeRateController::class, 'destroy']);

        Route::get('/float-topups', [AdminFloatTopupController::class, 'index']);
        Route::post('/float-topups', [AdminFloatTopupController::class, 'store']);
        Route::post('/float-topups/{id}/approve', [AdminFloatTopupController::class, 'approve']);
        Route::post('/float-topups/{id}/reject', [AdminFloatTopupController::class, 'reject']);

        Route::get('/wallet-transfers', [AdminWalletTransferController::class, 'index']);
        Route::get('/wallet-transfers/transferable-wallets/{merchantId}', [AdminWalletTransferController::class, 'transferableWallets']);
        Route::post('/wallet-transfers', [AdminWalletTransferController::class, 'store']);
        Route::post('/wallet-transfers/{id}/approve', [AdminWalletTransferController::class, 'approve']);
        Route::post('/wallet-transfers/{id}/reject', [AdminWalletTransferController::class, 'reject']);

        Route::get('/webhook-logs', [AdminMonitoringController::class, 'webhookLogs']);
        Route::get('/audit-logs', [AdminMonitoringController::class, 'auditLogs']);

        Route::get('/reports/merchant-summary', [AdminReportController::class, 'merchantSummary']);
        Route::get('/reports/merchant-funds', [AdminMerchantFundsController::class, 'index']);

        Route::get('/settlements', [AdminSettlementController::class, 'index']);
        Route::post('/settlements/trigger', [AdminSettlementController::class, 'trigger']);

        Route::get('/settlement-requests', [AdminSettlementRequestController::class, 'index']);
        Route::post('/settlement-requests/{id}/approve', [AdminSettlementRequestController::class, 'approve']);
        Route::post('/settlement-requests/{id}/reject', [AdminSettlementRequestController::class, 'reject']);

        Route::get('/transactions', [AdminTransactionController::class, 'index']);
    });
