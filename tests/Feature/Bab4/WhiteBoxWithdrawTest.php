<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WhiteBoxWithdrawTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_withdraw_route(): void
    {
        $response = $this->post(route('wallet.withdraw.request'), [
            'amount' => 50000,
        ]);

        $response->assertRedirect(url('/?auth=login'));
        $this->assertDatabaseCount('withdraw_requests', 0);
    }

    public function test_admin_is_rejected_from_withdraw_by_policy(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seedWithdrawBankAccount((int) $admin->id);
        $this->seedWalletBalance((int) $admin->id, 150000, 'test:white-box:withdraw:admin');

        $response = $this->actingAs($admin)
            ->from(route('admin.dashboard'))
            ->post(route('wallet.withdraw.request'), [
                'amount' => 50000,
            ]);

        $response->assertRedirect(route('admin.dashboard'));
        $response->assertSessionHas('error', 'Admin tidak diperbolehkan melakukan withdraw.');
        $this->assertDatabaseCount('withdraw_requests', 0);
    }

    public function test_mitra_can_submit_withdraw_when_balance_and_bank_data_are_valid(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        $this->seedWithdrawBankAccount((int) $mitra->id, 'BCA', '111222333', 'Mitra Valid');
        $this->seedWalletBalance((int) $mitra->id, 175000, 'test:white-box:withdraw:mitra');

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
            'bank_name' => 'BCA',
            'account_number' => '111222333',
            'account_holder' => 'Mitra Valid',
            'status' => 'pending',
        ]);
    }

    public function test_consumer_with_approved_affiliate_mode_can_submit_withdraw(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);
        $this->seedApprovedConsumerMode((int) $consumer->id, 'affiliate');
        $this->seedWithdrawBankAccount((int) $consumer->id, 'Mandiri', '444555666', 'Affiliate Valid');
        $this->seedWalletBalance((int) $consumer->id, 160000, 'test:white-box:withdraw:affiliate');

        $response = $this->actingAs($consumer)
            ->from(route('affiliate.wallet'))
            ->post(route('wallet.withdraw.request'), [
                'amount' => 60000,
            ]);

        $response->assertRedirect(route('affiliate.wallet'));
        $response->assertSessionHas('status', 'Permintaan withdraw berhasil dibuat.');
        $this->assertDatabaseHas('withdraw_requests', [
            'user_id' => $consumer->id,
            'amount' => 60000,
            'bank_name' => 'Mandiri',
            'account_number' => '444555666',
            'account_holder' => 'Affiliate Valid',
            'status' => 'pending',
        ]);
    }

    public function test_consumer_with_approved_farmer_seller_mode_can_submit_withdraw(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);
        $this->seedApprovedConsumerMode((int) $consumer->id, 'farmer_seller');
        $this->seedWithdrawBankAccount((int) $consumer->id, 'BRI', '777888999', 'Seller Valid');
        $this->seedWalletBalance((int) $consumer->id, 180000, 'test:white-box:withdraw:seller');

        $response = $this->actingAs($consumer)
            ->from(route('seller.dashboard'))
            ->post(route('wallet.withdraw.request'), [
                'amount' => 70000,
            ]);

        $response->assertRedirect(route('seller.dashboard'));
        $response->assertSessionHas('status', 'Permintaan withdraw berhasil dibuat.');
        $this->assertDatabaseHas('withdraw_requests', [
            'user_id' => $consumer->id,
            'amount' => 70000,
            'bank_name' => 'BRI',
            'account_number' => '777888999',
            'account_holder' => 'Seller Valid',
            'status' => 'pending',
        ]);
    }

    public function test_regular_consumer_without_approved_mode_is_rejected_from_withdraw(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);
        $this->seedWithdrawBankAccount((int) $consumer->id, 'BCA', '123123123', 'Buyer Biasa');
        $this->seedWalletBalance((int) $consumer->id, 125000, 'test:white-box:withdraw:buyer');

        $response = $this->actingAs($consumer)
            ->from(route('dashboard'))
            ->post(route('wallet.withdraw.request'), [
                'amount' => 50000,
            ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('error', 'Withdraw hanya untuk affiliate/penjual yang sudah disetujui admin.');
        $this->assertDatabaseCount('withdraw_requests', 0);
    }

    public function test_withdraw_is_rejected_when_amount_exceeds_available_balance(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        $this->seedWithdrawBankAccount((int) $mitra->id, 'BCA', '999000111', 'Mitra Saldo Kurang');
        $this->seedWalletBalance((int) $mitra->id, 40000, 'test:white-box:withdraw:insufficient');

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

    public function test_withdraw_creates_request_when_amount_is_valid_and_balance_is_sufficient(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        $this->seedWithdrawBankAccount((int) $mitra->id, 'BNI', '456456456', 'Mitra Sukses');
        $this->seedWalletBalance((int) $mitra->id, 120000, 'test:white-box:withdraw:success');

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
            'bank_name' => 'BNI',
            'account_number' => '456456456',
            'account_holder' => 'Mitra Sukses',
            'status' => 'pending',
        ]);
    }

    private function seedApprovedConsumerMode(int $userId, string $mode): void
    {
        DB::table('consumer_profiles')->insert([
            'user_id' => $userId,
            'address' => null,
            'mode' => $mode,
            'mode_status' => 'approved',
            'requested_mode' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedWithdrawBankAccount(
        int $userId,
        string $bankName = 'BCA',
        string $accountNumber = '1234567890',
        string $accountHolder = 'Pemilik Rekening Test'
    ): void {
        DB::table('withdraw_bank_accounts')->insert([
            'user_id' => $userId,
            'bank_name' => $bankName,
            'account_number' => $accountNumber,
            'account_holder' => $accountHolder,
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
            'description' => 'Saldo awal white box withdraw',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
