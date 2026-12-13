<?php

namespace App\Policies;

use App\Models\SupportThread;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Two sides of a support conversation. Users only reach their own threads; staff (moderators
 * and admins, the "moderate" gate) reach all of them. A thread the user may not see answers 404,
 * like other users' routes, so thread ids reveal nothing.
 */
class SupportThreadPolicy
{
    public const CLOSED_MESSAGE = 'This conversation is closed. Start a new one if you need more help.';

    public function view(User $user, SupportThread $thread): Response
    {
        return $this->ownsThread($user, $thread) ? Response::allow() : Response::denyAsNotFound();
    }

    public function reply(User $user, SupportThread $thread): Response
    {
        if (! $this->ownsThread($user, $thread)) {
            return Response::denyAsNotFound();
        }

        return $thread->isClosed() ? Response::deny(self::CLOSED_MESSAGE) : Response::allow();
    }

    public function staffView(User $user, SupportThread $thread): Response
    {
        return $user->can('moderate') ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Staff reopen a closed thread before replying, so a reply never lands in a thread the
     * user can no longer answer.
     */
    public function staffReply(User $user, SupportThread $thread): Response
    {
        if (! $user->can('moderate')) {
            return Response::denyAsNotFound();
        }

        return $thread->isClosed() ? Response::deny('Reopen the conversation before replying.') : Response::allow();
    }

    public function close(User $user, SupportThread $thread): Response
    {
        return $user->can('moderate') ? Response::allow() : Response::denyAsNotFound();
    }

    public function reopen(User $user, SupportThread $thread): Response
    {
        return $user->can('moderate') ? Response::allow() : Response::denyAsNotFound();
    }

    private function ownsThread(User $user, SupportThread $thread): bool
    {
        return $user->id === $thread->user_id;
    }
}
