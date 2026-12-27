<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BlackBoxWithdrawTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_mengajukan_withdraw_dengan_saldo_cukup(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        $this->seedWithdrawBankAccount((int) $mitra->id);
        $this->seedWalletBalance((int) $mitra->id, 120000, 'test:blackbox:withdraw:enough');

        $response = $this->actingAs($mitra)
            ->from(route('mitra.finance'))
            ->post(route('wallet.withdraw.request'), [
                'amount' => 50000,
            ]);

        $response->assertRedirect(route('mitra.finance'));
        $response->assertSessionHas('status', 'Permintaan withdraw berhasil dibuat.');
        $this->assertDatabaseHas('withdraw_requests', [
            'user_id' => $mitra->id,
            'amount' => 50000,
            'status' => 'pending',
        ]);
    }

    public function test_user_mengajukan_withdraw_melebihi_saldo(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        $this->seedWithdrawBankAccount((int) $mitra->id);
        $this->seedWalletBalance((int) $mitra->id, 40000, 'test:blackbox:withdraw:insufficient');

        $response = $this->actingAs($mitra)
            ->from(route('mitra.finance'))
            ->post(route('wallet.withdraw.request'), [
                'amount' => 90000,
            ]);

        $response->assertRedirect(route('mitra.finance'));
        $response->assertSessionHasErrors('amount');
        $this->assertDatabaseMissing('withdraw_requests', [
            'user_id' => $mitra->id,
            'amount' => 90000,
        ]);
    }

    private function seedWithdrawBankAccount(int $userId): void
    {
        DB::table('withdraw_bank_accounts')->insert([
            'user_id' => $userId,
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'Pemilik Rekening Test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedWalletBalance(int $userId, int $amount, string $idempotencyKey): void
    {
        DB::table('wallet_transactions')->insert([
            'wallet_id' => $userId,
            'amount' => $amount,
            'transaction_type' => 'demo_topup',
            'idempotency_key' => $idempotencyKey . ':' . $userId,
            'reference_order_id' => null,
            'reference_withdraw_id' => null,
            'description' => 'Saldo awal black box withdraw',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
