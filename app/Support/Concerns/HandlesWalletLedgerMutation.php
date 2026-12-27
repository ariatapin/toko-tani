<?php

namespace App\Support\Concerns;

use App\Services\WalletLedgerService;

trait HandlesWalletLedgerMutation
{
    private function hasWalletLedgerColumns(): bool
    {
        return app(WalletLedgerService::class)->hasLedgerColumns();
    }

    /**
     * @return array{has_idempotency_key:bool,has_reference_order:bool,has_reference_withdraw:bool}
     */
    private function walletLedgerCompatibilityFlags(): array
    {
        return app(WalletLedgerService::class)->compatibilityFlags();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ensureWalletLedgerMutation(
        array $payload,
        string $failureMessage = 'Ledger wallet tidak konsisten.'
    ): void {
        app(WalletLedgerService::class)->ensureMutation($payload, $failureMessage);
    }

    /**
     * @param  array<string,mixed>  $payload
     */
    private function ensureWalletLedgerMutationCompat(
        array $payload,
        bool $hasIdempotencyKey,
        bool $hasReferenceOrder,
        bool $hasReferenceWithdraw,
        string $failureMessage
    ): void {
        app(WalletLedgerService::class)->ensureMutationCompat(
            $payload,
            $hasIdempotencyKey,
            $hasReferenceOrder,
            $hasReferenceWithdraw,
            $failureMessage
        );
    }

    /**
     * @param  array<int, int>  $userIds
     */
    private function lockUsersForWalletMutation(array $userIds): void
    {
        app(WalletLedgerService::class)->lockWalletActors($userIds);
    }
}
