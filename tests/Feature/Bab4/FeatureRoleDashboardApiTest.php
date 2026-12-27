<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FeatureRoleDashboardApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_dashboard_routes_that_require_login(): void
    {
        $loginRedirect = route('landing', ['auth' => 'login']);

        $this->get('/dashboard')->assertRedirect($loginRedirect);
        $this->get('/admin/dashboard')->assertRedirect($loginRedirect);
        $this->get('/mitra/dashboard')->assertRedirect($loginRedirect);
    }

    public function test_admin_is_redirected_to_and_can_open_admin_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertRedirect('/admin/dashboard');

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk();
    }

    public function test_mitra_is_redirected_to_and_can_open_mitra_dashboard(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);

        $this->actingAs($mitra)
            ->get('/dashboard')
            ->assertRedirect('/mitra/dashboard');

        $this->actingAs($mitra)
            ->get('/mitra/dashboard')
            ->assertOk();
    }

    public function test_regular_consumer_is_redirected_to_marketplace_landing_not_a_separate_consumer_dashboard(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);

        $this->actingAs($consumer)
            ->get('/dashboard')
            ->assertRedirect(route('landing'));
    }

    public function test_consumer_with_approved_seller_mode_can_access_seller_dashboard(): void
    {
        $seller = User::factory()->create(['role' => 'consumer']);
        $this->seedApprovedConsumerMode((int) $seller->id, 'farmer_seller');

        $this->actingAs($seller)
            ->get('/seller/dashboard')
            ->assertOk();
    }

    public function test_consumer_with_approved_affiliate_mode_can_access_affiliate_dashboard(): void
    {
        $affiliate = User::factory()->create(['role' => 'consumer']);
        $this->seedApprovedConsumerMode((int) $affiliate->id, 'affiliate');

        $this->actingAs($affiliate)
            ->get('/affiliate/dashboard')
            ->assertOk();
    }

    public function test_wrong_role_is_rejected_from_restricted_web_and_api_routes(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);
        $mitra = User::factory()->create(['role' => 'mitra']);

        $this->actingAs($consumer)
            ->get('/admin/dashboard')
            ->assertForbidden();

        Sanctum::actingAs($mitra);

        $this->getJson('/api/consumer/orders')
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthorized role.',
                'data' => null,
                'errors' => [
                    'role' => 'mitra',
                ],
            ]);
    }

    public function test_internal_product_api_returns_actual_structure_for_mitra_admin_products_route(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        [$provinceId, $cityId] = $this->seedRegionHierarchy();
        $warehouseId = DB::table('warehouses')->insertGetId([
            'code' => 'GDG-BDG-02',
            'name' => 'Gudang Mitra Test',
            'province_id' => $provinceId,
            'city_id' => $cityId,
            'address' => 'Jl. Uji Gudang',
            'is_active' => true,
            'notes' => null,
            'created_by' => $mitra->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_products')->insert([
            'name' => 'Benih Cabai API',
            'description' => 'Produk admin untuk API internal',
            'price' => 18000,
            'unit' => 'kg',
            'min_order_qty' => 1,
            'stock_qty' => 25,
            'is_active' => true,
            'warehouse_id' => $warehouseId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($mitra);

        $this->getJson('/api/mitra/admin-products')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Data produk admin aktif berhasil diambil.',
                'errors' => null,
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [[
                    'id',
                    'name',
                    'description',
                    'price',
                    'unit',
                    'stock_qty',
                    'warehouse_code',
                    'warehouse_name',
                ]],
                'errors',
            ])
            ->assertJsonPath('data.0.name', 'Benih Cabai API');
    }

    public function test_region_api_returns_actual_structure_for_province_city_and_district_routes(): void
    {
        [$provinceId, $cityId, $districtId] = $this->seedRegionHierarchy();

        $this->getJson('/api/regions/provinces')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Data provinsi berhasil diambil.',
                'errors' => null,
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [[
                    'id',
                    'name',
                ]],
                'errors',
            ])
            ->assertJsonPath('data.0.id', $provinceId);

        $this->getJson('/api/regions/cities/' . $provinceId)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Data kota berhasil diambil.',
                'errors' => null,
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [[
                    'id',
                    'name',
                    'type',
                    'lat',
                    'lng',
                ]],
                'errors',
            ])
            ->assertJsonPath('data.0.id', $cityId);

        $this->getJson('/api/regions/districts/' . $cityId)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Data kecamatan berhasil diambil.',
                'errors' => null,
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [[
                    'id',
                    'name',
                    'lat',
                    'lng',
                ]],
                'errors',
            ])
            ->assertJsonPath('data.0.id', $districtId);
    }

    public function test_weather_payload_is_available_via_consumer_dashboard_api_route(): void
    {
        [$provinceId, $cityId] = $this->seedRegionHierarchy();
        $consumer = User::factory()->create([
            'role' => 'consumer',
            'province_id' => $provinceId,
            'city_id' => $cityId,
        ]);

        Sanctum::actingAs($consumer);

        $this->getJson('/api/consumer/dashboard')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Ringkasan dashboard consumer berhasil diambil.',
                'errors' => null,
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'counts' => [
                        'pending_payment',
                        'shipped',
                        'completed',
                    ],
                    'weather' => [
                        'location',
                        'lat',
                        'lng',
                        'current',
                        'alert',
                    ],
                ],
                'errors',
            ])
            ->assertJsonPath('data.weather.location', 'Kota Bandung');
    }

    public function test_internal_order_api_returns_actual_structure_for_consumer_orders_route(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);
        $seller = User::factory()->create(['role' => 'mitra']);

        $orderId = DB::table('orders')->insertGetId([
            'buyer_id' => $consumer->id,
            'seller_id' => $seller->id,
            'order_source' => 'store_online',
            'total_amount' => 99000,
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

        Sanctum::actingAs($consumer);

        $this->getJson('/api/consumer/orders')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Daftar order consumer berhasil diambil.',
                'errors' => null,
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [[
                    'id',
                    'buyer_id',
                    'seller_id',
                    'order_source',
                    'total_amount',
                    'payment_status',
                    'order_status',
                ]],
                'errors',
            ])
            ->assertJsonPath('data.0.id', $orderId);
    }

    public function test_internal_wallet_api_returns_actual_forbidden_contract_for_regular_consumer(): void
    {
        $consumer = User::factory()->create(['role' => 'consumer']);

        Sanctum::actingAs($consumer);

        $this->postJson('/api/wallet/withdraw', [
            'amount' => 10000,
        ])->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Withdraw hanya untuk affiliate/penjual yang sudah disetujui admin.',
                'data' => null,
                'errors' => null,
            ]);
    }

    public function test_internal_procurement_api_returns_actual_structure_for_mitra_procurement_orders_route(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);

        $orderId = DB::table('admin_orders')->insertGetId([
            'mitra_id' => $mitra->id,
            'total_amount' => 210000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => null,
            'paid_amount' => null,
            'payment_submitted_at' => null,
            'payment_verified_at' => null,
            'notes' => 'Order procurement internal API',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($mitra);

        $this->getJson('/api/mitra/procurement/orders')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Data order pengadaan mitra berhasil diambil.',
                'errors' => null,
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [[
                    'id',
                    'mitra_id',
                    'total_amount',
                    'status',
                    'payment_status',
                    'payment_method',
                    'paid_amount',
                    'payment_submitted_at',
                    'payment_verified_at',
                ]],
                'errors',
            ])
            ->assertJsonPath('data.0.id', $orderId);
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

    /**
     * @return array{0:int,1:int,2:int}
     */
    private function seedRegionHierarchy(): array
    {
        $provinceId = DB::table('provinces')->insertGetId([
            'name' => 'Jawa Barat',
            'code' => 'JABAR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cityId = DB::table('cities')->insertGetId([
            'province_id' => $provinceId,
            'name' => 'Bandung',
            'type' => 'Kota',
            'lat' => -6.9174640,
            'lng' => 107.6191230,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $districtId = DB::table('districts')->insertGetId([
            'city_id' => $cityId,
            'name' => 'Coblong',
            'lat' => -6.8898360,
            'lng' => 107.6105930,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$provinceId, $cityId, $districtId];
    }
}
