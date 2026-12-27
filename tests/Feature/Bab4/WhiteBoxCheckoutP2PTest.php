<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WhiteBoxCheckoutP2PTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_payment_method_is_normalized_to_default_bank_transfer_for_regular_consumer(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'consumer']);
        $harvestId = $this->seedFarmerHarvest($seller, price: 32000, stockQty: 12);

        $this->actingAs($buyer)->post(route('cart.store'), [
            'product_id' => $harvestId,
            'product_type' => 'farmer',
            'qty' => 2,
        ])->assertRedirect();

        $this->actingAs($buyer)
            ->post(route('checkout'), [
                'payment_method' => 'metode-tidak-dikenal',
            ])
            ->assertRedirect(route('orders.mine'));

        $this->assertDatabaseHas('orders', [
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'order_source' => 'farmer_p2p',
            'payment_method' => 'bank_transfer',
            'payment_status' => 'unpaid',
            'order_status' => 'pending_payment',
        ]);
    }

    public function test_checkout_rejects_when_cart_is_empty(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);

        $this->actingAs($buyer)
            ->from(route('cart.index'))
            ->post(route('checkout'), [
                'payment_method' => 'bank_transfer',
            ])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_checkout_rejects_when_farmer_product_stock_becomes_empty_before_checkout(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'consumer']);
        $harvestId = $this->seedFarmerHarvest($seller, price: 27000, stockQty: 5);

        $this->actingAs($buyer)->post(route('cart.store'), [
            'product_id' => $harvestId,
            'product_type' => 'farmer',
            'qty' => 2,
        ])->assertRedirect();

        DB::table('farmer_harvests')
            ->where('id', $harvestId)
            ->update([
                'stock_qty' => 0,
                'updated_at' => now(),
            ]);

        $this->actingAs($buyer)
            ->from(route('cart.index'))
            ->post(route('checkout'), [
                'payment_method' => 'bank_transfer',
            ])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('product');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('cart_items', [
            'user_id' => $buyer->id,
            'product_type' => 'farmer',
            'product_id' => $harvestId,
            'qty' => 2,
        ]);
    }

    public function test_valid_farmer_p2p_bank_transfer_checkout_creates_unpaid_order(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'consumer']);
        $harvestId = $this->seedFarmerHarvest($seller, price: 28000, stockQty: 10, name: 'Cabai Merah P2P');

        $this->actingAs($buyer)->post(route('cart.store'), [
            'product_id' => $harvestId,
            'product_type' => 'farmer',
            'qty' => 2,
        ])->assertRedirect();

        $this->actingAs($buyer)
            ->post(route('checkout'), [
                'payment_method' => 'bank_transfer',
            ])
            ->assertRedirect(route('orders.mine'));

        $orderId = (int) DB::table('orders')
            ->where('buyer_id', $buyer->id)
            ->where('seller_id', $seller->id)
            ->where('order_source', 'farmer_p2p')
            ->value('id');

        $this->assertGreaterThan(0, $orderId);
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'payment_method' => 'bank_transfer',
            'payment_status' => 'unpaid',
            'order_status' => 'pending_payment',
            'paid_amount' => null,
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $orderId,
            'product_id' => $harvestId,
            'product_name' => 'Cabai Merah P2P',
            'qty' => 2,
            'price_per_unit' => 28000,
        ]);
        $this->assertDatabaseHas('shipments', [
            'order_id' => $orderId,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('farmer_harvests', [
            'id' => $harvestId,
            'stock_qty' => 8,
        ]);
        $this->assertDatabaseMissing('cart_items', [
            'user_id' => $buyer->id,
            'product_id' => $harvestId,
        ]);
    }

    public function test_wallet_checkout_rejects_when_farmer_p2p_balance_is_insufficient(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'consumer']);
        $harvestId = $this->seedFarmerHarvest($seller, price: 40000, stockQty: 10);

        $this->actingAs($buyer)->post(route('cart.store'), [
            'product_id' => $harvestId,
            'product_type' => 'farmer',
            'qty' => 2,
        ])->assertRedirect();

        DB::table('wallet_transactions')->insert([
            'wallet_id' => $buyer->id,
            'amount' => 50000,
            'transaction_type' => 'demo_topup',
            'idempotency_key' => 'test:white-box:wallet-insufficient:' . $buyer->id,
            'reference_order_id' => null,
            'reference_withdraw_id' => null,
            'description' => 'Saldo kurang untuk checkout wallet P2P',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($buyer)
            ->from(route('cart.index'))
            ->post(route('checkout'), [
                'payment_method' => 'gopay',
            ])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('payment_method');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseMissing('wallet_transactions', [
            'wallet_id' => $buyer->id,
            'transaction_type' => 'order_payment_wallet',
        ]);
        $this->assertDatabaseMissing('wallet_transactions', [
            'wallet_id' => $seller->id,
            'transaction_type' => 'sale_revenue',
        ]);
    }

    public function test_wallet_checkout_with_sufficient_balance_creates_paid_farmer_order_and_wallet_mutations(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'consumer']);
        $harvestId = $this->seedFarmerHarvest($seller, price: 29000, stockQty: 15, name: 'Tomat Organik P2P');

        $this->actingAs($buyer)->post(route('cart.store'), [
            'product_id' => $harvestId,
            'product_type' => 'farmer',
            'qty' => 3,
        ])->assertRedirect();

        DB::table('wallet_transactions')->insert([
            'wallet_id' => $buyer->id,
            'amount' => 200000,
            'transaction_type' => 'demo_topup',
            'idempotency_key' => 'test:white-box:wallet-sufficient:' . $buyer->id,
            'reference_order_id' => null,
            'reference_withdraw_id' => null,
            'description' => 'Saldo cukup untuk checkout wallet P2P',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($buyer)
            ->post(route('checkout'), [
                'payment_method' => 'gopay',
            ])
            ->assertRedirect(route('orders.mine'));

        $orderId = (int) DB::table('orders')
            ->where('buyer_id', $buyer->id)
            ->where('seller_id', $seller->id)
            ->where('order_source', 'farmer_p2p')
            ->value('id');

        $this->assertGreaterThan(0, $orderId);
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'payment_method' => 'gopay',
            'payment_status' => 'paid',
            'order_status' => 'paid',
            'paid_amount' => 87000,
            'shipping_status' => 'pending',
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $buyer->id,
            'transaction_type' => 'order_payment_wallet',
            'reference_order_id' => $orderId,
            'amount' => -87000,
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $seller->id,
            'transaction_type' => 'sale_revenue',
            'reference_order_id' => $orderId,
            'amount' => 87000,
        ]);
        $this->assertDatabaseHas('shipments', [
            'order_id' => $orderId,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('farmer_harvests', [
            'id' => $harvestId,
            'stock_qty' => 12,
        ]);
    }

    private function seedFarmerHarvest(
        User $seller,
        int $price = 30000,
        int $stockQty = 10,
        string $name = 'Produk P2P White Box'
    ): int {
        return (int) DB::table('farmer_harvests')->insertGetId([
            'farmer_id' => $seller->id,
            'name' => $name,
            'description' => 'Produk hasil tani untuk white box checkout.',
            'price' => $price,
            'stock_qty' => $stockQty,
            'harvest_date' => now()->toDateString(),
            'image_url' => null,
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
