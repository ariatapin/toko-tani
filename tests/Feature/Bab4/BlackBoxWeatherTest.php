<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use App\Services\Location\LocationResolver;
use App\Services\Recommendation\RuleBasedRecommendationService;
use App\Services\Weather\WeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlackBoxWeatherTest extends TestCase
{
    use RefreshDatabase;

    public function test_weather_widget_menampilkan_informasi_cuaca_saat_lokasi_tersedia(): void
    {
        $user = User::factory()->create(['role' => 'consumer']);

        $this->mock(LocationResolver::class, function ($mock): void {
            $mock->shouldReceive('forUser')->andReturn([
                'type' => 'city',
                'id' => 3374,
                'lat' => -7.7956,
                'lng' => 110.3695,
                'label' => 'Kota Yogyakarta',
                'source' => 'user_region',
            ]);
            $mock->shouldReceive('fallback')->andReturn([
                'type' => 'custom',
                'id' => 1,
                'lat' => -6.2,
                'lng' => 106.8,
                'label' => 'Fallback',
                'source' => 'fallback',
            ]);
        });

        $this->mock(WeatherService::class, function ($mock): void {
            $mock->shouldReceive('forecast')->andReturn([
                'list' => [],
                'source' => 'openweather',
            ]);
            $mock->shouldReceive('current')->andReturn([
                'source' => 'openweather',
                'main' => [
                    'temp' => 29,
                    'humidity' => 82,
                ],
                'wind' => [
                    'speed' => 3,
                ],
            ]);
        });

        $this->mock(RuleBasedRecommendationService::class, function ($mock): void {
            $mock->shouldReceive('syncForUser')->andReturn([]);
        });

        $response = $this->actingAs($user)->get(route('landing'));

        $response->assertOk();
        $response->assertSee('Kota Yogyakarta');
        $response->assertSee('29 C');
        $response->assertSee('82 %');
        $response->assertSee('3 m/s');
        $response->assertSee('OpenWeather');
    }

    public function test_weather_fallback_berjalan_ketika_sumber_bmkg_aktif(): void
    {
        $user = User::factory()->create(['role' => 'consumer']);

        $this->mock(LocationResolver::class, function ($mock): void {
            $mock->shouldReceive('forUser')->andReturn([
                'type' => 'city',
                'id' => 3578,
                'lat' => -6.9175,
                'lng' => 107.6191,
                'label' => 'Kota Bandung',
                'source' => 'user_region',
            ]);
            $mock->shouldReceive('fallback')->andReturn([
                'type' => 'custom',
                'id' => 1,
                'lat' => -6.2,
                'lng' => 106.8,
                'label' => 'Fallback',
                'source' => 'fallback',
            ]);
        });

        $this->mock(WeatherService::class, function ($mock): void {
            $mock->shouldReceive('forecast')->andReturn([
                'list' => [],
                'source' => 'bmkg_fallback',
            ]);
            $mock->shouldReceive('current')->andReturn([
                'source' => 'bmkg_fallback',
                'main' => [
                    'temp' => 27,
                    'humidity' => 80,
                ],
                'wind' => [
                    'speed' => 2,
                ],
            ]);
        });

        $this->mock(RuleBasedRecommendationService::class, function ($mock): void {
            $mock->shouldReceive('syncForUser')->andReturn([]);
        });

        $response = $this->actingAs($user)->get(route('landing'));

        $response->assertOk();
        $response->assertSee('Kota Bandung');
        $response->assertSee('BMKG Fallback');
        $response->assertSee('Fallback aktif: data cuaca sementara menggunakan BMKG.');
    }
}
