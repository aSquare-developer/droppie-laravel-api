<?php

use App\Enums\SupportThreadStatus;
use App\Models\SupportThread;
use App\Models\User;
use App\Services\AdminMetricsService;
use App\Support\SentryScrubber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

it('allows at most five open conversations per user', function () {
    $user = User::factory()->create();
    SupportThread::factory()->count(SupportThread::MAX_OPEN_PER_USER - 1)->for($user)->create();
    SupportThread::factory()->for($user)->status(SupportThreadStatus::Answered)->create();
    // Closed threads do not count.
    SupportThread::factory()->count(3)->for($user)->status(SupportThreadStatus::Closed)->create();

    $this->actingAs($user)->post(route('support.store'), ['subject' => 'Sixth', 'body' => 'Too many'])
        ->assertSessionHasErrors(['subject' => 'You already have 5 open conversations. Wait for an answer or continue one of them.']);
    $this->actingAs($user)->postJson('/api/support/threads', ['subject' => 'Sixth', 'body' => 'Too many'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('subject');

    expect(SupportThread::count())->toBe(8);

    SupportThread::query()->where('status', 'open')->first()->update(['status' => SupportThreadStatus::Closed]);

    $this->actingAs($user)->post(route('support.store'), ['subject' => 'Now fine', 'body' => 'Room again'])
        ->assertSessionHasNoErrors();
});

it('limits new conversations to three an hour per user', function () {
    $user = User::factory()->create();

    foreach (range(1, 3) as $i) {
        $this->actingAs($user)->postJson('/api/support/threads', ['subject' => "Q{$i}", 'body' => 'Text'])->assertCreated();
    }

    $this->actingAs($user)->postJson('/api/support/threads', ['subject' => 'Q4', 'body' => 'Text'])->assertTooManyRequests();

    // Another user has their own budget.
    $this->actingAs(User::factory()->create())->postJson('/api/support/threads', ['subject' => 'Q', 'body' => 'Text'])->assertCreated();

    $this->travel(61)->minutes();
    $this->actingAs($user)->postJson('/api/support/threads', ['subject' => 'Q4', 'body' => 'Text'])->assertCreated();
});

it('limits messages to ten an hour per user', function () {
    $user = User::factory()->create();
    $thread = SupportThread::factory()->for($user)->create();

    foreach (range(1, 10) as $i) {
        $this->actingAs($user)->post(route('support.messages.store', $thread), ['body' => "Message {$i}"])->assertRedirect();
    }

    $this->actingAs($user)->post(route('support.messages.store', $thread), ['body' => 'Eleventh'])->assertTooManyRequests();

    expect($thread->messages()->count())->toBe(10);

    // Staff replies are not limited.
    $staff = User::factory()->admin()->create();
    foreach (range(1, 11) as $i) {
        $this->actingAs($staff)->post(route('admin.messages.reply', $thread), ['body' => "Reply {$i}"])->assertRedirect();
    }
});

it('shows open conversations and the oldest one awaiting a reply on the admin page', function () {
    $this->travelTo('2026-12-13 12:00:00');
    $user = User::factory()->create();
    SupportThread::factory()->for($user)->create(['last_message_at' => now()->subDays(3)->subHours(5)]);
    SupportThread::factory()->for($user)->create(['last_message_at' => now()->subHour()]);
    SupportThread::factory()->for($user)->status(SupportThreadStatus::Answered)->create(['last_message_at' => now()->subDays(10)]);
    SupportThread::factory()->for($user)->status(SupportThreadStatus::Closed)->create(['last_message_at' => now()->subDays(20)]);

    expect(app(AdminMetricsService::class)->compute()['support'])->toBe([
        'open' => 3,
        'awaiting_reply' => 2,
        'oldest_waiting_days' => 3,
    ]);

    Cache::flush();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin'))
        ->assertOk()
        ->assertSee('Open conversations')
        ->assertSee('Oldest awaiting reply')
        ->assertSee('3 days');
});

it('reports no waiting age when nothing awaits a reply', function () {
    SupportThread::factory()->status(SupportThreadStatus::Answered)->create();

    expect(app(AdminMetricsService::class)->compute()['support'])->toBe([
        'open' => 1,
        'awaiting_reply' => 0,
        'oldest_waiting_days' => null,
    ]);
});

it('does not put support text into Sentry events', function () {
    $scrubbed = SentryScrubber::scrubArray([
        'subject' => 'My private subject',
        'nested' => ['body' => 'My private message'],
    ]);

    expect($scrubbed)->toBe([
        'subject' => '[Filtered]',
        'nested' => ['body' => '[Filtered]'],
    ]);
});
