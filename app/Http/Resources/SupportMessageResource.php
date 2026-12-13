<?php

namespace App\Http\Resources;

use App\Models\SupportMessage;
use App\Models\SupportThread;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A message as the user sees it. Staff messages carry only the fixed "Droppie support"
 * signature: never sender_user_id or anything else about the staff member.
 *
 * @mixin SupportMessage
 */
class SupportMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'from_support' => $this->from_staff,
            'author' => $this->from_staff ? SupportThread::SUPPORT_SIGNATURE : 'You',
            'body' => $this->body,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
