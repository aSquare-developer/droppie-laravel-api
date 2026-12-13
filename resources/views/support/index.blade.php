@extends('layouts.workspace')

@section('title', 'Support - Droppie')

@section('content')
    <section class="workspace">
        <aside class="control-panel">
            <section class="panel-section">
                <div class="section-title">
                    <div>
                        <h2>Ask a question</h2>
                        <p>Support answers here, and you get an email when they do.</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('support.store') }}" class="compact-form">
                    @csrf
                    <label>
                        <span>Subject</span>
                        <input name="subject" type="text" value="{{ old('subject') }}" maxlength="{{ \App\Models\SupportThread::SUBJECT_MAX }}" required>
                    </label>
                    <label>
                        <span>Message</span>
                        <textarea name="body" rows="6" maxlength="{{ \App\Models\SupportThread::BODY_MAX }}" required>{{ old('body') }}</textarea>
                    </label>
                    <p class="field-hint">Plain text, up to {{ number_format(\App\Models\SupportThread::BODY_MAX, 0, '.', ' ') }} characters. You can have up to {{ $maxOpen }} open conversations.</p>
                    <button type="submit" class="secondary-action">Send question</button>
                </form>
            </section>
        </aside>

        <section class="routes-panel">
            <div class="section-title list-title">
                <div>
                    <h2>Your conversations</h2>
                    <p>{{ $threads->total() }} {{ \Illuminate\Support\Str::plural('conversation', $threads->total()) }}</p>
                </div>
            </div>

            @if ($threads->isEmpty())
                <div class="empty-state">
                    <h3>No conversations yet</h3>
                    <p>Questions you send to support appear here.</p>
                </div>
            @else
                <ul class="support-list">
                    @foreach ($threads as $thread)
                        <li>
                            <a class="support-row" href="{{ route('support.show', $thread) }}">
                                <span class="support-row-subject">
                                    {{ $thread->subject }}
                                    @if ($thread->hasNewReplyForUser())
                                        <span class="new-pill">new reply</span>
                                    @endif
                                </span>
                                <span class="support-row-meta">
                                    <span @class(['status-pill', 'status-'.$thread->status->value])>{{ $thread->status->label() }}</span>
                                    <time datetime="{{ $thread->last_message_at?->toIso8601String() }}">{{ $thread->last_message_at?->diffForHumans() }}</time>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @include('support.pagination', ['paginator' => $threads])
            @endif
        </section>
    </section>
@endsection
