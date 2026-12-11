<?php

namespace App\Http\Resources;

use App\Models\GroupMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin GroupMember
 */
class GroupMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->relationLoaded('user')
            ? $this->user
            : null;

        $profile = $user && $user->relationLoaded('profile')
            ? $user->profile
            : null;

        $avatar = $profile?->avatar_url;

        $avatarUrl = null;

        if ($avatar) {
            if (
                str_starts_with($avatar, 'http://') ||
                str_starts_with($avatar, 'https://')
            ) {
                $avatarUrl = $avatar;
            } else {
                $avatarUrl = url(
                    Storage::disk('public')->url($avatar)
                );
            }
        }

        return [
            'id' => $this->id,
            'study_group_id' => $this->study_group_id,
            'user_id' => $this->user_id,
            'role' => $this->role,
            'status' => $this->status,

            'joined_at' => $this->joined_at
                ?->toIso8601String(),

            'user' => $this->whenLoaded('user', fn () => $this->user !== null
                ? [
                    'id' => $this->user->id,
                    'name' => $this->user->name,

                    'profile' => [
                        'avatar_url' => $avatarUrl,
                    ],
                ]
                : null),
        ];
    }
}
