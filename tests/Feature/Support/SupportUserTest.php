<?php

use App\Enums\SupportThreadStatus;
use App\Models\SupportMessage;
use App\Models\SupportThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lets a user ask a question and see it in the list', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('support.store'), [
        'subject' => 'Report shows wrong mileage',
        'body' => "Line one\nLine two",
    ]);

    $thread = SupportThread::sole();
    $response->assertRedirect(route('support.show', $thread));

    expect($thread->user_id)->toBe($user->id)
        ->and($thread->status)->toBe(SupportThreadStatus::Open)
        ->and($thread->last_message_at)->not->toBeNull()
        ->and($thread->messages()->sole()->only(['body', 'from_staff', 'sender_user_id']))
        ->toBe(['body' => "Line one\nLine two", 'from_staff' => false, 'sender_user_id' => $user->id]);

    $this->get(route('support'))
        ->assertOk()
        ->assertSee('Report shows wrong mileage')
        ->assertSee('Waiting for support');

    $this->get(route('support.show', $thread))
        ->assertOk()
        ->assertSee("Line one\nLine two");
});

it('validates the subject and message', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('support.store'), [
        'subject' => str_repeat('a', SupportThread::SUBJECT_MAX + 1),
        'body' => str_repeat('b', SupportThread::BODY_MAX + 1),
    ])->assertSessionHasErrors(['subject', 'body']);

    $this->actingAs($user)->postJson('/api/support/threads', ['subject' => '', 'body' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subject', 'body']);

    expect(SupportThread::count())->toBe(0);
});

it('escapes message text instead of rendering HTML', function () {
    $user = User::factory()->create();
    $thread = SupportThread::factory()->for($user)->create(['subject' => '<b>bold</b>']);
    SupportMessage::factory()->for($thread, 'thread')->create(['body' => '<script>alert(1)</script>']);

    $this->actingAs($user)->get(route('support.show', $thread))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertSee('&lt;b&gt;bold&lt;/b&gt;', false);
});

it('answers 404 for another user\'s thread on the web and in the API', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $thread = SupportThread::factory()->for($owner)->create();
    SupportMessage::factory()->for($thread, 'thread')->create(['body' => 'Private question']);

    $this->actingAs($other)->get(route('support.show', $thread))->assertNotFound();
    $this->actingAs($other)->post(route('support.messages.store', $thread), ['body' => 'Hi'])->assertNotFound();
    $this->actingAs($other)->getJson("/api/support/threads/{$thread->id}")->assertNotFound();
    $this->actingAs($other)->postJson("/api/support/threads/{$thread->id}/messages", ['body' => 'Hi'])->assertNotFound();

    $this->actingAs($other)->get(route('support'))->assertDontSee($thread->subject);
    $this->actingAs($other)->getJson('/api/support/threads')->assertJsonCount(0, 'data');

    expect($thread->messages()->count())->toBe(1);
});

it('requires a verified email: redirect on the web, 403 in the API', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get(route('support'))->assertRedirect(route('verification.notice'));
    $this->actingAs($user)->post(route('support.store'), ['subject' => 'Hi', 'body' => 'Hi'])
        ->assertRedirect(route('verification.notice'));
    $this->actingAs($user)->getJson('/api/support/threads')->assertForbidden();
    $this->actingAs($user)->postJson('/api/support/threads', ['subject' => 'Hi', 'body' => 'Hi'])->assertForbidden();

    expect(SupportThread::count())->toBe(0);
});

it('sends guests to the login page and the API answers 401', function () {
    $this->get(route('support'))->assertRedirect(route('login'));
    $this->getJson('/api/support/threads')->assertUnauthorized();
});

it('reopens an answered thread when the user writes again', function () {
    $user = User::factory()->create();
    $thread = SupportThread::factory()->for($user)->status(SupportThreadStatus::Answered)->create();

    $this->actingAs($user)
        ->post(route('support.messages.store', $thread), ['body' => 'One more thing'])
        ->assertRedirect(route('support.show', $thread));

    expect($thread->fresh()->status)->toBe(SupportThreadStatus::Open)
        ->and($thread->messages()->latest('id')->value('body'))->toBe('One more thing');
});

it('does not let the user write in a closed thread', function () {
    $user = User::factory()->create();
    $thread = SupportThread::factory()->for($user)->status(SupportThreadStatus::Closed)->create();

    $this->actingAs($user)->get(route('support.show', $thread))
        ->assertOk()
        ->assertSee('This conversation is closed')
        ->assertDontSee(route('support.messages.store', $thread));

    $this->actingAs($user)->post(route('support.messages.store', $thread), ['body' => 'Hello?'])->assertForbidden();
    $this->actingAs($user)->postJson("/api/support/threads/{$thread->id}/messages", ['body' => 'Hello?'])->assertForbidden();

    expect($thread->messages()->count())->toBe(0)
        ->and($thread->fresh()->status)->toBe(SupportThreadStatus::Closed);

    // A new conversation is still possible.
    $this->actingAs($user)->post(route('support.store'), ['subject' => 'New', 'body' => 'Again'])->assertRedirect();
    expect(SupportThread::count())->toBe(2);
});

it('marks threads with a staff reply the user has not read', function () {
    $user = User::factory()->create();
    $staff = User::factory()->moderator()->create();
    $thread = SupportThread::factory()->for($user)->create(['subject' => 'Mileage', 'user_last_read_at' => now()->subHour()]);
    SupportMessage::factory()->for($thread, 'thread')->fromStaff($staff)->create();

    $this->actingAs($user)->get(route('support'))->assertSee('new reply');
    $this->actingAs($user)->getJson('/api/support/threads')->assertJsonPath('data.0.has_new_reply', true);

    $this->travel(1)->seconds();
    $this->actingAs($user)->get(route('support.show', $thread))->assertOk();

    $this->actingAs($user)->get(route('support'))->assertDontSee('new reply');
    $this->actingAs($user)->getJson('/api/support/threads')->assertJsonPath('data.0.has_new_reply', false);
});

it('serves the user side through the API', function () {
    $user = User::factory()->create();

    $created = $this->actingAs($user)->postJson('/api/support/threads', ['subject' => 'API question', 'body' => 'From the app'])
        ->assertCreated()
        ->assertJsonPath('data.subject', 'API question')
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.can_reply', true)
        ->assertJsonPath('data.messages.0.author', 'You')
        ->assertJsonPath('data.messages.0.body', 'From the app');

    $id = $created->json('data.id');

    $this->actingAs($user)->postJson("/api/support/threads/{$id}/messages", ['body' => 'Second'])
        ->assertCreated()
        ->assertJsonCount(2, 'data.messages')
        ->assertJsonPath('data.messages.1.body', 'Second');

    $this->actingAs($user)->getJson("/api/support/threads/{$id}")
        ->assertOk()
        ->assertJsonPath('data.id', $id)
        ->assertJsonCount(2, 'data.messages');

    $this->actingAs($user)->getJson('/api/support/threads')
        ->assertOk()
        ->assertJsonPath('data.0.id', $id)
        ->assertJsonMissingPath('data.0.messages');
});

it('deletes the user\'s threads with the account and keeps staff replies when a staff account is deleted', function () {
    $user = User::factory()->create();
    $staff = User::factory()->admin()->create();
    $thread = SupportThread::factory()->for($user)->create();
    $reply = SupportMessage::factory()->for($thread, 'thread')->fromStaff($staff)->create();

    $staff->delete();

    expect($reply->fresh())->not->toBeNull()
        ->and($reply->fresh()->sender_user_id)->toBeNull()
        ->and($reply->fresh()->from_staff)->toBeTrue();

    $user->delete();

    expect(SupportThread::count())->toBe(0)->and(SupportMessage::count())->toBe(0);
});
