{{ $authorName }} {{ $isNewThread ? 'asked a new support question' : 'wrote in a support conversation' }} on {{ config('app.name') }}.

Subject: {{ $subjectLine }}
@if ($newMessages > 1)
{{ $newMessages }} new messages since the previous email.
@endif

Read and reply: {{ $url }}

The message text is not included in emails. Further messages in this conversation are emailed at most every {{ \App\Services\SupportNotifier::THROTTLE_MINUTES }} minutes.
