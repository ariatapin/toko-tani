<?php

namespace Tests\Unit\Bab4;

use App\Services\Weather\BmkgWeatherService;
use App\Services\Weather\OpenWeatherClient;
use App\Services\Weather\WeatherAggregatorService;
use Mockery;
use Tests\TestCase;

class WeatherAggregatorServiceBab4Test extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_current_uses_bmkg_directly_when_coordinates_are_missing_but_region_code_exists(): void
    {
        $openWeather = Mockery::mock(OpenWeatherClient::class);
        $bmkg = Mockery::mock(BmkgWeatherService::class);

        $openWeather->shouldNotReceive('current');
        $bmkg->shouldReceive('forecastByRegionCode')
            ->once()
            ->with('3273010')
            ->andReturn([
                'items' => [[
                    'local_datetime' => '2026-06-03 09:00:00',
                    't' => 24.5,
                    'hu' => 91,
                    'ws' => 2.8,
                    'wd' => 'Timur',
                    'weather_desc' => 'Kabut Tipis',
                ]],
            ]);

        $service = new WeatherAggregatorService($openWeather, $bmkg);
        $result = $service->current(0.0, 0.0, '3273010');

        $this->assertSame('bmkg_fallback', $result['source']);
        $this->assertSame('Mist', data_get($result, 'weather.0.main'));
        $this->assertSame('Kabut Tipis', data_get($result, 'weather.0.description'));
        $this->assertSame(24.5, data_get($result, 'main.temp'));
    }

    public function test_current_returns_empty_payload_when_coordinates_are_missing_and_bmkg_payload_is_invalid(): void
    {
        $openWeather = Mockery::mock(OpenWeatherClient::class);
        $bmkg = Mockery::mock(BmkgWeatherService::class);

        $openWeather->shouldNotReceive('current');
        $bmkg->shouldReceive('forecastByRegionCode')
            ->once()
            ->with('3273010')
            ->andReturn([
                'items' => [],
            ]);

        $service = new WeatherAggregatorService($openWeather, $bmkg);

        $this->assertSame([], $service->current(0.0, 0.0, '3273010'));
    }

    public function test_forecast_keeps_openweather_source_when_payload_is_invalid_and_no_bmkg_code_is_available(): void
    {
        $openWeather = Mockery::mock(OpenWeatherClient::class);
        $bmkg = Mockery::mock(BmkgWeatherService::class);

        $openWeather->shouldReceive('forecast')
            ->once()
            ->with(-7.8, 110.3)
            ->andReturn([
                'list' => [[
                    'main' => ['temp' => null],
                    'weather' => [['description' => 'unknown']],
                ]],
            ]);
        $bmkg->shouldNotReceive('forecastByRegionCode');

        $service = new WeatherAggregatorService($openWeather, $bmkg);
        $result = $service->forecast(-7.8, 110.3, null);

        $this->assertSame('openweather', $result['source']);
        $this->assertSame('unknown', data_get($result, 'list.0.weather.0.description'));
        $this->assertNull(data_get($result, 'list.0.main.temp'));
    }

    public function test_forecast_returns_openweather_source_marker_when_openweather_throws_and_no_bmkg_code_exists(): void
    {
        $openWeather = Mockery::mock(OpenWeatherClient::class);
        $bmkg = Mockery::mock(BmkgWeatherService::class);

        $openWeather->shouldReceive('forecast')
            ->once()
            ->with(-7.8, 110.3)
            ->andThrow(new \RuntimeException('Network down'));
        $bmkg->shouldNotReceive('forecastByRegionCode');

        $service = new WeatherAggregatorService($openWeather, $bmkg);
        $result = $service->forecast(-7.8, 110.3, '');

        $this->assertSame(['source' => 'openweather'], $result);
    }
}
