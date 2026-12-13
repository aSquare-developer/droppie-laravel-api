<?php

namespace App\Http\Resources;

use App\Models\SupportThread;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The user's view of a support thread. Fields are listed one by one on purpose: never the
 * model's toArray(), so no column added later can leak to the client.
 *
 * @mixin SupportThread
 */
class SupportThreadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'can_reply' => ! $this->isClosed(),
            'has_new_reply' => (bool) ($this->getAttributes()['has_new_reply'] ?? $this->hasNewReplyForUser()),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'messages' => SupportMessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}
