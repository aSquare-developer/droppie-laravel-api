@extends('layouts.workspace')

@section('title', 'Messages - Droppie')

@section('content')
    @php
        $nameOf = function ($user, string $fallback): string {
            $name = trim(($user?->profile?->first_name ?? '').' '.($user?->profile?->last_name ?? ''));

            return $name !== '' ? $name : $fallback;
        };
    @endphp

    <section class="panel-section support-thread">
        <div class="section-title">
            <div>
                <h2>{{ $thread->subject }}</h2>
                <p>
                    <span @class(['status-pill', 'status-'.$thread->status->value])>{{ $thread->status->staffLabel() }}</span>
                    From {{ $nameOf($thread->user, 'Unknown user') }} &lt;{{ $thread->user?->email }}&gt;
                </p>
            </div>
            <div class="support-actions">
                @if ($thread->isClosed())
                    <form method="POST" action="{{ route('admin.messages.reopen', $thread) }}">
                        @csrf
                        <button type="submit" class="ghost-action">Reopen</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.messages.close', $thread) }}" data-confirm="Close this conversation? The user can no longer write in it.">
                        @csrf
                        <button type="submit" class="ghost-action">Close</button>
                    </form>
                @endif
                <a class="ghost-action" href="{{ route('admin.messages') }}">All messages</a>
            </div>
        </div>

        <p class="admin-note">The user sees every staff reply signed "{{ \App\Models\SupportThread::SUPPORT_SIGNATURE }}"; staff names are shown only here.</p>

        <ol class="support-messages">
            @foreach ($thread->messages as $message)
                <li @class(['support-message', 'from-staff' => $message->from_staff])>
                    <div class="support-message-meta">
                        <strong>
                            @if ($message->from_staff)
                                {{ $nameOf($message->sender, $message->sender ? $message->sender->email : 'Former staff member') }} (support)
                            @else
                                {{ $nameOf($thread->user, 'User') }}
                            @endif
                        </strong>
                        <time datetime="{{ $message->created_at?->toIso8601String() }}">{{ $message->created_at?->timezone('Europe/Tallinn')->format('d.m.Y H:i') }}</time>
                    </div>
                    <div class="support-message-body">{{ $message->body }}</div>
                </li>
            @endforeach
        </ol>

        @if ($thread->isClosed())
            <p class="admin-note">Closed. Reopen the conversation to reply.</p>
        @else
            <form method="POST" action="{{ route('admin.messages.reply', $thread) }}" class="compact-form">
                @csrf
                <label>
                    <span>Reply</span>
                    <textarea name="body" rows="5" maxlength="{{ \App\Models\SupportThread::BODY_MAX }}" required>{{ old('body') }}</textarea>
                </label>
                <button type="submit" class="secondary-action">Send reply</button>
            </form>
        @endif
    </section>
@endsection
