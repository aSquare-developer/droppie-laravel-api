<?php

namespace App\Services;

use App\Enums\SupportThreadStatus;
use App\Models\SupportMessage;
use App\Models\SupportThread;
use App\Models\User;
use App\Policies\SupportThreadPolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Support conversations between users and staff. Every change that adds a message also moves
 * the thread's status and last_message_at in the same transaction, with the thread row locked,
 * so two staff members replying at once both get their message saved in order.
 */
class SupportService
{
    public const PER_PAGE = 25;

    public function __construct(private SupportNotifier $notifier) {}

    public function createThread(User $user, string $subject, string $body): SupportThread
    {
        [$thread, $message] = DB::transaction(function () use ($user, $subject, $body): array {
            // Serializes concurrent "new conversation" requests of one user, so the limit holds.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $open = $user->supportThreads()->where('status', '!=', SupportThreadStatus::Closed->value)->count();

            if ($open >= SupportThread::MAX_OPEN_PER_USER) {
                throw ValidationException::withMessages([
                    'subject' => 'You already have '.SupportThread::MAX_OPEN_PER_USER.' open conversations. Wait for an answer or continue one of them.',
                ]);
            }

            $now = now();
            $thread = $user->supportThreads()->create([
                'subject' => $subject,
                'status' => SupportThreadStatus::Open,
                'last_message_at' => $now,
                // The author has read their own message.
                'user_last_read_at' => $now,
            ]);

            $message = $thread->messages()->create([
                'body' => $body,
                'from_staff' => false,
                'sender_user_id' => $user->id,
            ]);

            return [$thread, $message];
        });

        $this->notifier->userWrote($thread, $message, isNewThread: true);

        return $thread;
    }

    public function addUserMessage(SupportThread $thread, User $user, string $body): SupportMessage
    {
        [$thread, $message] = DB::transaction(function () use ($thread, $user, $body): array {
            $thread = $this->lock($thread);

            // Checked again under the lock: staff may have closed the thread after the policy check.
            if ($thread->isClosed()) {
                throw ValidationException::withMessages(['body' => SupportThreadPolicy::CLOSED_MESSAGE]);
            }

            $message = $thread->messages()->create([
                'body' => $body,
                'from_staff' => false,
                'sender_user_id' => $user->id,
            ]);

            $thread->update([
                'status' => SupportThreadStatus::Open,
                'last_message_at' => $message->created_at,
                'user_last_read_at' => $message->created_at,
            ]);

            return [$thread, $message];
        });

        $this->notifier->userWrote($thread, $message, isNewThread: false);

        return $message;
    }

    public function addStaffReply(SupportThread $thread, User $staff, string $body): SupportMessage
    {
        [$thread, $message] = DB::transaction(function () use ($thread, $staff, $body): array {
            $thread = $this->lock($thread);

            if ($thread->isClosed()) {
                throw ValidationException::withMessages(['body' => 'Reopen the conversation before replying.']);
            }

            $message = $thread->messages()->create([
                'body' => $body,
                'from_staff' => true,
                'sender_user_id' => $staff->id,
            ]);

            $thread->update([
                'status' => SupportThreadStatus::Answered,
                'last_message_at' => $message->created_at,
                'staff_last_read_at' => $message->created_at,
            ]);

            return [$thread, $message];
        });

        $this->notifier->staffReplied($thread, $message);

        return $message;
    }

    public function close(SupportThread $thread): void
    {
        DB::transaction(fn () => $this->lock($thread)->update(['status' => SupportThreadStatus::Closed]));
    }

    /**
     * A reopened thread waits for support again unless support had the last word.
     */
    public function reopen(SupportThread $thread): void
    {
        DB::transaction(function () use ($thread): void {
            $thread = $this->lock($thread);

            if (! $thread->isClosed()) {
                return;
            }

            $lastFromStaff = (bool) $thread->messages()->latest('id')->value('from_staff');

            $thread->update([
                'status' => $lastFromStaff ? SupportThreadStatus::Answered : SupportThreadStatus::Open,
            ]);
        });
    }

    public function markReadByUser(SupportThread $thread): void
    {
        // A plain update: reading must not touch updated_at or race with a new message's status.
        SupportThread::query()->whereKey($thread->id)->toBase()->update(['user_last_read_at' => now()]);
    }

    public function markReadByStaff(SupportThread $thread): void
    {
        SupportThread::query()->whereKey($thread->id)->toBase()->update(['staff_last_read_at' => now()]);
    }

    /**
     * @return LengthAwarePaginator<int, SupportThread>
     */
    public function threadsForUser(User $user): LengthAwarePaginator
    {
        return $this->withLastMessageTimes($user->supportThreads()->getQuery())
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * @return LengthAwarePaginator<int, SupportThread>
     */
    public function threadsForStaff(?SupportThreadStatus $status): LengthAwarePaginator
    {
        return $this->withLastMessageTimes(SupportThread::query())
            ->with('user:id,email', 'user.profile:id,user_id,first_name,last_name')
            ->withCount('messages')
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status->value))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Threads waiting for a staff reply, shown next to "Messages" in the menu.
     */
    public function awaitingReplyCount(): int
    {
        return SupportThread::query()->where('status', SupportThreadStatus::Open->value)->count();
    }

    /**
     * The unread markers compare these with user_last_read_at and staff_last_read_at.
     *
     * @param  Builder<SupportThread>  $query
     * @return Builder<SupportThread>
     */
    private function withLastMessageTimes(Builder $query): Builder
    {
        return $query
            ->withMax(['messages as last_staff_message_at' => fn (Builder $messages) => $messages->where('from_staff', true)], 'created_at')
            ->withMax(['messages as last_user_message_at' => fn (Builder $messages) => $messages->where('from_staff', false)], 'created_at');
    }

    private function lock(SupportThread $thread): SupportThread
    {
        return SupportThread::query()->whereKey($thread->id)->lockForUpdate()->firstOrFail();
    }
}
