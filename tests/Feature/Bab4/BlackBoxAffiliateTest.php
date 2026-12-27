<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use App\Services\Recommendation\RuleBasedRecommendationService;
use App\Services\Weather\WeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BlackBoxAffiliateTest extends TestCase
{
    use RefreshDatabase;

    public function test_affiliate_membuka_produk_yang_dapat_dipasarkan(): void
    {
        $this->mock(WeatherService::class, function ($mock): void {
            $mock->shouldReceive('forecast')->andReturn(['list' => []]);
            $mock->shouldReceive('current')->andReturn([]);
        });
        $this->mock(RuleBasedRecommendationService::class, function ($mock): void {
            $mock->shouldReceive('syncForUser')->andReturn([]);
        });

        $affiliate = User::factory()->create(['role' => 'consumer']);
        $mitra = User::factory()->create(['role' => 'mitra']);

        DB::table('consumer_profiles')->insert([
            'user_id' => $affiliate->id,
            'address' => null,
            'mode' => 'affiliate',
            'mode_status' => 'approved',
            'requested_mode' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('store_products')->insert([
            [
                'mitra_id' => $mitra->id,
                'name' => 'Produk Siap Affiliate',
                'description' => 'Produk affiliate aktif.',
                'price' => 88000,
                'stock_qty' => 18,
                'image_url' => null,
                'is_active' => true,
                'is_affiliate_enabled' => true,
                'affiliate_commission' => 10,
                'affiliate_expire_date' => now()->addDays(14)->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'mitra_id' => $mitra->id,
                'name' => 'Produk Non Affiliate',
                'description' => 'Produk tidak boleh dipasarkan affiliate.',
                'price' => 77000,
                'stock_qty' => 15,
                'image_url' => null,
                'is_active' => true,
                'is_affiliate_enabled' => false,
                'affiliate_commission' => 0,
                'affiliate_expire_date' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->actingAs($affiliate)->get(route('landing', [
            'source' => 'affiliate',
        ]));

        $response->assertOk();
        $response->assertSee('Produk Siap Affiliate');
        $response->assertDontSee('Produk Non Affiliate');
    }
}
