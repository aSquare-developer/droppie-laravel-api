@extends('layouts.workspace')

@section('title', 'Messages - Droppie')

@section('content')
    @php
        $authorName = function ($user): string {
            $name = trim(($user?->profile?->first_name ?? '').' '.($user?->profile?->last_name ?? ''));

            return $name !== '' ? $name : '—';
        };
    @endphp

    <section class="panel-section">
        <div class="section-title">
            <div>
                <h2>Support messages</h2>
                <p>{{ $threads->total() }} {{ \Illuminate\Support\Str::plural('conversation', $threads->total()) }}. Newest activity first.</p>
            </div>
        </div>

        <nav class="filter-tabs" aria-label="Filter by status">
            <a href="{{ route('admin.messages') }}" @class(['ghost-action', 'is-active' => $status === null]) @if ($status === null) aria-current="page" @endif>All</a>
            @foreach (\App\Enums\SupportThreadStatus::cases() as $option)
                <a href="{{ route('admin.messages', ['status' => $option->value]) }}" @class(['ghost-action', 'is-active' => $status === $option]) @if ($status === $option) aria-current="page" @endif>{{ $option->staffLabel() }}</a>
            @endforeach
        </nav>

        @if ($threads->isEmpty())
            <p class="admin-note">No conversations.</p>
        @else
            <div class="table-wrap">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th scope="col">Subject</th>
                            <th scope="col">From</th>
                            <th scope="col">Status</th>
                            <th scope="col">Last message</th>
                            <th scope="col" class="numeric">Messages</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($threads as $thread)
                            <tr @class(['is-unread' => $thread->hasUnreadForStaff()])>
                                <td data-label="Subject">
                                    <span>
                                        <a class="text-action" href="{{ route('admin.messages.show', $thread) }}">{{ $thread->subject }}</a>
                                        @if ($thread->hasUnreadForStaff())
                                            <span class="new-pill">unread</span>
                                        @endif
                                    </span>
                                </td>
                                <td data-label="From">
                                    <span>{{ $authorName($thread->user) }}<br><span class="muted-small">{{ $thread->user?->email }}</span></span>
                                </td>
                                <td data-label="Status"><span @class(['status-pill', 'status-'.$thread->status->value])>{{ $thread->status->staffLabel() }}</span></td>
                                <td data-label="Last message">
                                    <time datetime="{{ $thread->last_message_at?->toIso8601String() }}" title="{{ $thread->last_message_at?->timezone('Europe/Tallinn')->format('d.m.Y H:i') }}">{{ $thread->last_message_at?->diffForHumans() }}</time>
                                </td>
                                <td data-label="Messages" class="numeric">{{ $thread->messages_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @include('support.pagination', ['paginator' => $threads])
        @endif
    </section>
@endsection
