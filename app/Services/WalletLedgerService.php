<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WalletLedgerService
{
    public function hasLedgerColumns(): bool
    {
        return Schema::hasTable('wallet_transactions')
            && Schema::hasColumn('wallet_transactions', 'wallet_id')
            && Schema::hasColumn('wallet_transactions', 'amount')
            && Schema::hasColumn('wallet_transactions', 'transaction_type')
            && Schema::hasColumn('wallet_transactions', 'idempotency_key')
            && Schema::hasColumn('wallet_transactions', 'reference_order_id')
            && Schema::hasColumn('wallet_transactions', 'reference_withdraw_id')
            && Schema::hasColumn('wallet_transactions', 'description');
    }

    /**
     * @return array{has_idempotency_key:bool,has_reference_order:bool,has_reference_withdraw:bool}
     */
    public function compatibilityFlags(): array
    {
        if (! Schema::hasTable('wallet_transactions')) {
            return [
                'has_idempotency_key' => false,
                'has_reference_order' => false,
                'has_reference_withdraw' => false,
            ];
        }

        return [
            'has_idempotency_key' => Schema::hasColumn('wallet_transactions', 'idempotency_key'),
            'has_reference_order' => Schema::hasColumn('wallet_transactions', 'reference_order_id'),
            'has_reference_withdraw' => Schema::hasColumn('wallet_transactions', 'reference_withdraw_id'),
        ];
    }

    public function balance(int $walletId): float
    {
        if ($walletId <= 0 || ! Schema::hasTable('wallet_transactions')) {
            return 0.0;
        }

        return round((float) DB::table('wallet_transactions')
            ->where('wallet_id', $walletId)
            ->sum('amount'), 2);
    }

    public function reservedWithdrawAmount(int $walletId): float
    {
        if ($walletId <= 0 || ! Schema::hasTable('withdraw_requests')) {
            return 0.0;
        }

        return round((float) DB::table('withdraw_requests')
            ->where('user_id', $walletId)
            ->whereIn('status', ['pending', 'approved'])
            ->sum('amount'), 2);
    }

    public function availableBalance(int $walletId): float
    {
        return max(0.0, round($this->balance($walletId) - $this->reservedWithdrawAmount($walletId), 2));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function ensureMutation(
        array $payload,
        string $failureMessage = 'Ledger wallet tidak konsisten.'
    ): void {
        $payload = $this->normalizePayload($payload);

        $inserted = DB::table('wallet_transactions')->insertOrIgnore($payload);
        if ((int) $inserted > 0) {
            return;
        }

        $exists = DB::table('wallet_transactions')
            ->where('wallet_id', (int) $payload['wallet_id'])
            ->where('transaction_type', (string) $payload['transaction_type'])
            ->where('idempotency_key', (string) $payload['idempotency_key'])
            ->where('reference_order_id', $payload['reference_order_id'])
            ->where('reference_withdraw_id', $payload['reference_withdraw_id'])
            ->where('amount', round((float) $payload['amount'], 2))
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'wallet' => $failureMessage,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function ensureMutationCompat(
        array $payload,
        bool $hasIdempotencyKey,
        bool $hasReferenceOrder,
        bool $hasReferenceWithdraw,
        string $failureMessage
    ): void {
        $payload = $this->normalizePayload($payload, $hasReferenceOrder, $hasReferenceWithdraw);

        if (! $hasIdempotencyKey) {
            DB::table('wallet_transactions')->insert($payload);

            return;
        }

        $inserted = DB::table('wallet_transactions')->insertOrIgnore($payload);
        if ((int) $inserted > 0) {
            return;
        }

        $query = DB::table('wallet_transactions')
            ->where('wallet_id', (int) $payload['wallet_id'])
            ->where('transaction_type', (string) $payload['transaction_type'])
            ->where('idempotency_key', (string) $payload['idempotency_key'])
            ->where('amount', round((float) $payload['amount'], 2));

        if ($hasReferenceOrder) {
            $query->where('reference_order_id', $payload['reference_order_id'] ?? null);
        }

        if ($hasReferenceWithdraw) {
            $query->where('reference_withdraw_id', $payload['reference_withdraw_id'] ?? null);
        }

        if (! $query->exists()) {
            throw ValidationException::withMessages([
                'wallet' => $failureMessage,
            ]);
        }
    }

    /**
     * @param  array<int, int>  $walletIds
     */
    public function lockWalletActors(array $walletIds): void
    {
        $ids = collect($walletIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if (count($ids) === 0 || ! Schema::hasTable('users')) {
            return;
        }

        DB::table('users')
            ->whereIn('id', $ids)
            ->lockForUpdate()
            ->get(['id']);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizePayload(
        array $payload,
        bool $includeReferenceOrder = true,
        bool $includeReferenceWithdraw = true
    ): array {
        $payload['wallet_id'] = (int) ($payload['wallet_id'] ?? 0);
        $payload['amount'] = round((float) ($payload['amount'] ?? 0), 2);
        $payload['transaction_type'] = (string) ($payload['transaction_type'] ?? '');

        if (array_key_exists('idempotency_key', $payload)) {
            $payload['idempotency_key'] = trim((string) $payload['idempotency_key']);
        }

        if ($includeReferenceOrder && ! array_key_exists('reference_order_id', $payload)) {
            $payload['reference_order_id'] = null;
        }

        if ($includeReferenceWithdraw && ! array_key_exists('reference_withdraw_id', $payload)) {
            $payload['reference_withdraw_id'] = null;
        }

        if (! array_key_exists('description', $payload)) {
            $payload['description'] = null;
        }

        return $payload;
    }
}
