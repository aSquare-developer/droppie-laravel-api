<?php

namespace App\Models;

use App\Enums\SupportThreadStatus;
use Database\Factories\SupportThreadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['subject', 'status', 'last_message_at', 'user_last_read_at', 'staff_last_read_at'])]
class SupportThread extends Model
{
    /** @use HasFactory<SupportThreadFactory> */
    use HasFactory;

    /** Open threads (open or answered) a user may have at once. */
    public const MAX_OPEN_PER_USER = 5;

    public const SUBJECT_MAX = 120;

    public const BODY_MAX = 5000;

    /** Fixed signature of every staff message the user sees; staff identities never leave the staff section. */
    public const SUPPORT_SIGNATURE = 'Droppie support';

    protected $attributes = [
        'status' => 'open',
    ];

    protected function casts(): array
    {
        return [
            'status' => SupportThreadStatus::class,
            'last_message_at' => 'datetime',
            'user_last_read_at' => 'datetime',
            'staff_last_read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'thread_id');
    }

    public function isClosed(): bool
    {
        return $this->status === SupportThreadStatus::Closed;
    }

    /**
     * Support replied after the user last opened the thread. Lists load the time of the last
     * staff message with the threads; a single thread falls back to one query.
     */
    public function hasNewReplyForUser(): bool
    {
        $lastStaffMessageAt = $this->lastMessageAt('last_staff_message_at', true);

        return $lastStaffMessageAt !== null
            && ($this->user_last_read_at === null || $this->asDateTime($lastStaffMessageAt)->gt($this->user_last_read_at));
    }

    /**
     * The user wrote after staff last opened the thread.
     */
    public function hasUnreadForStaff(): bool
    {
        $lastUserMessageAt = $this->lastMessageAt('last_user_message_at', false);

        return $lastUserMessageAt !== null
            && ($this->staff_last_read_at === null || $this->asDateTime($lastUserMessageAt)->gt($this->staff_last_read_at));
    }

    /**
     * The aggregate loaded by SupportService::withLastMessageTimes(), or one query without it.
     */
    private function lastMessageAt(string $aggregate, bool $fromStaff): mixed
    {
        return array_key_exists($aggregate, $this->getAttributes())
            ? $this->getAttributes()[$aggregate]
            : $this->messages()->where('from_staff', $fromStaff)->max('created_at');
    }
}
