<?php

namespace App\Services\Location;

use App\Models\City;
use App\Models\User;

class LocationResolver
{
    public function __construct(
        private readonly DeviceLocationMatcherService $deviceLocationMatcher
    ) {
    }

    public function forUser(?User $user): array
    {
        if (! $user) {
            return $this->fallback();
        }

        $cityLocation = $this->resolveCityLocation($user->city_id);
        if (
            $cityLocation !== null
            && $cityLocation['lat'] !== null
            && $cityLocation['lng'] !== null
            && $this->hasSyncedRegion($user)
        ) {
            return [
                'type' => 'district',
                'id' => (int) ($user->district_id ?? 0),
                'lat' => (float) $cityLocation['lat'],
                'lng' => (float) $cityLocation['lng'],
                'label' => (string) ($cityLocation['label'] ?? 'Lokasi User'),
                'source' => 'districts.city_latlng',
            ];
        }

        if ($cityLocation !== null && $this->hasSyncedRegion($user)) {
            return [
                'type' => 'district',
                'id' => (int) ($user->district_id ?? 0),
                'lat' => 0.0,
                'lng' => 0.0,
                'label' => $this->resolveStoredCoordinateLabel($cityLocation),
                'source' => 'districts.city_label_only',
            ];
        }

        if ($user->lat !== null && $user->lng !== null) {
            $matchedLocation = $this->deviceLocationMatcher->match(
                (float) $user->lat,
                (float) $user->lng
            );

            if (($matchedLocation['matched'] ?? false) === true && empty($user->city_id)) {
                return [
                    'type' => 'city',
                    'id' => (int) ($matchedLocation['city_id'] ?? 0),
                    'lat' => (float) ($matchedLocation['city_lat'] ?? $user->lat),
                    'lng' => (float) ($matchedLocation['city_lng'] ?? $user->lng),
                    'label' => (string) ($matchedLocation['city_label'] ?? $matchedLocation['location_label'] ?? 'Lokasi User'),
                    'source' => 'cities.latlng.matched_city',
                ];
            }

            return [
                'type' => 'user',
                'id' => (int) $user->id,
                'lat' => (float) $user->lat,
                'lng' => (float) $user->lng,
                'label' => $this->resolveStoredCoordinateLabel($cityLocation),
                'source' => 'users.latlng',
            ];
        }

        if ($cityLocation !== null && $cityLocation['lat'] !== null && $cityLocation['lng'] !== null) {
            return $cityLocation;
        }

        return $this->fallback();
    }

    public function hasActiveLocation(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $hasStoredCoordinates = $this->hasStoredCoordinates($user);
        $hasStoredRegion = $this->hasSyncedRegion($user);

        return $hasStoredCoordinates || $hasStoredRegion;
    }

    public function hasStoredCoordinates(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->lat !== null && $user->lng !== null;
    }

    public function hasSyncedRegion(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return (int) ($user->province_id ?? 0) > 0
            && (int) ($user->city_id ?? 0) > 0
            && (int) ($user->district_id ?? 0) > 0;
    }

    public function hasSyncedRegionCoordinates(?User $user): bool
    {
        if (! $user || ! $this->hasSyncedRegion($user)) {
            return false;
        }

        $cityLocation = $this->resolveCityLocation($user->city_id);

        return $cityLocation !== null
            && $cityLocation['lat'] !== null
            && $cityLocation['lng'] !== null;
    }

    public function fallback(): array
    {
        $firstCityWithCoordinate = City::query()
            ->select('id', 'name', 'type', 'lat', 'lng')
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->orderBy('id')
            ->first();

        if ($firstCityWithCoordinate) {
            return [
                'type' => 'city',
                'id' => (int) $firstCityWithCoordinate->id,
                'lat' => (float) $firstCityWithCoordinate->lat,
                'lng' => (float) $firstCityWithCoordinate->lng,
                'label' => trim(($firstCityWithCoordinate->type ? $firstCityWithCoordinate->type . ' ' : '') . $firstCityWithCoordinate->name),
                'source' => 'cities.first_available',
            ];
        }

        return [
            'type' => 'custom',
            'id' => 0,
            'lat' => (float) config('weather.fallback.lat', 0),
            'lng' => (float) config('weather.fallback.lng', 0),
            'label' => (string) config('weather.fallback.label', 'Lokasi Default'),
            'source' => 'config.weather.fallback',
        ];
    }

    private function resolveCityLabel(?int $cityId): ?string
    {
        $cityLocation = $this->resolveCityLocation($cityId);

        return $cityLocation['label'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveCityLocation(?int $cityId): ?array
    {
        if (! $cityId) {
            return null;
        }

        $city = City::select('id', 'name', 'type', 'lat', 'lng')->find($cityId);
        if (! $city) {
            return null;
        }

        $label = trim(($city->type ? $city->type . ' ' : '') . $city->name);

        return [
            'type' => 'city',
            'id' => (int) $city->id,
            'lat' => $city->lat !== null ? (float) $city->lat : null,
            'lng' => $city->lng !== null ? (float) $city->lng : null,
            'label' => $label,
            'source' => $city->lat !== null && $city->lng !== null ? 'cities.latlng' : 'cities.label_only',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $cityLocation
     */
    private function resolveStoredCoordinateLabel(?array $cityLocation): string
    {
        if ($cityLocation === null) {
            return 'Koordinat perangkat tersimpan';
        }

        if ($cityLocation['lat'] !== null && $cityLocation['lng'] !== null) {
            return (string) ($cityLocation['label'] ?? 'Koordinat perangkat tersimpan');
        }

        $cityLabel = trim((string) ($cityLocation['label'] ?? ''));

        return $cityLabel !== ''
            ? $cityLabel . ' (koordinat kota belum lengkap)'
            : 'Koordinat perangkat tersimpan';
    }
}
