<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class P2PPaymentStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_p2p_transfer_proof_moves_payment_to_pending_verification(): void
    {
        Storage::fake('public');

        [$buyer, $seller, $orderId] = $this->createP2POrder();

        $this->actingAs($buyer)
            ->post(route('orders.transfer-proof', ['orderId' => $orderId]), [
                'payment_method' => 'bank_transfer',
                'paid_amount' => 125000,
                'proof' => UploadedFile::fake()->createWithContent('proof.jpg', 'proof'),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'payment_status' => 'pending_verification',
            'order_status' => 'pending_payment',
            'paid_amount' => 125000,
        ]);
    }

    public function test_p2p_seller_can_verify_pending_transfer_payment(): void
    {
        [$buyer, $seller, $orderId] = $this->createP2POrder([
            'payment_status' => 'pending_verification',
            'payment_proof_url' => 'storage/payment_proofs/orders/demo.jpg',
            'paid_amount' => 125000,
            'payment_submitted_at' => now(),
        ]);

        $this->actingAs($seller)
            ->post(route('seller.orders.verifyPayment', ['orderId' => $orderId]))
            ->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'payment_status' => 'paid',
            'order_status' => 'paid',
        ]);
    }

    public function test_p2p_cod_confirmation_rejects_transfer_order_without_proof(): void
    {
        [, $seller, $orderId] = $this->createP2POrder();

        $this->actingAs($seller)
            ->from(route('seller.orders.index'))
            ->post(route('seller.orders.confirmCash', ['orderId' => $orderId]))
            ->assertRedirect(route('seller.orders.index'))
            ->assertSessionHasErrors('payment_method');

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'payment_method' => 'bank_transfer',
            'payment_status' => 'unpaid',
            'order_status' => 'pending_payment',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0:User,1:User,2:int}
     */
    private function createP2POrder(array $overrides = []): array
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'consumer']);

        DB::table('consumer_profiles')->insert([
            'user_id' => $seller->id,
            'address' => null,
            'mode' => 'farmer_seller',
            'mode_status' => 'approved',
            'requested_mode' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orderId = DB::table('orders')->insertGetId(array_merge([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'order_source' => 'farmer_p2p',
            'total_amount' => 125000,
            'payment_method' => 'bank_transfer',
            'payment_status' => 'unpaid',
            'order_status' => 'pending_payment',
            'shipping_status' => 'pending',
            'payment_proof_url' => null,
            'paid_amount' => null,
            'payment_submitted_at' => null,
            'resi_number' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return [$buyer, $seller, (int) $orderId];
    }
}
