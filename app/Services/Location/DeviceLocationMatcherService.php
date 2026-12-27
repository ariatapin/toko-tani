<?php

namespace App\Services\Location;

use App\Models\City;
use App\Models\District;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class DeviceLocationMatcherService
{
    private const EARTH_RADIUS_KM = 6371;

    private const MAX_CITY_MATCH_DISTANCE_KM = 80.0;

    private const MAX_DISTRICT_MATCH_DISTANCE_KM = 20.0;

    /**
     * @return array<string, mixed>
     */
    public function match(float $lat, float $lng): array
    {
        if (! Schema::hasTable('cities')) {
            return $this->noMatch('cities_table_missing');
        }

        $nearestCities = $this->nearestCities($lat, $lng);
        if ($nearestCities->isEmpty()) {
            return $this->noMatch('city_coordinates_unavailable');
        }

        $nearestCity = $nearestCities->first();
        $distanceKm = is_numeric($nearestCity->distance_km ?? null)
            ? round((float) $nearestCity->distance_km, 2)
            : null;

        if ($distanceKm === null || $distanceKm > self::MAX_CITY_MATCH_DISTANCE_KM) {
            return $this->noMatch('city_out_of_range', [
                'distance_km' => $distanceKm,
                'nearest_city_label' => $this->cityLabel($nearestCity),
            ]);
        }

        $districtMatch = $this->matchDistrict(
            cityId: (int) ($nearestCity->id ?? 0),
            lat: $lat,
            lng: $lng
        );

        return [
            'matched' => true,
            'matched_by' => 'nearest_city',
            'province_id' => (int) ($nearestCity->province_id ?? 0),
            'city_id' => (int) ($nearestCity->id ?? 0),
            'district_id' => $districtMatch['district_id'],
            'city_lat' => $nearestCity->lat !== null ? (float) $nearestCity->lat : null,
            'city_lng' => $nearestCity->lng !== null ? (float) $nearestCity->lng : null,
            'city_label' => $this->cityLabel($nearestCity),
            'location_label' => $districtMatch['location_label'] ?: $this->cityLabel($nearestCity),
            'distance_km' => $distanceKm,
            'nearest_city_label' => $this->cityLabel($nearestCity),
        ];
    }

    /**
     * @return Collection<int, object>
     */
    private function nearestCities(float $lat, float $lng)
    {
        $distanceExpression = '(
            '.self::EARTH_RADIUS_KM.' * acos(
                LEAST(
                    1,
                    GREATEST(
                        -1,
                        cos(radians(?))
                        * cos(radians(lat))
                        * cos(radians(lng) - radians(?))
                        + sin(radians(?)) * sin(radians(lat))
                    )
                )
            )
        )';

        return City::query()
            ->select('id', 'province_id', 'name', 'type', 'lat', 'lng')
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->selectRaw($distanceExpression.' as distance_km', [$lat, $lng, $lat])
            ->orderBy('distance_km')
            ->limit(2)
            ->get();
    }

    /**
     * @return array{district_id:int|null,location_label:string|null}
     */
    private function matchDistrict(int $cityId, float $lat, float $lng): array
    {
        if (
            $cityId <= 0
            || ! Schema::hasTable('districts')
            || ! Schema::hasColumn('districts', 'lat')
            || ! Schema::hasColumn('districts', 'lng')
        ) {
            return [
                'district_id' => null,
                'location_label' => null,
            ];
        }

        $distanceExpression = '(
            '.self::EARTH_RADIUS_KM.' * acos(
                LEAST(
                    1,
                    GREATEST(
                        -1,
                        cos(radians(?))
                        * cos(radians(lat))
                        * cos(radians(lng) - radians(?))
                        + sin(radians(?)) * sin(radians(lat))
                    )
                )
            )
        )';

        $district = District::query()
            ->select('id', 'name')
            ->where('city_id', $cityId)
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->selectRaw($distanceExpression.' as distance_km', [$lat, $lng, $lat])
            ->orderBy('distance_km')
            ->first();

        $distanceKm = is_numeric($district?->distance_km ?? null)
            ? round((float) $district->distance_km, 2)
            : null;

        if (! $district || $distanceKm === null || $distanceKm > self::MAX_DISTRICT_MATCH_DISTANCE_KM) {
            return [
                'district_id' => null,
                'location_label' => null,
            ];
        }

        return [
            'district_id' => (int) $district->id,
            'location_label' => trim((string) ($district->name ?? '')) ?: null,
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function noMatch(string $reason, array $extra = []): array
    {
        return array_merge([
            'matched' => false,
            'matched_by' => null,
            'province_id' => null,
            'city_id' => null,
            'district_id' => null,
            'city_lat' => null,
            'city_lng' => null,
            'city_label' => null,
            'location_label' => null,
            'distance_km' => null,
            'nearest_city_label' => null,
            'reason' => $reason,
        ], $extra);
    }

    private function cityLabel(object $city): string
    {
        return trim(((string) ($city->type ?? '')).' '.((string) ($city->name ?? '')));
    }
}
