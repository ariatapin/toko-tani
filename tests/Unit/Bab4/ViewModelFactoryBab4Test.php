<?php

namespace Tests\Unit\Bab4;

use App\Models\User;
use App\Support\AdminDashboardViewModelFactory;
use App\Support\MarketplaceLandingViewModelFactory;
use App\Support\WeatherWidgetViewModelFactory;
use Illuminate\Support\Collection;
use Tests\TestCase;

class ViewModelFactoryBab4Test extends TestCase
{
    public function test_weather_widget_factory_marks_bmkg_fallback_source_and_handles_invalid_notice_dates(): void
    {
        $factory = new WeatherWidgetViewModelFactory();

        $result = $factory->make(
            loc: [
                'label' => 'Kab. Sleman',
                'lat' => -7.716,
                'lng' => 110.355,
            ],
            current: [
                'source' => 'bmkg_fallback',
                'main' => [
                    'temp' => 26,
                    'humidity' => 88,
                ],
                'wind' => [
                    'speed' => 4.2,
                ],
            ],
            alert: [
                'severity' => 'yellow',
                'type' => 'rain',
                'message' => 'Curah hujan meningkat.',
                'valid_until' => 'tanggal-tidak-valid',
            ],
            adminNotice: (object) [
                'title' => 'Peringatan Wilayah',
                'message' => 'Pantau distribusi pagi ini.',
                'created_at' => 'invalid-date',
            ]
        );

        $this->assertSame('BMKG Fallback', $result['sourceLabel']);
        $this->assertSame('bmkg_fallback', $result['sourceCode']);
        $this->assertSame('WASPADA', $result['severityLabel']);
        $this->assertNull($result['validUntilLabel']);
        $this->assertNull($result['adminNoticeTimeLabel']);
        $this->assertSame('26 C', $result['tempLabel']);
    }

    public function test_marketplace_landing_factory_normalizes_invalid_source_and_uses_dashboard_target_for_non_consumer_user(): void
    {
        $factory = new MarketplaceLandingViewModelFactory();
        $admin = new User([
            'name' => 'Admin Uji',
            'email' => 'admin@example.test',
            'role' => 'admin',
        ]);

        $result = $factory->make($admin, [
            'currentRole' => 'admin',
            'productSource' => 'affiliate',
            'canUseAffiliateProductFilter' => false,
            'featuredProducts' => new Collection([
                (object) [
                    'id' => 17,
                    'product_type' => 'farmer',
                    'seller_kind' => 'seller',
                    'seller_id' => 41,
                    'name' => 'Tomat Cherry',
                    'description' => 'Segar',
                    'price' => 32000,
                    'stock_qty' => 9,
                    'distance_km' => 0.7,
                    'updated_at' => now(),
                ],
            ]),
        ]);

        $this->assertSame('all', $result['productSource']);
        $this->assertSame(route('dashboard'), $result['cartTarget']);
        $this->assertSame('seller', $result['featuredProductCards'][0]['seller_type']);
        $this->assertSame('< 1 km', $result['featuredProductCards'][0]['distance_label']);
    }

    public function test_admin_dashboard_factory_uses_admin_name_fallback_and_builds_top_priority_from_highest_bar(): void
    {
        $factory = new AdminDashboardViewModelFactory();

        $result = $factory->make([
            'pending_affiliate_applications' => 3,
            'pending_farmer_seller_applications' => 5,
            'active_mitra_orders' => 4,
            'active_orders' => 11,
            'total_users' => 22,
            'total_mitra' => 8,
            'active_affiliates' => 6,
            'active_sellers' => 7,
            'total_store_products' => 14,
            'total_pengajuan' => 12,
        ], null);

        $this->assertSame('Admin', $result['loggedInUserName']);
        $this->assertSame('Order Marketplace Aktif', $result['topPriority']['label']);
        $this->assertSame(11, $result['topPriority']['value']);
        $this->assertNotEmpty($result['adminChartBars'][0]['height_class']);
        $this->assertNotEmpty($result['statusRows'][0]['width_class']);
    }
}
