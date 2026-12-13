<?php

use App\Models\SupportThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

/*
 * Staff identities must never reach users: not in pages, not in the API, not in emails (body or
 * headers). The staff below have names and emails that are easy to search for.
 */

function recognizableStaff(): array
{
    return [
        User::factory()->admin()->withProfile(['first_name' => 'Adalbert', 'last_name' => 'Staffmann'])
            ->create(['email' => 'adalbert.staff@example.com']),
        User::factory()->moderator()->withProfile(['first_name' => 'Morgana', 'last_name' => 'Modwell'])
            ->create(['email' => 'morgana.mod@example.com']),
    ];
}

/**
 * @return array<int, string>
 */
function staffTraces(User ...$staff): array
{
    $traces = [];

    foreach ($staff as $member) {
        array_push($traces, $member->email, $member->profile->first_name, $member->profile->last_name);
    }

    return $traces;
}

it('never shows staff identities to the user on the web or in the API', function () {
    [$admin, $moderator] = recognizableStaff();
    $user = User::factory()->withProfile(['first_name' => 'Mari'])->create(['email' => 'mari@example.com']);

    $this->actingAs($user)->post(route('support.store'), ['subject' => 'Help', 'body' => 'My question']);
    $thread = SupportThread::sole();

    $this->actingAs($admin)->post(route('admin.messages.reply', $thread), ['body' => 'Answer from admin']);
    $this->actingAs($moderator)->post(route('admin.messages.reply', $thread), ['body' => 'Answer from moderator']);

    $page = $this->actingAs($user)->get(route('support.show', $thread))
        ->assertOk()
        ->assertSee('Answer from admin')
        ->assertSee('Answer from moderator')
        ->assertSee('Droppie support');

    foreach (staffTraces($admin, $moderator) as $trace) {
        $page->assertDontSee($trace);
    }

    $json = $this->actingAs($user)->getJson("/api/support/threads/{$thread->id}")
        ->assertOk()
        ->assertJsonPath('data.messages.1.author', 'Droppie support')
        ->assertJsonPath('data.messages.1.from_support', true)
        ->assertJsonPath('data.messages.2.author', 'Droppie support');

    // An explicit whitelist: exactly these fields, nothing about the sender.
    expect(array_keys($json->json('data.messages.1')))->toBe(['id', 'from_support', 'author', 'body', 'created_at'])
        ->and(array_keys($json->json('data')))->toBe(['id', 'subject', 'status', 'status_label', 'can_reply', 'has_new_reply', 'last_message_at', 'created_at', 'messages']);

    $raw = $json->getContent();
    expect($raw)->not->toContain('sender')
        ->and($raw)->not->toContain('"user_id"')
        ->and($raw)->not->toContain('"role"');

    foreach (staffTraces($admin, $moderator) as $trace) {
        expect($raw)->not->toContain($trace);
    }

    $list = $this->actingAs($user)->getJson('/api/support/threads')->assertOk()->getContent();
    foreach (staffTraces($admin, $moderator) as $trace) {
        expect($list)->not->toContain($trace);
    }
});

it('keeps staff identities and message text out of the email to the user, body and headers', function () {
    [$admin] = recognizableStaff();
    $user = User::factory()->create(['email' => 'mari@example.com']);
    $this->actingAs($user)->post(route('support.store'), ['subject' => 'Help with reports', 'body' => 'Question text']);
    $thread = SupportThread::sole();

    // No Mail::fake(): the queue is sync and the mailer is "array", so this is the real message.
    Mail::mailer('array')->getSymfonyTransport()->flush();
    $this->actingAs($admin)->post(route('admin.messages.reply', $thread), ['body' => 'Secret reply text']);

    $sent = collect(Mail::mailer('array')->getSymfonyTransport()->messages())
        ->filter(fn ($message) => collect($message->getEnvelope()->getRecipients())->contains(fn ($address) => $address->getAddress() === 'mari@example.com'));

    expect($sent)->toHaveCount(1);
    $raw = $sent->first()->toString();

    expect($raw)->toContain('You have a new reply from Droppie support')
        ->and($raw)->toContain('Help with reports')
        ->and($raw)->toContain(route('support.show', $thread))
        ->and($raw)->not->toContain('Secret reply text')
        ->and($raw)->not->toContain('Question text')
        ->and($raw)->not->toContain('Reply-To')
        ->and($raw)->toContain('From: '.config('mail.from.name').' <'.config('mail.from.address').'>');

    foreach (staffTraces($admin) as $trace) {
        expect($raw)->not->toContain($trace);
    }
});
