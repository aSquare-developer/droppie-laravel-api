You have a new reply from Droppie support.

Subject: {{ $subjectLine }}
@if ($newMessages > 1)
{{ $newMessages }} new replies since the previous email.
@endif

Read it in {{ config('app.name') }}: {{ $url }}

For your privacy the reply itself is not included in this email. Please do not reply to this email; answer in {{ config('app.name') }} instead.
