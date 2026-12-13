<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Mail\SupportMessageForStaff;
use App\Mail\SupportReplyForUser;
use App\Models\SupportMessage;
use App\Models\SupportThread;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails about support messages. The emails never contain message text or anything about the
 * staff member who replied: they only say that something new is waiting and link to it.
 *
 * At most one email per recipient and thread is sent every THROTTLE_MINUTES; the next email
 * says how many messages arrived in between. Emails are queued, and any failure here is only
 * logged, so the message itself is always saved and the user never sees a mail error.
 */
class SupportNotifier
{
    public const THROTTLE_MINUTES = 15;

    public function userWrote(SupportThread $thread, SupportMessage $message, bool $isNewThread): void
    {
        $this->safely($thread, function () use ($thread, $message, $isNewThread): void {
            $authorName = $this->displayName($thread->user);

            // Never email the author about their own message (staff can have their own threads).
            $recipients = User::query()
                ->whereIn('role', [UserRole::Admin->value, UserRole::Moderator->value])
                ->whereKeyNot($message->sender_user_id ?? 0)
                ->get(['id', 'email']);

            foreach ($recipients as $recipient) {
                $count = $this->throttle($recipient, $thread);

                if ($count === null) {
                    continue;
                }

                Mail::to($recipient->email)->queue(new SupportMessageForStaff(
                    threadId: $thread->id,
                    subjectLine: $thread->subject,
                    authorName: $authorName,
                    isNewThread: $isNewThread,
                    newMessages: $count,
                ));
            }
        });
    }

    public function staffReplied(SupportThread $thread, SupportMessage $message): void
    {
        $this->safely($thread, function () use ($thread, $message): void {
            $user = $thread->user;

            if ($user === null || ! $user->hasVerifiedEmail() || $user->id === $message->sender_user_id) {
                return;
            }

            $count = $this->throttle($user, $thread);

            if ($count === null) {
                return;
            }

            Mail::to($user->email)->queue(new SupportReplyForUser(
                threadId: $thread->id,
                subjectLine: $thread->subject,
                newMessages: $count,
            ));
        });
    }

    /**
     * Returns how many messages the next email covers, or null while the recipient was emailed
     * about this thread less than THROTTLE_MINUTES ago (Cache::add only succeeds once per window).
     */
    private function throttle(User $recipient, SupportThread $thread): ?int
    {
        $key = 'support-mail:'.$recipient->id.':'.$thread->id;

        if (! Cache::add($key, true, now()->addMinutes(self::THROTTLE_MINUTES))) {
            // Some cache stores only increment existing keys, so create the counter first.
            Cache::add($key.':skipped', 0, now()->addDay());
            Cache::increment($key.':skipped');

            return null;
        }

        return 1 + (int) Cache::pull($key.':skipped', 0);
    }

    private function displayName(?User $user): string
    {
        $profile = $user?->profile;
        $name = trim(($profile?->first_name ?? '').' '.($profile?->last_name ?? ''));

        return $name !== '' ? $name : 'A Droppie user';
    }

    private function safely(SupportThread $thread, Closure $send): void
    {
        try {
            $send();
        } catch (Throwable $exception) {
            // No subject or message text in the log: only which thread and what kind of failure.
            Log::error('Could not queue a support email.', [
                'thread_id' => $thread->id,
                'exception' => $exception::class,
            ]);
        }
    }
}
