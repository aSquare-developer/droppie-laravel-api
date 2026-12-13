@extends('layouts.workspace')

@section('title', 'Support - Droppie')

@section('content')
    <section class="panel-section support-thread">
        <div class="section-title">
            <div>
                <h2>{{ $thread->subject }}</h2>
                <p><span @class(['status-pill', 'status-'.$thread->status->value])>{{ $thread->status->label() }}</span></p>
            </div>
            <a class="ghost-action" href="{{ route('support') }}">All conversations</a>
        </div>

        {{-- Staff messages are always signed "Droppie support": who replied stays inside the staff section. --}}
        <ol class="support-messages">
            @foreach ($thread->messages as $message)
                <li @class(['support-message', 'from-staff' => $message->from_staff])>
                    <div class="support-message-meta">
                        <strong>{{ $message->from_staff ? \App\Models\SupportThread::SUPPORT_SIGNATURE : 'You' }}</strong>
                        <time datetime="{{ $message->created_at?->toIso8601String() }}">{{ $message->created_at?->timezone('Europe/Tallinn')->format('d.m.Y H:i') }}</time>
                    </div>
                    <div class="support-message-body">{{ $message->body }}</div>
                </li>
            @endforeach
        </ol>

        @if ($thread->isClosed())
            <p class="admin-note">This conversation is closed. <a class="text-action" href="{{ route('support') }}">Start a new one</a> if you need more help.</p>
        @else
            <form method="POST" action="{{ route('support.messages.store', $thread) }}" class="compact-form">
                @csrf
                <label>
                    <span>Your message</span>
                    <textarea name="body" rows="5" maxlength="{{ \App\Models\SupportThread::BODY_MAX }}" required>{{ old('body') }}</textarea>
                </label>
                <button type="submit" class="secondary-action">Send</button>
            </form>
        @endif
    </section>
@endsection
