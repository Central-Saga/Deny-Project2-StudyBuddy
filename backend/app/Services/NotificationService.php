<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    /**
     * @return array{notifications: Collection<int, array<string, mixed>>, unread_count: int}
     */
    public function listForUser(User $user): array
    {
        $baseQuery = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id);

        $unreadCount = (clone $baseQuery)
            ->whereNull('read_at')
            ->count();

        $rows = (clone $baseQuery)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $data = $rows->map(function ($notification) {
            $payload = json_decode($notification->data, true);

            return [
                'id' => $notification->id,
                'type' => $notification->type,
                'data' => is_array($payload)
                    ? $payload
                    : ['message' => (string) $notification->data],
                'read_at' => $notification->read_at,
                'created_at' => $notification->created_at,
            ];
        })->values();

        return [
            'notifications' => $data,
            'unread_count' => $unreadCount,
        ];
    }

    public function markRead(User $user, string $notificationId): bool
    {
        $updated = DB::transaction(fn () => DB::table('notifications')
            ->where('id', $notificationId)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->update([
                'read_at' => now(),
                'updated_at' => now(),
            ]));

        return $updated > 0;
    }

    public function markAllRead(User $user): void
    {
        DB::transaction(fn () => DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'updated_at' => now(),
            ]));
    }
}
