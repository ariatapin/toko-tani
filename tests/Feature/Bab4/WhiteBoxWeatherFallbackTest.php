<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use App\Services\Location\LocationResolver;
use App\Services\Weather\BmkgWeatherService;
use App\Services\Weather\OpenWeatherClient;
use App\Services\Weather\WeatherAlertEngine;
use App\Services\Weather\WeatherAggregatorService;
use App\Services\Weather\WeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhiteBoxWeatherFallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('weather.openweather.key', 'test-openweather-key');
        config()->set('weather.openweather.base', 'https://api.openweathermap.org');
        config()->set('weather.bmkg.base', 'https://api.bmkg.go.id');
        config()->set('weather.bmkg.forecast_path', '/publik/prakiraan-cuaca');
        config()->set('weather.fallback.lat', 0.0);
        config()->set('weather.fallback.lng', 0.0);
        config()->set('weather.fallback.label', 'Lokasi Default');
    }

    public function test_when_coordinates_and_region_code_are_unavailable_weather_alert_falls_back_to_no_data_message(): void
    {
        $this->useRealWeatherHttpClients();

        Http::fake([
            'https://api.openweathermap.org/data/2.5/weather*' => Http::response([], 500),
            'https://api.openweathermap.org/data/2.5/forecast*' => Http::response([], 500),
            'https://api.bmkg.go.id/publik/prakiraan-cuaca*' => Http::response([], 500),
        ]);

        $location = app(LocationResolver::class)->fallback();
        $service = app(WeatherService::class);
        $alertEngine = app(WeatherAlertEngine::class);

        $current = $service->current(
            (string) $location['type'],
            (int) $location['id'],
            (float) $location['lat'],
            (float) $location['lng']
        );
        $forecast = $service->forecast(
            (string) $location['type'],
            (int) $location['id'],
            (float) $location['lat'],
            (float) $location['lng']
        );
        $alert = $alertEngine->evaluateForecast($forecast);

        $this->assertSame('custom', $location['type']);
        $this->assertSame(0, (int) $location['id']);
        $this->assertSame(0.0, (float) $location['lat']);
        $this->assertSame(0.0, (float) $location['lng']);
        $this->assertSame('openweather', $current['source']);
        $this->assertSame('openweather', $forecast['source']);
        $this->assertSame('no_data', $alert['type']);
        $this->assertSame('Data cuaca belum tersedia.', $alert['message']);
        $this->assertDatabaseHas('weather_snapshots', [
            'provider' => 'openweather',
            'location_type' => 'custom',
            'location_id' => 0,
            'kind' => 'current',
        ]);
        $this->assertDatabaseHas('weather_snapshots', [
            'provider' => 'openweather',
            'location_type' => 'custom',
            'location_id' => 0,
            'kind' => 'forecast',
        ]);
    }

    public function test_when_coordinates_missing_and_region_code_available_but_bmkg_invalid_weather_is_unavailable(): void
    {
        $this->useRealWeatherHttpClients();

        Http::fake([
            'https://api.bmkg.go.id/publik/prakiraan-cuaca*' => Http::response('not-json', 200),
            'https://api.openweathermap.org/*' => Http::response([
                'main' => ['temp' => 29],
                'weather' => [['description' => 'clear sky']],
            ], 200),
        ]);

        $service = app(WeatherService::class);
        $alertEngine = app(WeatherAlertEngine::class);

        $current = $service->current('district', 3171010, 0.0, 0.0);
        $forecast = $service->forecast('district', 3171010, 0.0, 0.0);
        $alert = $alertEngine->evaluateForecast($forecast);

        $this->assertSame([], $current);
        $this->assertSame([], $forecast);
        $this->assertSame('no_data', $alert['type']);
        $this->assertSame('Data cuaca belum tersedia.', $alert['message']);
        Http::assertNotSent(function ($request): bool {
            return str_contains($request->url(), 'openweathermap.org');
        });
    }

    public function test_when_coordinates_missing_and_region_code_available_with_valid_bmkg_it_uses_bmkg_fallback(): void
    {
        $this->useRealWeatherHttpClients();

        Http::fake([
            'https://api.bmkg.go.id/publik/prakiraan-cuaca*' => Http::response($this->validBmkgResponse(
                description: 'Hujan Ringan',
                temp: 27.4,
                humidity: 84,
                windSpeed: 4.2
            ), 200),
            'https://api.openweathermap.org/*' => Http::response([], 500),
        ]);

        $service = app(WeatherService::class);

        $current = $service->current('district', 3171010, 0.0, 0.0);
        $forecast = $service->forecast('district', 3171010, 0.0, 0.0);

        $this->assertSame('bmkg_fallback', $current['source']);
        $this->assertSame(27.4, data_get($current, 'main.temp'));
        $this->assertSame(84, data_get($current, 'main.humidity'));
        $this->assertSame('Hujan Ringan', data_get($current, 'weather.0.description'));
        $this->assertSame('bmkg_fallback', $forecast['source']);
        $this->assertSame('Hujan Ringan', data_get($forecast, 'list.0.weather.0.description'));
        Http::assertNotSent(function ($request): bool {
            return str_contains($request->url(), 'openweathermap.org');
        });
    }

    public function test_when_coordinates_available_and_openweather_valid_it_uses_openweather_and_snapshot_cache(): void
    {
        $this->useRealWeatherHttpClients();

        Http::fake([
            'https://api.openweathermap.org/data/2.5/weather*' => Http::response($this->validOpenWeatherCurrent(
                temp: 29.6,
                humidity: 78,
                description: 'clear sky',
                windSpeed: 3.1
            ), 200),
            'https://api.openweathermap.org/data/2.5/forecast*' => Http::response($this->validOpenWeatherForecast(
                temp: 29.6,
                humidity: 78,
                description: 'clear sky',
                windSpeed: 3.1
            ), 200),
            'https://api.bmkg.go.id/*' => Http::response([], 500),
        ]);

        ['user' => $user] = $this->seedUserWithCityLocation();

        $location = app(LocationResolver::class)->forUser($user);
        $service = app(WeatherService::class);

        $firstCurrent = $service->current(
            (string) $location['type'],
            (int) $location['id'],
            (float) $location['lat'],
            (float) $location['lng']
        );
        $firstForecast = $service->forecast(
            (string) $location['type'],
            (int) $location['id'],
            (float) $location['lat'],
            (float) $location['lng']
        );
        $secondCurrent = $service->current(
            (string) $location['type'],
            (int) $location['id'],
            (float) $location['lat'],
            (float) $location['lng']
        );
        $secondForecast = $service->forecast(
            (string) $location['type'],
            (int) $location['id'],
            (float) $location['lat'],
            (float) $location['lng']
        );

        $this->assertSame('district', $location['type']);
        $this->assertSame('Kota Bandung', $location['label']);
        $this->assertSame('openweather', $firstCurrent['source']);
        $this->assertSame(29.6, data_get($firstCurrent, 'main.temp'));
        $this->assertSame('openweather', $firstForecast['source']);
        $this->assertSame('clear sky', data_get($firstForecast, 'list.0.weather.0.description'));
        $this->assertSame('openweather', $secondCurrent['source']);
        $this->assertSame(29.6, data_get($secondCurrent, 'main.temp'));
        $this->assertSame('openweather', $secondForecast['source']);
        $this->assertSame('clear sky', data_get($secondForecast, 'list.0.weather.0.description'));
        $this->assertDatabaseHas('weather_snapshots', [
            'provider' => 'openweather',
            'location_type' => 'district',
            'location_id' => (int) $location['id'],
            'kind' => 'current',
        ]);
        $this->assertDatabaseHas('weather_snapshots', [
            'provider' => 'openweather',
            'location_type' => 'district',
            'location_id' => (int) $location['id'],
            'kind' => 'forecast',
        ]);
        Http::assertSentCount(2);
    }

    public function test_when_openweather_invalid_and_region_code_unavailable_it_keeps_openweather_payload_and_no_data_alert(): void
    {
        $this->useRealWeatherHttpClients();

        Http::fake([
            'https://api.openweathermap.org/data/2.5/weather*' => Http::response([
                'main' => ['temp' => null, 'humidity' => null],
                'weather' => [['description' => 'unknown']],
                'wind' => ['speed' => null],
            ], 200),
            'https://api.openweathermap.org/data/2.5/forecast*' => Http::response([
                'list' => [],
            ], 200),
            'https://api.bmkg.go.id/*' => Http::response([], 500),
        ]);

        $service = app(WeatherService::class);
        $alertEngine = app(WeatherAlertEngine::class);

        $current = $service->current('custom', 0, -6.2, 106.8);
        $forecast = $service->forecast('custom', 0, -6.2, 106.8);
        $alert = $alertEngine->evaluateForecast($forecast);

        $this->assertSame('openweather', $current['source']);
        $this->assertNull(data_get($current, 'main.temp'));
        $this->assertSame('unknown', data_get($current, 'weather.0.description'));
        $this->assertSame('openweather', $forecast['source']);
        $this->assertSame([], data_get($forecast, 'list'));
        $this->assertSame('no_data', $alert['type']);
        $this->assertSame('Data cuaca belum tersedia.', $alert['message']);
    }

    public function test_when_openweather_invalid_and_region_code_available_with_valid_bmkg_it_uses_bmkg_fallback(): void
    {
        $this->useRealWeatherHttpClients();

        Http::fake([
            'https://api.openweathermap.org/data/2.5/weather*' => Http::response([
                'main' => ['temp' => null, 'humidity' => null],
                'weather' => [['description' => 'unknown']],
            ], 200),
            'https://api.openweathermap.org/data/2.5/forecast*' => Http::response([
                'list' => [],
            ], 200),
            'https://api.bmkg.go.id/publik/prakiraan-cuaca*' => Http::response($this->validBmkgResponse(
                description: 'Cerah Berawan',
                temp: 28.5,
                humidity: 81,
                windSpeed: 2.8
            ), 200),
        ]);

        ['user' => $user] = $this->seedUserWithCityLocation();

        $location = app(LocationResolver::class)->forUser($user);
        $service = app(WeatherService::class);

        $current = $service->current(
            (string) $location['type'],
            (int) $location['id'],
            (float) $location['lat'],
            (float) $location['lng']
        );
        $forecast = $service->forecast(
            (string) $location['type'],
            (int) $location['id'],
            (float) $location['lat'],
            (float) $location['lng']
        );

        $this->assertSame('bmkg_fallback', $current['source']);
        $this->assertSame(28.5, data_get($current, 'main.temp'));
        $this->assertSame('Cerah Berawan', data_get($current, 'weather.0.description'));
        $this->assertSame('bmkg_fallback', $forecast['source']);
        $this->assertSame('Cerah Berawan', data_get($forecast, 'list.0.weather.0.description'));
    }

    public function test_when_openweather_invalid_and_bmkg_fails_it_uses_stale_bmkg_cache_if_available(): void
    {
        $this->useRealWeatherHttpClients();

        Http::fake([
            'https://api.openweathermap.org/data/2.5/weather*' => Http::response([
                'main' => ['temp' => null, 'humidity' => null],
                'weather' => [['description' => 'unknown']],
            ], 200),
            'https://api.openweathermap.org/data/2.5/forecast*' => Http::response([
                'list' => [],
            ], 200),
            'https://api.bmkg.go.id/publik/prakiraan-cuaca*' => Http::response([
                'status' => 'error',
            ], 500),
        ]);

        ['user' => $user, 'district_id' => $districtId] = $this->seedUserWithCityLocation();

        DB::table('weather_caches')->insert([
            'provider' => 'bmkg',
            'cache_key' => 'bmkg:forecast:' . $districtId,
            'kode_wilayah' => (string) $districtId,
            'payload' => json_encode([
                'items' => [[
                    'local_datetime' => '2026-06-03 09:00:00',
                    't' => 26.8,
                    'hu' => 88,
                    'ws' => 1.9,
                    'wd' => 'Utara',
                    'weather_desc' => 'Berawan Tebal',
                ]],
            ], JSON_UNESCAPED_UNICODE),
            'fetched_at' => now()->subHours(8),
            'valid_until' => now()->subHours(2),
            'created_at' => now()->subHours(8),
            'updated_at' => now()->subHours(8),
        ]);

        $location = app(LocationResolver::class)->forUser($user);
        $service = app(WeatherService::class);

        $current = $service->current(
            (string) $location['type'],
            (int) $location['id'],
            (float) $location['lat'],
            (float) $location['lng']
        );
        $forecast = $service->forecast(
            (string) $location['type'],
            (int) $location['id'],
            (float) $location['lat'],
            (float) $location['lng']
        );

        $this->assertSame('bmkg_fallback', $current['source']);
        $this->assertSame(26.8, data_get($current, 'main.temp'));
        $this->assertSame('Berawan Tebal', data_get($current, 'weather.0.description'));
        $this->assertSame('bmkg_fallback', $forecast['source']);
        $this->assertSame('Berawan Tebal', data_get($forecast, 'list.0.weather.0.description'));
        $this->assertDatabaseHas('weather_caches', [
            'provider' => 'bmkg',
            'cache_key' => 'bmkg:forecast:' . $districtId,
        ]);
    }

    private function validOpenWeatherCurrent(
        float $temp = 29.0,
        int $humidity = 80,
        string $description = 'clear sky',
        float $windSpeed = 3.0
    ): array {
        return [
            'coord' => ['lat' => -6.9175, 'lon' => 107.6191],
            'weather' => [[
                'main' => 'Clear',
                'description' => $description,
            ]],
            'main' => [
                'temp' => $temp,
                'humidity' => $humidity,
            ],
            'wind' => [
                'speed' => $windSpeed,
            ],
        ];
    }

    private function validOpenWeatherForecast(
        float $temp = 29.0,
        int $humidity = 80,
        string $description = 'clear sky',
        float $windSpeed = 3.0
    ): array {
        return [
            'list' => [[
                'dt_txt' => '2026-06-03 09:00:00',
                'main' => [
                    'temp' => $temp,
                    'humidity' => $humidity,
                ],
                'weather' => [[
                    'main' => 'Clear',
                    'description' => $description,
                ]],
                'wind' => [
                    'speed' => $windSpeed,
                ],
                'pop' => 0.1,
                'rain' => ['3h' => 0],
            ]],
        ];
    }

    private function validBmkgResponse(
        string $description = 'Cerah',
        float $temp = 28.0,
        int $humidity = 80,
        float $windSpeed = 3.0
    ): array {
        return [
            'data' => [[
                'cuaca' => [[
                    [
                        'local_datetime' => '2026-06-03 09:00:00',
                        't' => $temp,
                        'hu' => $humidity,
                        'ws' => $windSpeed,
                        'wd' => 'Barat',
                        'weather_desc' => $description,
                    ],
                ]],
            ]],
        ];
    }

    /**
     * @return array{user:User,district_id:int}
     */
    private function seedUserWithCityLocation(): array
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
            'lat' => -6.9175,
            'lng' => 107.6191,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $districtId = DB::table('districts')->insertGetId([
            'city_id' => $cityId,
            'name' => 'Coblong',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'role' => 'consumer',
            'province_id' => $provinceId,
            'city_id' => $cityId,
            'district_id' => $districtId,
            'lat' => null,
            'lng' => null,
        ]);

        return [
            'user' => $user,
            'district_id' => (int) $districtId,
        ];
    }

    private function useRealWeatherHttpClients(): void
    {
        $this->app->forgetInstance(OpenWeatherClient::class);
        $this->app->forgetInstance(WeatherAggregatorService::class);
        $this->app->forgetInstance(WeatherService::class);

        $this->app->bind(OpenWeatherClient::class, fn () => new OpenWeatherClient());
        $this->app->bind(WeatherAggregatorService::class, fn ($app) => new WeatherAggregatorService(
            $app->make(OpenWeatherClient::class),
            $app->make(BmkgWeatherService::class)
        ));
        $this->app->bind(WeatherService::class, fn ($app) => new WeatherService(
            $app->make(WeatherAggregatorService::class)
        ));
    }
}
