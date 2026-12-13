<?php

use App\Enums\SupportThreadStatus;
use App\Models\SupportMessage;
use App\Models\SupportThread;
use App\Models\User;
use App\Services\SupportService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function supportThreadFrom(User $user, array $attributes = []): SupportThread
{
    $thread = SupportThread::factory()->for($user)->create($attributes);
    SupportMessage::factory()->for($thread, 'thread')->create(['sender_user_id' => $user->id, 'body' => 'User question']);

    return $thread;
}

it('answers 404 on the messages section to guests and plain users', function (?string $role) {
    $thread = supportThreadFrom(User::factory()->create());

    if ($role !== null) {
        $this->actingAs(User::factory()->state(['role' => $role])->create());
    }

    $this->get('/admin/messages')->assertNotFound();
    $this->get("/admin/messages/{$thread->id}")->assertNotFound();
    $this->post("/admin/messages/{$thread->id}/messages", ['body' => 'x'])->assertNotFound();
    $this->post("/admin/messages/{$thread->id}/close")->assertNotFound();
    $this->post("/admin/messages/{$thread->id}/reopen")->assertNotFound();

    expect($thread->messages()->count())->toBe(1)->and($thread->fresh()->status)->toBe(SupportThreadStatus::Open);
})->with([
    'guest' => [null],
    'user' => ['user'],
]);

it('keeps /admin and /admin/users for admins only', function () {
    $moderator = User::factory()->moderator()->create();

    $this->actingAs($moderator)->get('/admin')->assertNotFound();
    $this->actingAs($moderator)->get('/admin/users')->assertNotFound();
    $this->actingAs($moderator)->get('/admin/messages')->assertOk();
});

it('shows every thread with the author to admins and moderators', function (string $role) {
    $staff = User::factory()->state(['role' => $role])->create();
    $mari = User::factory()->withProfile(['first_name' => 'Mari', 'last_name' => 'Maasikas'])->create(['email' => 'mari@example.com']);
    $jaan = User::factory()->withProfile(['first_name' => 'Jaan'])->create(['email' => 'jaan@example.com']);
    $first = supportThreadFrom($mari, ['subject' => 'Mileage question']);
    supportThreadFrom($jaan, ['subject' => 'PDF question']);

    $this->actingAs($staff)->get(route('admin.messages'))
        ->assertOk()
        ->assertSee('Mileage question')
        ->assertSee('PDF question')
        ->assertSee('Mari Maasikas')
        ->assertSee('mari@example.com')
        ->assertSee('jaan@example.com');

    $this->actingAs($staff)->get(route('admin.messages.show', $first))
        ->assertOk()
        ->assertSee('Mari Maasikas')
        ->assertSee('mari@example.com')
        ->assertSee('User question');
})->with(['admin', 'moderator']);

it('lets staff reply, close and reopen, and shows which staff member replied', function (string $role) {
    $staff = User::factory()->state(['role' => $role])->withProfile(['first_name' => 'Helena', 'last_name' => 'Helper'])->create();
    $thread = supportThreadFrom(User::factory()->create());

    $this->actingAs($staff)->post(route('admin.messages.reply', $thread), ['body' => 'Here is the answer'])
        ->assertRedirect(route('admin.messages.show', $thread));

    $reply = $thread->messages()->latest('id')->first();
    expect($reply->only(['body', 'from_staff', 'sender_user_id']))->toBe(['body' => 'Here is the answer', 'from_staff' => true, 'sender_user_id' => $staff->id])
        ->and($thread->fresh()->status)->toBe(SupportThreadStatus::Answered)
        ->and($thread->fresh()->last_message_at->equalTo($reply->created_at))->toBeTrue();

    $this->actingAs($staff)->get(route('admin.messages.show', $thread))->assertSee('Helena Helper (support)');

    $this->actingAs($staff)->post(route('admin.messages.close', $thread))->assertRedirect();
    expect($thread->fresh()->status)->toBe(SupportThreadStatus::Closed);

    // No reply into a closed thread, not even from staff.
    $this->actingAs($staff)->post(route('admin.messages.reply', $thread), ['body' => 'Late'])->assertForbidden();
    expect($thread->messages()->count())->toBe(2);

    $this->actingAs($staff)->post(route('admin.messages.reopen', $thread))->assertRedirect();
    // Support had the last word, so the reopened thread is answered, not waiting.
    expect($thread->fresh()->status)->toBe(SupportThreadStatus::Answered);
})->with(['admin', 'moderator']);

it('reopens a thread whose last message is the user\'s as waiting for a reply', function () {
    $thread = supportThreadFrom(User::factory()->create(), ['status' => SupportThreadStatus::Closed]);

    $this->actingAs(User::factory()->admin()->create())->post(route('admin.messages.reopen', $thread));

    expect($thread->fresh()->status)->toBe(SupportThreadStatus::Open);
});

it('saves both replies when two staff members answer the same thread', function () {
    $thread = supportThreadFrom(User::factory()->create());
    $admin = User::factory()->admin()->create();
    $moderator = User::factory()->moderator()->create();
    $support = app(SupportService::class);

    // Both loaded the thread before either reply was saved.
    $seenByAdmin = $thread->fresh();
    $seenByModerator = $thread->fresh();
    $support->addStaffReply($seenByAdmin, $admin, 'First answer');
    $support->addStaffReply($seenByModerator, $moderator, 'Second answer');

    expect($thread->messages()->orderBy('id')->pluck('body')->all())->toBe(['User question', 'First answer', 'Second answer'])
        ->and($thread->fresh()->status)->toBe(SupportThreadStatus::Answered);
});

it('filters by status, sorts by the last message and paginates', function () {
    $staff = User::factory()->admin()->create();
    $user = User::factory()->create();
    supportThreadFrom($user, ['subject' => 'Older open', 'last_message_at' => now()->subDays(2)]);
    supportThreadFrom($user, ['subject' => 'Newer open', 'last_message_at' => now()->subDay()]);
    supportThreadFrom($user, ['subject' => 'Closed one', 'status' => SupportThreadStatus::Closed]);

    $this->actingAs($staff)->get(route('admin.messages', ['status' => 'open']))
        ->assertSeeInOrder(['Newer open', 'Older open'])
        ->assertDontSee('Closed one');

    $this->actingAs($staff)->get(route('admin.messages', ['status' => 'closed']))
        ->assertSee('Closed one')
        ->assertDontSee('Older open');

    SupportThread::factory()->count(SupportService::PER_PAGE)->for($user)->create(['last_message_at' => now()->subWeek()]);

    $this->actingAs($staff)->get(route('admin.messages', ['status' => 'open']))
        ->assertSee('1 / 2')
        ->assertSee('status=open&amp;page=2', false);
});

it('marks unread threads for staff and counts threads awaiting a reply in the menu', function () {
    $moderator = User::factory()->moderator()->create();
    $user = User::factory()->create();
    $waiting = supportThreadFrom($user, ['subject' => 'Needs answer']);
    supportThreadFrom($user, ['subject' => 'Answered one', 'status' => SupportThreadStatus::Answered, 'staff_last_read_at' => now()->addMinute()]);

    $this->actingAs($moderator)->get(route('admin.messages'))
        ->assertSee('unread')
        ->assertSee('1 awaiting reply');

    $this->travel(1)->seconds();
    $this->actingAs($moderator)->get(route('admin.messages.show', $waiting))->assertOk();

    $this->actingAs($moderator)->get(route('admin.messages'))->assertDontSee('>unread<', false);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertDontSee('awaiting reply')
        ->assertDontSee(route('admin.messages'));
});
