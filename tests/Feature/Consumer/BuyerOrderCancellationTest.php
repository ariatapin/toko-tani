<?php

namespace Tests\Feature\Consumer;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BuyerOrderCancellationTest extends TestCase
{
    use RefreshDatabase;

    public function test_consumer_can_cancel_own_packed_bank_transfer_order_from_orders_page(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);

        $productId = DB::table('store_products')->insertGetId([
            'mitra_id' => $seller->id,
            'name' => 'Produk Cancel Packed',
            'description' => 'Produk uji cancel packed.',
            'price' => 55000,
            'stock_qty' => 7,
            'image_url' => null,
            'is_affiliate_enabled' => false,
            'affiliate_commission' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orderId = DB::table('orders')->insertGetId([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'order_source' => 'store_online',
            'total_amount' => 110000,
            'payment_method' => 'bank_transfer',
            'payment_status' => 'paid',
            'order_status' => 'packed',
            'shipping_status' => 'pending',
            'payment_proof_url' => 'storage/payment-proofs/order-cancel.jpg',
            'paid_amount' => 110000,
            'payment_submitted_at' => now()->subHour(),
            'resi_number' => null,
            'created_at' => now()->subHour(),
            'updated_at' => now()->subMinutes(10),
        ]);

        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'product_name' => 'Produk Cancel Packed',
            'qty' => 2,
            'price_per_unit' => 55000,
            'affiliate_id' => null,
            'commission_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('shipments')->insert([
            'order_id' => $orderId,
            'courier' => null,
            'service' => null,
            'tracking_number' => null,
            'shipped_at' => null,
            'delivered_at' => null,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($buyer)
            ->from(route('orders.mine'))
            ->post(route('orders.cancel', ['orderId' => $orderId]))
            ->assertRedirect(route('orders.mine'))
            ->assertSessionHas('status', "Order #{$orderId} berhasil dibatalkan.");

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'order_status' => 'cancelled',
            'shipping_status' => 'cancelled',
            'payment_status' => 'paid',
        ]);
        $this->assertDatabaseHas('shipments', [
            'order_id' => $orderId,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('store_products', [
            'id' => $productId,
            'stock_qty' => 9,
        ]);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $orderId,
            'from_status' => 'packed',
            'to_status' => 'cancelled',
            'actor_user_id' => $buyer->id,
        ]);
        $this->assertDatabaseHas('store_product_stock_mutations', [
            'store_product_id' => $productId,
            'change_type' => 'order_cancel',
            'qty_before' => 7,
            'qty_delta' => 2,
            'qty_after' => 9,
        ]);
    }

    public function test_consumer_can_cancel_own_pending_verification_bank_transfer_order_from_orders_page(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);

        $productId = DB::table('store_products')->insertGetId([
            'mitra_id' => $seller->id,
            'name' => 'Produk Cancel Pending',
            'description' => 'Produk uji cancel pending verification.',
            'price' => 30000,
            'stock_qty' => 4,
            'image_url' => null,
            'is_affiliate_enabled' => false,
            'affiliate_commission' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orderId = DB::table('orders')->insertGetId([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'order_source' => 'store_online',
            'total_amount' => 60000,
            'payment_method' => 'bank_transfer',
            'payment_status' => 'pending_verification',
            'order_status' => 'pending_payment',
            'shipping_status' => 'pending',
            'payment_proof_url' => 'storage/payment-proofs/order-pending-cancel.jpg',
            'paid_amount' => 60000,
            'payment_submitted_at' => now()->subMinutes(30),
            'resi_number' => null,
            'created_at' => now()->subHour(),
            'updated_at' => now()->subMinutes(5),
        ]);

        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'product_name' => 'Produk Cancel Pending',
            'qty' => 1,
            'price_per_unit' => 30000,
            'affiliate_id' => null,
            'commission_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($buyer)
            ->from(route('orders.mine'))
            ->post(route('orders.cancel', ['orderId' => $orderId]))
            ->assertRedirect(route('orders.mine'))
            ->assertSessionHas('status', "Order #{$orderId} berhasil dibatalkan.");

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'order_status' => 'cancelled',
            'shipping_status' => 'cancelled',
            'payment_status' => 'pending_verification',
        ]);
        $this->assertDatabaseHas('store_products', [
            'id' => $productId,
            'stock_qty' => 5,
        ]);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $orderId,
            'from_status' => 'pending_payment',
            'to_status' => 'cancelled',
            'actor_user_id' => $buyer->id,
        ]);
    }

    public function test_consumer_cannot_cancel_packed_wallet_order_from_orders_page(): void
    {
        $buyer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);

        $orderId = DB::table('orders')->insertGetId([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'order_source' => 'store_online',
            'total_amount' => 45000,
            'payment_method' => 'gopay',
            'payment_status' => 'paid',
            'order_status' => 'packed',
            'shipping_status' => 'pending',
            'payment_proof_url' => null,
            'paid_amount' => 45000,
            'payment_submitted_at' => now(),
            'resi_number' => null,
            'created_at' => now()->subHour(),
            'updated_at' => now(),
        ]);

        $this->actingAs($buyer)
            ->from(route('orders.mine'))
            ->post(route('orders.cancel', ['orderId' => $orderId]))
            ->assertRedirect(route('orders.mine'))
            ->assertSessionHasErrors('payment_method');

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'order_status' => 'packed',
            'shipping_status' => 'pending',
        ]);
    }
}
