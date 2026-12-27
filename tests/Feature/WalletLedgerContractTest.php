<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WalletLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WalletLedgerContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_wallet_ledger_mutation_is_idempotent_for_same_payload(): void
    {
        $user = User::factory()->create(['role' => 'consumer']);
        $ledger = app(WalletLedgerService::class);

        $payload = [
            'wallet_id' => $user->id,
            'amount' => 125000,
            'transaction_type' => 'demo_topup',
            'idempotency_key' => "contract:wallet:{$user->id}:demo_topup",
            'reference_order_id' => null,
            'reference_withdraw_id' => null,
            'description' => 'Contract test topup',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $ledger->ensureMutation($payload);
        $ledger->ensureMutation($payload);

        $this->assertSame(1, DB::table('wallet_transactions')
            ->where('wallet_id', $user->id)
            ->where('idempotency_key', $payload['idempotency_key'])
            ->count());
        $this->assertSame(125000.0, $ledger->balance((int) $user->id));
    }

    public function test_wallet_ledger_rejects_same_idempotency_key_with_different_payload(): void
    {
        $user = User::factory()->create(['role' => 'consumer']);
        $ledger = app(WalletLedgerService::class);

        $basePayload = [
            'wallet_id' => $user->id,
            'amount' => 50000,
            'transaction_type' => 'demo_topup',
            'idempotency_key' => "contract:wallet:{$user->id}:conflict",
            'reference_order_id' => null,
            'reference_withdraw_id' => null,
            'description' => 'Contract test topup conflict',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $ledger->ensureMutation($basePayload);

        $this->expectException(ValidationException::class);

        $ledger->ensureMutation(array_merge($basePayload, [
            'amount' => 75000,
        ]));
    }

    public function test_available_balance_subtracts_pending_and_approved_withdraw_reserve(): void
    {
        $user = User::factory()->create(['role' => 'mitra']);
        $ledger = app(WalletLedgerService::class);

        DB::table('wallet_transactions')->insert([
            'wallet_id' => $user->id,
            'amount' => 200000,
            'transaction_type' => 'demo_topup',
            'idempotency_key' => "contract:wallet:{$user->id}:available",
            'reference_order_id' => null,
            'reference_withdraw_id' => null,
            'description' => 'Contract test balance',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('withdraw_requests')->insert([
            [
                'user_id' => $user->id,
                'amount' => 60000,
                'bank_name' => 'BCA',
                'account_number' => '111',
                'account_holder' => 'Mitra Contract',
                'status' => 'pending',
                'processed_by' => null,
                'processed_at' => null,
                'transfer_proof_url' => null,
                'transfer_reference' => null,
                'notes' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $user->id,
                'amount' => 40000,
                'bank_name' => 'BCA',
                'account_number' => '111',
                'account_holder' => 'Mitra Contract',
                'status' => 'approved',
                'processed_by' => null,
                'processed_at' => null,
                'transfer_proof_url' => null,
                'transfer_reference' => null,
                'notes' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $user->id,
                'amount' => 25000,
                'bank_name' => 'BCA',
                'account_number' => '111',
                'account_holder' => 'Mitra Contract',
                'status' => 'rejected',
                'processed_by' => null,
                'processed_at' => null,
                'transfer_proof_url' => null,
                'transfer_reference' => null,
                'notes' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->assertSame(200000.0, $ledger->balance((int) $user->id));
        $this->assertSame(100000.0, $ledger->reservedWithdrawAmount((int) $user->id));
        $this->assertSame(100000.0, $ledger->availableBalance((int) $user->id));
    }
}
