<?php

namespace App\Http\Resources;

use App\Models\Material;
use App\Services\PrivateFileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Material
 */
class MaterialResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $currentUserId = $request->user()?->id;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'title' => $this->title,
            'description' => $this->description,
            'subject' => $this->subject,
            'file_path' => $this->file_path,
            'file_url' => $this->file_path
                ? app(PrivateFileService::class)->temporaryUrl($this->file_path)
                : null,
            'file_type' => $this->file_type,
            'file_size' => $this->file_size,
            'is_owner' => $currentUserId !== null
                && (int) $this->user_id === (int) $currentUserId,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            'user' => UserResource::make(
                $this->whenLoaded('user')
            ),
        ];
    }
}
