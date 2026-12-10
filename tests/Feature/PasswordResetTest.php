<?php

use App\Models\User;
use App\Services\PasswordResetService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
});

function resetToken(User $user): string
{
    $token = null;

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });

    return $token;
}

it('shows the forgot password link on the login page', function () {
    $this->get(route('login'))->assertOk()->assertSee(route('password.request'));
    $this->get(route('password.request'))->assertOk()->assertSee('Send reset link');
});

it('resets the password through the web pages and signs the account out everywhere', function () {
    $user = User::factory()->withProfile()->create(['email' => 'mari@example.com', 'password' => 'old-password-1']);
    $apiToken = $user->createToken('mobile')->plainTextToken;
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'Mari@Example.com'])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('success', PasswordResetService::LINK_SENT);

    $token = resetToken($user);
    $mail = (new ResetPassword($token))->toMail($user);
    expect($mail->actionUrl)->toContain('/reset-password/'.$token);

    $this->get(route('password.reset', ['token' => $token, 'email' => 'mari@example.com']))
        ->assertOk()
        ->assertSee('Choose a new password')
        ->assertSee('mari@example.com');

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'mari@example.com',
        'password' => 'brand-new-pass-2',
        'password_confirmation' => 'brand-new-pass-2',
    ])->assertRedirect(route('login'))->assertSessionHas('success');

    $user->refresh();
    expect(Hash::check('brand-new-pass-2', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and($user->email_verified_at)->not->toBeNull();

    $this->withToken($apiToken)->getJson('/api/me')->assertUnauthorized();

    $this->post(route('login.store'), ['email' => 'mari@example.com', 'password' => 'brand-new-pass-2'])
        ->assertRedirect(route('dashboard'));
});

it('resets the password through the api', function () {
    $user = User::factory()->withProfile()->create(['email' => 'mari@example.com', 'password' => 'old-password-1']);

    $this->postJson('/api/forgot-password', ['email' => 'mari@example.com'])
        ->assertOk()
        ->assertJson(['message' => PasswordResetService::LINK_SENT]);

    $this->postJson('/api/reset-password', [
        'token' => resetToken($user),
        'email' => 'mari@example.com',
        'password' => 'brand-new-pass-2',
        'password_confirmation' => 'brand-new-pass-2',
    ])->assertOk();

    $this->postJson('/api/login', ['email' => 'mari@example.com', 'password' => 'brand-new-pass-2'])
        ->assertOk()
        ->assertJsonStructure(['token']);
});

it('gives the same answer for an unknown email and sends nothing', function () {
    $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com'])
        ->assertOk()
        ->assertJson(['message' => PasswordResetService::LINK_SENT]);

    $this->post(route('password.email'), ['email' => 'nobody@example.com'])
        ->assertSessionHas('success', PasswordResetService::LINK_SENT);

    Notification::assertNothingSent();
});

it('rejects an invalid token, a weak password and a mismatched confirmation', function () {
    $user = User::factory()->create(['email' => 'mari@example.com', 'password' => 'old-password-1']);
    $this->postJson('/api/forgot-password', ['email' => 'mari@example.com']);
    $token = resetToken($user);

    $this->postJson('/api/reset-password', [
        'token' => 'wrong-token', 'email' => 'mari@example.com',
        'password' => 'brand-new-pass-2', 'password_confirmation' => 'brand-new-pass-2',
    ])->assertUnprocessable()->assertJsonPath('errors.email.0', 'This password reset link is invalid or has expired.');

    $this->postJson('/api/reset-password', [
        'token' => $token, 'email' => 'mari@example.com',
        'password' => 'short', 'password_confirmation' => 'short',
    ])->assertUnprocessable()->assertJsonValidationErrors('password');

    $this->postJson('/api/reset-password', [
        'token' => $token, 'email' => 'mari@example.com',
        'password' => 'brand-new-pass-2', 'password_confirmation' => 'something-else-3',
    ])->assertUnprocessable()->assertJsonValidationErrors('password');

    expect(Hash::check('old-password-1', $user->fresh()->password))->toBeTrue();
});

it('lets each reset link work only once', function () {
    $user = User::factory()->create(['email' => 'mari@example.com']);
    $this->postJson('/api/forgot-password', ['email' => 'mari@example.com']);
    $payload = ['token' => resetToken($user), 'email' => 'mari@example.com', 'password' => 'brand-new-pass-2', 'password_confirmation' => 'brand-new-pass-2'];

    $this->postJson('/api/reset-password', $payload)->assertOk();
    $this->postJson('/api/reset-password', $payload)->assertUnprocessable();
});

it('rate limits reset link requests', function () {
    foreach (range(1, 3) as $attempt) {
        $this->postJson('/api/forgot-password', ['email' => 'mari@example.com'])->assertOk();
    }

    $this->postJson('/api/forgot-password', ['email' => 'mari@example.com'])->assertTooManyRequests();
});

it('is only for guests', function () {
    $this->actingAs(User::factory()->withProfile()->create())
        ->get(route('password.request'))
        ->assertRedirect(route('dashboard'));
});
