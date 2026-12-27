<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BlackBoxDisputeTest extends TestCase
{
    use RefreshDatabase;

    public function test_consumer_mengajukan_dispute_pada_order_valid(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);

        $orderId = (int) DB::table('orders')->insertGetId([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'order_source' => 'store_online',
            'total_amount' => 110000,
            'payment_method' => 'bank_transfer',
            'payment_status' => 'paid',
            'order_status' => 'shipped',
            'payment_proof_url' => 'proofs/order-valid.jpg',
            'paid_amount' => 110000,
            'payment_submitted_at' => now()->subDay(),
            'shipping_status' => 'shipped',
            'resi_number' => 'RESI-BB-001',
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($buyer)
            ->from(route('orders.mine'))
            ->post(route('orders.disputes.store', ['orderId' => $orderId]), [
                'category' => 'wrong_item',
                'description' => 'Produk yang diterima tidak sesuai pesanan.',
            ]);

        $response->assertRedirect(route('orders.mine'));
        $response->assertSessionHas('status');
        $this->assertDatabaseHas('disputes', [
            'order_id' => $orderId,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'category' => 'wrong_item',
            'status' => 'pending',
        ]);
    }
}
