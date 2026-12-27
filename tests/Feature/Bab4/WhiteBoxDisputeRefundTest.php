<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WhiteBoxDisputeRefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispute_is_rejected_when_order_is_not_found(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);

        $response = $this->actingAs($buyer)
            ->from(route('orders.mine'))
            ->post(route('orders.disputes.store', ['orderId' => 999999]), [
                'category' => 'wrong_item',
                'description' => 'Order tidak ditemukan.',
            ]);

        $response->assertRedirect(route('orders.mine'));
        $response->assertSessionHasErrors('order');
        $this->assertDatabaseCount('disputes', 0);
    }

    public function test_dispute_is_rejected_when_order_does_not_belong_to_logged_in_consumer(): void
    {
        $owner = User::factory()->create(['role' => 'consumer']);
        $attacker = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);
        $orderId = $this->seedOrder($owner, $seller, paymentStatus: 'paid', orderStatus: 'shipped');

        $response = $this->actingAs($attacker)
            ->from(route('orders.mine'))
            ->post(route('orders.disputes.store', ['orderId' => $orderId]), [
                'category' => 'damaged',
                'description' => 'Mencoba membuka dispute order orang lain.',
            ]);

        $response->assertRedirect(route('orders.mine'));
        $response->assertSessionHasErrors('order');
        $this->assertDatabaseCount('disputes', 0);
    }

    public function test_dispute_is_rejected_when_payment_status_is_not_paid(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);
        $orderId = $this->seedOrder($buyer, $seller, paymentStatus: 'unpaid', orderStatus: 'shipped');

        $response = $this->actingAs($buyer)
            ->from(route('orders.mine'))
            ->post(route('orders.disputes.store', ['orderId' => $orderId]), [
                'category' => 'not_received',
                'description' => 'Pembayaran belum paid.',
            ]);

        $response->assertRedirect(route('orders.mine'));
        $response->assertSessionHasErrors('payment_status');
        $this->assertDatabaseCount('disputes', 0);
    }

    public function test_dispute_is_rejected_when_order_status_is_not_eligible(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);
        $orderId = $this->seedOrder($buyer, $seller, paymentStatus: 'paid', orderStatus: 'pending_payment');

        $response = $this->actingAs($buyer)
            ->from(route('orders.mine'))
            ->post(route('orders.disputes.store', ['orderId' => $orderId]), [
                'category' => 'delayed_shipping',
                'description' => 'Status order belum memenuhi syarat.',
            ]);

        $response->assertRedirect(route('orders.mine'));
        $response->assertSessionHasErrors('order_status');
        $this->assertDatabaseCount('disputes', 0);
    }

    public function test_duplicate_dispute_is_rejected_for_same_order(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);
        $orderId = $this->seedOrder($buyer, $seller, paymentStatus: 'paid', orderStatus: 'completed');
        $this->seedDispute($orderId, $buyer, $seller, status: 'pending');

        $response = $this->actingAs($buyer)
            ->from(route('orders.mine'))
            ->post(route('orders.disputes.store', ['orderId' => $orderId]), [
                'category' => 'other',
                'description' => 'Percobaan dispute kedua.',
            ]);

        $response->assertRedirect(route('orders.mine'));
        $response->assertSessionHasErrors('dispute');
        $this->assertSame(1, DB::table('disputes')->where('order_id', $orderId)->count());
    }

    public function test_admin_resolved_buyer_creates_approved_refund_for_dispute(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);
        $orderId = $this->seedOrder($buyer, $seller, totalAmount: 120000, paymentStatus: 'paid', orderStatus: 'completed');
        $disputeId = $this->seedDispute($orderId, $buyer, $seller, status: 'pending');

        $this->actingAs($admin)
            ->from(route('admin.modules.reports.show', ['reportId' => $disputeId]))
            ->post(route('admin.modules.reports.review', ['reportId' => $disputeId]), [
                'status' => 'resolved_buyer',
                'resolution' => 'refund_partial',
                'refund_amount' => 45000,
                'resolution_notes' => 'Refund sebagian disetujui.',
            ])
            ->assertRedirect(route('admin.modules.reports.show', ['reportId' => $disputeId]));

        $refundId = (int) DB::table('refunds')->where('order_id', $orderId)->value('id');
        $this->assertGreaterThan(0, $refundId);

        $this->assertDatabaseHas('disputes', [
            'id' => $disputeId,
            'status' => 'resolved_buyer',
            'handled_by' => $admin->id,
            'resolution' => 'refund_partial',
            'resolution_notes' => 'Refund sebagian disetujui.',
        ]);
        $this->assertDatabaseHas('refunds', [
            'id' => $refundId,
            'order_id' => $orderId,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'amount' => 45000,
            'status' => 'approved',
            'processed_by' => $admin->id,
        ]);
    }

    public function test_admin_resolved_buyer_updates_existing_non_paid_refund(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);
        $orderId = $this->seedOrder($buyer, $seller, totalAmount: 100000, paymentStatus: 'paid', orderStatus: 'completed');
        $disputeId = $this->seedDispute($orderId, $buyer, $seller, status: 'under_review');

        $refundId = (int) DB::table('refunds')->insertGetId([
            'order_id' => $orderId,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'amount' => 15000,
            'reason' => 'Refund lama',
            'status' => 'pending',
            'processed_by' => null,
            'processed_at' => null,
            'refund_proof_url' => null,
            'refund_reference' => null,
            'notes' => 'Catatan lama',
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.modules.reports.review', ['reportId' => $disputeId]), [
                'status' => 'resolved_buyer',
                'resolution' => 'refund_full',
                'resolution_notes' => 'Refund penuh menggantikan refund lama.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('refunds', [
            'id' => $refundId,
            'amount' => 100000,
            'status' => 'approved',
            'processed_by' => $admin->id,
            'notes' => 'Refund penuh menggantikan refund lama.',
        ]);
        $this->assertSame(1, DB::table('refunds')->where('order_id', $orderId)->count());
    }

    public function test_admin_resolved_seller_cancels_pending_refund_and_releases_order_to_seller(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);
        $orderId = $this->seedOrder($buyer, $seller, totalAmount: 80000, paymentStatus: 'paid', orderStatus: 'completed');
        $disputeId = $this->seedDispute($orderId, $buyer, $seller, status: 'under_review');

        $refundId = (int) DB::table('refunds')->insertGetId([
            'order_id' => $orderId,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'amount' => 30000,
            'reason' => 'Refund pending',
            'status' => 'pending',
            'processed_by' => null,
            'processed_at' => null,
            'refund_proof_url' => null,
            'refund_reference' => null,
            'notes' => null,
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.modules.reports.review', ['reportId' => $disputeId]), [
                'status' => 'resolved_seller',
                'resolution_notes' => 'Klaim buyer tidak terbukti.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('disputes', [
            'id' => $disputeId,
            'status' => 'resolved_seller',
            'handled_by' => $admin->id,
            'resolution' => 'release_to_seller',
            'resolution_notes' => 'Klaim buyer tidak terbukti.',
        ]);
        $this->assertDatabaseHas('refunds', [
            'id' => $refundId,
            'status' => 'cancelled',
            'processed_by' => $admin->id,
        ]);
    }

    public function test_admin_can_cancel_dispute_and_cancel_pending_refund(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);
        $orderId = $this->seedOrder($buyer, $seller, totalAmount: 65000, paymentStatus: 'paid', orderStatus: 'shipped');
        $disputeId = $this->seedDispute($orderId, $buyer, $seller, status: 'pending');

        $refundId = (int) DB::table('refunds')->insertGetId([
            'order_id' => $orderId,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'amount' => 20000,
            'reason' => 'Refund pending dispute',
            'status' => 'approved',
            'processed_by' => $admin->id,
            'processed_at' => now()->subHour(),
            'refund_proof_url' => null,
            'refund_reference' => null,
            'notes' => 'Menunggu keputusan akhir',
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.modules.reports.review', ['reportId' => $disputeId]), [
                'status' => 'cancelled',
                'resolution_notes' => 'Laporan dibatalkan admin.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('disputes', [
            'id' => $disputeId,
            'status' => 'cancelled',
            'handled_by' => $admin->id,
            'resolution' => null,
            'resolution_notes' => 'Laporan dibatalkan admin.',
        ]);
        $this->assertDatabaseHas('refunds', [
            'id' => $refundId,
            'status' => 'cancelled',
            'processed_by' => $admin->id,
        ]);
    }

    private function seedOrder(
        User $buyer,
        User $seller,
        int $totalAmount = 90000,
        string $paymentStatus = 'paid',
        string $orderStatus = 'shipped'
    ): int {
        return (int) DB::table('orders')->insertGetId([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'order_source' => 'store_online',
            'total_amount' => $totalAmount,
            'payment_method' => 'bank_transfer',
            'payment_status' => $paymentStatus,
            'order_status' => $orderStatus,
            'payment_proof_url' => 'proof/test.jpg',
            'paid_amount' => $paymentStatus === 'paid' ? $totalAmount : null,
            'payment_submitted_at' => now()->subDay(),
            'shipping_status' => 'pending',
            'resi_number' => 'RESI-WHITE-BOX',
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
    }

    private function seedDispute(int $orderId, User $buyer, User $seller, string $status = 'pending'): int
    {
        return (int) DB::table('disputes')->insertGetId([
            'order_id' => $orderId,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'opened_by' => $buyer->id,
            'category' => 'wrong_item',
            'description' => 'Deskripsi dispute white box.',
            'status' => $status,
            'handled_by' => null,
            'handled_at' => null,
            'resolution' => null,
            'resolution_notes' => null,
            'evidence_urls' => json_encode([], JSON_UNESCAPED_UNICODE),
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);
    }
}
