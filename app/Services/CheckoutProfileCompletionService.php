<?php

namespace App\Services;

use App\Models\User;

class CheckoutProfileCompletionService
{
    private const FIELD_PHONE = 'phone_number';

    private const FIELD_PROVINCE = 'province_id';

    private const FIELD_CITY = 'city_id';

    /**
     * Google login is allowed to create an incomplete consumer profile, but
     * checkout still needs a contact number and shipping region.
     *
     * @return array<int, string>
     */
    public function missingFields(?User $user): array
    {
        if (! $user || ! $this->isGoogleConsumer($user)) {
            return [];
        }

        $missing = [];

        if (trim((string) ($user->phone_number ?? '')) === '') {
            $missing[] = self::FIELD_PHONE;
        }

        if ((int) ($user->province_id ?? 0) <= 0) {
            $missing[] = self::FIELD_PROVINCE;
        }

        if ((int) ($user->city_id ?? 0) <= 0) {
            $missing[] = self::FIELD_CITY;
        }

        return $missing;
    }

    public function requiresCompletion(?User $user): bool
    {
        return $this->missingFields($user) !== [];
    }

    public function completionMessage(?User $user): string
    {
        $missing = $this->missingFields($user);

        if ($missing === []) {
            return '';
        }

        $needsPhone = in_array(self::FIELD_PHONE, $missing, true);
        $needsLocation = in_array(self::FIELD_PROVINCE, $missing, true)
            || in_array(self::FIELD_CITY, $missing, true);

        if ($needsPhone && $needsLocation) {
            return 'Lengkapi nomor HP, provinsi, dan kota terlebih dahulu sebelum checkout.';
        }

        if ($needsPhone) {
            return 'Lengkapi nomor HP terlebih dahulu sebelum checkout.';
        }

        return 'Lengkapi provinsi dan kota terlebih dahulu sebelum checkout.';
    }

    public function completionRoute(?User $user): string
    {
        return 'profile.edit';
    }

    private function isGoogleConsumer(User $user): bool
    {
        return $user->isConsumer() && trim((string) ($user->google_id ?? '')) !== '';
    }
}
