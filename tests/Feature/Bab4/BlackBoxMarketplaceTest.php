<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use App\Services\Weather\WeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BlackBoxMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketplace_menampilkan_daftar_produk(): void
    {
        $this->mock(WeatherService::class, function ($mock): void {
            $mock->shouldReceive('forecast')->andReturn(['list' => []]);
            $mock->shouldReceive('current')->andReturn([]);
        });

        $mitra = User::factory()->create([
            'role' => 'mitra',
            'name' => 'Mitra Marketplace',
        ]);

        DB::table('store_products')->insert([
            [
                'mitra_id' => $mitra->id,
                'name' => 'Cabai Merah Segar',
                'description' => 'Cabai segar untuk skenario black box marketplace.',
                'price' => 25000,
                'stock_qty' => 15,
                'image_url' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'mitra_id' => $mitra->id,
                'name' => 'Tomat Organik',
                'description' => 'Tomat organik untuk katalog marketplace.',
                'price' => 18000,
                'stock_qty' => 10,
                'image_url' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->get(route('landing'));

        $response->assertOk();
        $response->assertSee('Cabai Merah Segar');
        $response->assertSee('Tomat Organik');
    }

    public function test_detail_produk_menampilkan_informasi_produk(): void
    {
        $mitra = User::factory()->create([
            'role' => 'mitra',
            'name' => 'Mitra Detail Produk',
        ]);

        $productId = (int) DB::table('store_products')->insertGetId([
            'mitra_id' => $mitra->id,
            'name' => 'Pupuk NPK Premium',
            'description' => 'Pupuk NPK premium untuk pengujian detail produk.',
            'price' => 42000,
            'stock_qty' => 20,
            'image_url' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get(route('marketplace.product.show', [
            'productType' => 'store',
            'productId' => $productId,
        ]));

        $response->assertOk();
        $response->assertSee('Pupuk NPK Premium');
        $response->assertSee('Pupuk NPK premium untuk pengujian detail produk.');
        $response->assertSee('Deskripsi Produk');
        $response->assertSee('Kunjungi Toko');
    }
}
