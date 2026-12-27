<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BlackBoxProcurementTest extends TestCase
{
    use RefreshDatabase;

    public function test_mitra_membuat_order_procurement_b2b(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        $adminProductId = $this->seedAdminProduct(name: 'Bibit Padi Procurement', price: 15000, minOrderQty: 2, stockQty: 40);

        $response = $this->actingAs($mitra)->post(route('mitra.procurement.createOrder'), [
            'items' => [
                [
                    'admin_product_id' => $adminProductId,
                    'qty' => 4,
                    'selected' => 1,
                ],
            ],
            'notes' => 'Restock mingguan',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('admin_orders', [
            'mitra_id' => $mitra->id,
            'status' => 'pending',
            'total_amount' => 60000,
        ]);

        $orderId = (int) DB::table('admin_orders')->where('mitra_id', $mitra->id)->value('id');
        $this->assertDatabaseHas('admin_order_items', [
            'admin_order_id' => $orderId,
            'admin_product_id' => $adminProductId,
            'qty' => 4,
        ]);
    }

    public function test_mitra_upload_bukti_pembayaran_procurement(): void
    {
        Storage::fake('public');

        $mitra = User::factory()->create(['role' => 'mitra']);
        $orderId = $this->seedAdminOrder(
            mitraId: (int) $mitra->id,
            totalAmount: 175000,
            status: 'approved',
            paymentStatus: 'unpaid'
        );

        $response = $this->actingAs($mitra)
            ->post(route('mitra.procurement.submitPayment', ['orderId' => $orderId]), [
                'payment_method' => 'bank_transfer',
                'paid_amount' => 175000,
                'payment_note' => 'Transfer procurement valid',
                'payment_proof' => UploadedFile::fake()->create('procurement-proof.pdf', 64, 'application/pdf'),
            ]);

        $response->assertRedirect(route('mitra.procurement.show', ['orderId' => $orderId]));
        $this->assertDatabaseHas('admin_orders', [
            'id' => $orderId,
            'payment_status' => 'pending_verification',
            'payment_method' => 'bank_transfer',
            'paid_amount' => 175000,
        ]);

        $proofPath = (string) DB::table('admin_orders')->where('id', $orderId)->value('payment_proof_url');
        $this->assertNotSame('', $proofPath);
        Storage::disk('public')->assertExists($proofPath);
    }

    public function test_admin_memverifikasi_pembayaran_procurement(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $mitra = User::factory()->create(['role' => 'mitra']);

        $orderId = $this->seedAdminOrder(
            mitraId: (int) $mitra->id,
            totalAmount: 90000,
            status: 'approved',
            paymentStatus: 'pending_verification',
            paidAmount: 90000,
            paymentMethod: 'bank_transfer'
        );

        $response = $this->actingAs($admin)
            ->post(route('admin.procurement.orders.paymentStatus', ['adminOrderId' => $orderId]), [
                'payment_status' => 'paid',
                'payment_note' => 'Pembayaran procurement terverifikasi',
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('admin_orders', [
            'id' => $orderId,
            'payment_status' => 'paid',
            'status' => 'processing',
            'payment_verified_by' => $admin->id,
        ]);
    }

    public function test_mitra_konfirmasi_barang_diterima_dan_settlement_stok(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        $adminProductId = $this->seedAdminProduct(name: 'Pupuk Settlement', price: 50000, minOrderQty: 1, stockQty: 60, unit: 'kg');

        $orderId = $this->seedAdminOrder(
            mitraId: (int) $mitra->id,
            totalAmount: 100000,
            status: 'shipped',
            paymentStatus: 'paid',
            paidAmount: 100000,
            paymentMethod: 'bank_transfer'
        );

        DB::table('admin_order_items')->insert([
            'admin_order_id' => $orderId,
            'admin_product_id' => $adminProductId,
            'product_name' => 'Pupuk Settlement',
            'price_per_unit' => 50000,
            'unit' => 'kg',
            'qty' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($mitra)
            ->post(route('mitra.procurement.confirmReceived', ['orderId' => $orderId]), [
                'note' => 'Barang diterima lengkap',
            ]);

        $response->assertRedirect(route('mitra.procurement.show', ['orderId' => $orderId]));
        $this->assertDatabaseHas('admin_orders', [
            'id' => $orderId,
            'status' => 'delivered',
        ]);
        $this->assertDatabaseHas('procurement_stock_settlements', [
            'admin_order_id' => $orderId,
            'mitra_id' => $mitra->id,
            'line_count' => 1,
            'total_qty' => 2,
        ]);
        $this->assertDatabaseHas('store_products', [
            'mitra_id' => $mitra->id,
            'source_admin_product_id' => $adminProductId,
            'name' => 'Pupuk Settlement',
            'stock_qty' => 2,
        ]);
    }

    private function seedAdminProduct(string $name, int $price, int $minOrderQty, int $stockQty, string $unit = 'kg'): int
    {
        return (int) DB::table('admin_products')->insertGetId([
            'name' => $name,
            'description' => 'Produk procurement black box.',
            'price' => $price,
            'unit' => $unit,
            'min_order_qty' => $minOrderQty,
            'stock_qty' => $stockQty,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedAdminOrder(
        int $mitraId,
        int $totalAmount,
        string $status,
        string $paymentStatus,
        ?int $paidAmount = null,
        ?string $paymentMethod = null
    ): int {
        return (int) DB::table('admin_orders')->insertGetId([
            'mitra_id' => $mitraId,
            'total_amount' => $totalAmount,
            'status' => $status,
            'notes' => null,
            'payment_status' => $paymentStatus,
            'payment_method' => $paymentMethod,
            'paid_amount' => $paidAmount,
            'payment_proof_url' => $paymentStatus === 'pending_verification' || $paymentStatus === 'paid'
                ? 'procurement-payments/proof-procurement.pdf'
                : null,
            'payment_submitted_at' => $paymentStatus === 'pending_verification' || $paymentStatus === 'paid'
                ? now()->subHour()
                : null,
            'payment_verified_at' => $paymentStatus === 'paid' ? now()->subMinutes(30) : null,
            'payment_verified_by' => null,
            'payment_note' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
