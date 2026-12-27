<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BlackBoxCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_consumer_menambahkan_produk_ke_cart_dengan_data_valid(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);
        $productId = $this->seedStoreProduct();

        $response = $this->actingAs($consumer)
            ->from(route('landing'))
            ->post(route('cart.store'), [
                'product_id' => $productId,
                'qty' => 2,
            ]);

        $response->assertRedirect(route('landing'));
        $response->assertSessionHas('status', 'Produk masuk ke keranjang.');
        $this->assertDatabaseHas('cart_items', [
            'user_id' => $consumer->id,
            'product_type' => 'store',
            'product_id' => $productId,
            'qty' => 2,
        ]);
    }

    public function test_consumer_menambahkan_jumlah_melebihi_stok_disesuaikan_dengan_stok_tersedia(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);
        $productId = $this->seedStoreProduct(stockQty: 3, productName: 'Produk Stok Terbatas');

        $response = $this->actingAs($consumer)
            ->from(route('landing'))
            ->post(route('cart.store'), [
                'product_id' => $productId,
                'qty' => 10,
            ]);

        $response->assertRedirect(route('landing'));
        $response->assertSessionHas('status', 'Produk masuk ke keranjang.');
        $this->assertDatabaseHas('cart_items', [
            'user_id' => $consumer->id,
            'product_type' => 'store',
            'product_id' => $productId,
            'qty' => 3,
        ]);
    }

    public function test_consumer_checkout_dengan_cart_valid(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);
        $productId = $this->seedStoreProduct(stockQty: 12, productName: 'Produk Checkout Valid');

        $this->actingAs($consumer)->post(route('cart.store'), [
            'product_id' => $productId,
            'qty' => 2,
        ])->assertRedirect();

        $response = $this->actingAs($consumer)->post(route('checkout'));

        $response->assertRedirect(route('orders.mine'));
        $this->assertDatabaseHas('orders', [
            'buyer_id' => $consumer->id,
            'payment_method' => 'bank_transfer',
            'payment_status' => 'unpaid',
            'order_status' => 'pending_payment',
        ]);
        $this->assertDatabaseHas('order_items', [
            'product_id' => $productId,
            'qty' => 2,
        ]);
        $this->assertDatabaseMissing('cart_items', [
            'user_id' => $consumer->id,
            'product_id' => $productId,
        ]);
    }

    public function test_consumer_upload_bukti_pembayaran_valid(): void
    {
        Storage::fake('public');

        $consumer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);

        $orderId = $this->seedPendingTransferOrder(
            buyerId: (int) $consumer->id,
            sellerId: (int) $seller->id,
            totalAmount: 70000
        );

        $response = $this->actingAs($consumer)
            ->from(route('orders.mine'))
            ->post(route('orders.transfer-proof', ['orderId' => $orderId]), [
                'paid_amount' => 70000,
                'proof' => UploadedFile::fake()->createWithContent('proof-valid.jpg', 'proof-valid'),
            ]);

        $response->assertRedirect(route('orders.mine'));
        $response->assertSessionHas('status');
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'payment_status' => 'pending_verification',
            'paid_amount' => 70000,
        ]);

        $proofPath = (string) DB::table('orders')->where('id', $orderId)->value('payment_proof_url');
        $this->assertNotSame('', $proofPath);
        Storage::disk('public')->assertExists(str_replace('storage/', '', $proofPath));
    }

    public function test_consumer_upload_bukti_pembayaran_dengan_file_tidak_valid(): void
    {
        Storage::fake('public');

        $consumer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);

        $orderId = $this->seedPendingTransferOrder(
            buyerId: (int) $consumer->id,
            sellerId: (int) $seller->id,
            totalAmount: 95000
        );

        $response = $this->actingAs($consumer)
            ->from(route('orders.mine'))
            ->post(route('orders.transfer-proof', ['orderId' => $orderId]), [
                'paid_amount' => 95000,
                'proof' => UploadedFile::fake()->create('proof-invalid.txt', 10, 'text/plain'),
            ]);

        $response->assertRedirect(route('orders.mine'));
        $response->assertSessionHasErrors('proof');
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'payment_status' => 'unpaid',
            'payment_proof_url' => null,
        ]);
    }

    private function seedStoreProduct(int $stockQty = 10, string $productName = 'Produk Black Box'): int
    {
        $mitra = User::factory()->create(['role' => 'mitra']);

        return (int) DB::table('store_products')->insertGetId([
            'mitra_id' => $mitra->id,
            'name' => $productName,
            'description' => 'Produk untuk skenario checkout black box.',
            'price' => 35000,
            'stock_qty' => $stockQty,
            'image_url' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedPendingTransferOrder(int $buyerId, int $sellerId, int $totalAmount): int
    {
        return (int) DB::table('orders')->insertGetId([
            'buyer_id' => $buyerId,
            'seller_id' => $sellerId,
            'order_source' => 'store_online',
            'total_amount' => $totalAmount,
            'payment_method' => 'bank_transfer',
            'payment_status' => 'unpaid',
            'order_status' => 'pending_payment',
            'payment_proof_url' => null,
            'paid_amount' => null,
            'payment_submitted_at' => null,
            'shipping_status' => 'pending',
            'resi_number' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
