<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NotificationVisibility
{
    public static function pruneExpiredAdminWeatherNotifications(?User $user): int
    {
        if (! $user || ! Schema::hasTable('notifications')) {
            return 0;
        }

        $rows = $user->notifications()
            ->where('type', AdminWeatherNoticeNotification::class)
            ->get(['id', 'type', 'data']);

        $expiredIds = self::filterVisible($rows)
            ->pluck('id')
            ->all();

        $allIds = $rows->pluck('id')->map(fn ($id) => (string) $id)->all();
        $expiredIds = array_values(array_diff($allIds, $expiredIds));

        if ($expiredIds === []) {
            return 0;
        }

        return (int) DB::table('notifications')
            ->whereIn('id', $expiredIds)
            ->delete();
    }

    /**
     * @param  iterable<int, mixed>  $notifications
     * @return Collection<int, mixed>
     */
    public static function filterVisible(iterable $notifications): Collection
    {
        return collect($notifications)
            ->reject(fn ($notification) => self::isExpiredAdminWeatherNotification($notification))
            ->values();
    }

    /**
     * @param  mixed  $notification
     */
    public static function isExpiredAdminWeatherNotification(mixed $notification): bool
    {
        $type = strtolower(trim((string) data_get($notification, 'type', '')));
        if ($type !== strtolower(AdminWeatherNoticeNotification::class)) {
            return false;
        }

        $validUntilRaw = trim((string) data_get($notification, 'data.valid_until', ''));
        if ($validUntilRaw === '') {
            return false;
        }

        try {
            return Carbon::parse($validUntilRaw)->isPast();
        } catch (\Throwable) {
            return false;
        }
    }
}
