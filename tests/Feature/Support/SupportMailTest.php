<?php

use App\Enums\SupportThreadStatus;
use App\Mail\SupportMessageForStaff;
use App\Mail\SupportReplyForUser;
use App\Models\SupportThread;
use App\Models\User;
use App\Services\SupportNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.alerts.email' => 'alerts@example.com']);
});

it('emails every admin and moderator about a new question, without the message text', function () {
    Mail::fake();
    $admin = User::factory()->admin()->create(['email' => 'admin@example.com']);
    $moderator = User::factory()->moderator()->create(['email' => 'mod@example.com']);
    $user = User::factory()->withProfile(['first_name' => 'Mari', 'last_name' => 'Maasikas'])->create(['email' => 'mari@example.com']);

    $this->actingAs($user)->post(route('support.store'), ['subject' => 'Odometer is off', 'body' => 'Private details here']);
    $thread = SupportThread::sole();

    Mail::assertQueued(SupportMessageForStaff::class, 2);
    foreach (['admin@example.com', 'mod@example.com'] as $email) {
        Mail::assertQueued(SupportMessageForStaff::class, fn (SupportMessageForStaff $mail) => $mail->hasTo($email));
    }
    // Recipients come from the users table, not from ADMIN_ALERT_EMAIL, and never the author.
    Mail::assertNotQueued(SupportMessageForStaff::class, fn ($mail) => $mail->hasTo('alerts@example.com') || $mail->hasTo('mari@example.com'));

    Mail::assertQueued(SupportMessageForStaff::class, function (SupportMessageForStaff $mail) use ($thread) {
        $mail->assertSeeInText('Mari Maasikas asked a new support question');
        $mail->assertSeeInText('Odometer is off');
        $mail->assertSeeInText(route('admin.messages.show', $thread));
        $mail->assertDontSeeInText('Private details here');

        return $mail->envelope()->subject === '['.config('app.name').'] New support question';
    });
});

it('emails the user about a staff reply, without the reply text', function () {
    Mail::fake();
    $user = User::factory()->create(['email' => 'mari@example.com']);
    $thread = SupportThread::factory()->for($user)->create(['subject' => 'Odometer is off']);

    $this->actingAs(User::factory()->moderator()->create())
        ->post(route('admin.messages.reply', $thread), ['body' => 'Reply details here']);

    Mail::assertQueued(SupportReplyForUser::class, 1);
    Mail::assertQueued(SupportReplyForUser::class, function (SupportReplyForUser $mail) use ($thread) {
        $mail->assertSeeInText('You have a new reply from Droppie support');
        $mail->assertSeeInText('Odometer is off');
        $mail->assertSeeInText(route('support.show', $thread));
        $mail->assertDontSeeInText('Reply details here');

        return $mail->hasTo('mari@example.com') && $mail->replyTo === [];
    });
    Mail::assertNotQueued(SupportMessageForStaff::class);
});

it('does not email a user whose email is not verified', function () {
    Mail::fake();
    $user = User::factory()->unverified()->create();
    $thread = SupportThread::factory()->for($user)->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.messages.reply', $thread), ['body' => 'Answer']);

    Mail::assertNotQueued(SupportReplyForUser::class);
});

it('does not email staff about their own message in their own thread', function () {
    Mail::fake();
    $admin = User::factory()->admin()->create(['email' => 'admin@example.com']);
    $moderator = User::factory()->moderator()->create(['email' => 'mod@example.com']);

    $this->actingAs($admin)->post(route('support.store'), ['subject' => 'Mine', 'body' => 'Own question']);

    Mail::assertQueued(SupportMessageForStaff::class, 1);
    Mail::assertQueued(SupportMessageForStaff::class, fn ($mail) => $mail->hasTo('mod@example.com'));

    // Replying to themselves from the staff section does not email them either.
    $this->actingAs($admin)->post(route('admin.messages.reply', SupportThread::sole()), ['body' => 'Self answer']);
    Mail::assertNotQueued(SupportReplyForUser::class);
});

it('sends at most one email per recipient and thread every 15 minutes and counts what was skipped', function () {
    Mail::fake();
    User::factory()->admin()->create(['email' => 'admin@example.com']);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('support.store'), ['subject' => 'Help', 'body' => 'First']);
    $thread = SupportThread::sole();
    $this->actingAs($user)->post(route('support.messages.store', $thread), ['body' => 'Second']);
    $this->actingAs($user)->post(route('support.messages.store', $thread), ['body' => 'Third']);

    Mail::assertQueued(SupportMessageForStaff::class, 1);

    $this->travel(SupportNotifier::THROTTLE_MINUTES + 1)->minutes();
    $this->actingAs($user)->post(route('support.messages.store', $thread), ['body' => 'Fourth']);

    Mail::assertQueued(SupportMessageForStaff::class, 2);
    Mail::assertQueued(SupportMessageForStaff::class, function (SupportMessageForStaff $mail) {
        if ($mail->newMessages !== 3) {
            return false;
        }

        $mail->assertSeeInText('3 new messages since the previous email.');
        $mail->assertSeeInText('wrote in a support conversation');

        return true;
    });

    // The window is per thread: another thread emails right away.
    $this->actingAs($user)->post(route('support.store'), ['subject' => 'Other', 'body' => 'Other question']);
    Mail::assertQueued(SupportMessageForStaff::class, 3);
});

it('saves the message and shows no error when the mail cannot be queued', function () {
    User::factory()->admin()->create();
    $user = User::factory()->create();
    Log::spy();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP is down'));

    $this->actingAs($user)
        ->post(route('support.store'), ['subject' => 'Help', 'body' => 'Still saved'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $thread = SupportThread::sole();
    expect($thread->messages()->sole()->body)->toBe('Still saved');

    $this->actingAs($user)->postJson("/api/support/threads/{$thread->id}/messages", ['body' => 'Also saved'])->assertCreated();

    $this->actingAs(User::factory()->moderator()->create())
        ->post(route('admin.messages.reply', $thread), ['body' => 'Saved reply'])
        ->assertSessionHasNoErrors();

    expect($thread->messages()->count())->toBe(3)
        ->and($thread->fresh()->status)->toBe(SupportThreadStatus::Answered);

    // Logged without any text from the conversation.
    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context) => $message === 'Could not queue a support email.'
        && $context === ['thread_id' => $thread->id, 'exception' => RuntimeException::class]);
});

it('queues the emails instead of sending them during the request', function () {
    expect(new SupportMessageForStaff(1, 'Subject', 'Mari', true, 1))->toBeInstanceOf(ShouldQueue::class)
        ->and(new SupportReplyForUser(1, 'Subject', 1))->toBeInstanceOf(ShouldQueue::class);
});
