<?php

use App\Http\Controllers\Web\EmailVerificationController;
use App\Models\Route;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
});

function verificationUrl(User $user): string
{
    $url = null;

    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$url): bool {
        $url = $notification->toMail($user)->actionUrl;

        return true;
    });

    return $url;
}

it('registers on the web, sends the link and verifies the email', function () {
    $this->post(route('register.store'), [
        'name' => 'Mari',
        'email' => 'mari@example.com',
        'password' => 'droppie-2026',
    ])->assertRedirect(route('verification.notice'))->assertSessionHas('success');

    $user = User::query()->sole();
    expect($user->hasVerifiedEmail())->toBeFalse();

    $this->get(route('verification.notice'))
        ->assertOk()
        ->assertSee('Verify your email')
        ->assertSee('mari@example.com');

    $url = verificationUrl($user);
    expect($url)->toContain('/email/verify/'.$user->id.'/');

    Event::fake([Verified::class]);

    $this->get($url)->assertRedirect(route('dashboard'))->assertSessionHas('success');

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatchedTimes(Verified::class, 1);

    $this->get(route('dashboard'))->assertOk();
    $this->get(route('verification.notice'))->assertRedirect(route('dashboard'));
});

it('keeps an unverified web user out of the app until the email is verified', function () {
    $user = User::factory()->unverified()->withProfile()->withVehicle()->create();
    $route = Route::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    foreach ([route('dashboard'), route('account'), route('reports'), route('web.routes.status')] as $url) {
        $this->get($url)->assertRedirect(route('verification.notice'));
    }

    $this->post(route('web.routes.store'), [])->assertRedirect(route('verification.notice'));
    $this->delete(route('web.routes.destroy', $route))->assertRedirect(route('verification.notice'));
    $this->patch(route('profile.update'), [])->assertRedirect(route('verification.notice'));
    expect(Route::query()->whereKey($route->id)->exists())->toBeTrue();

    $this->post(route('logout'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('sends the user to the verify page after signing in, then back to the dashboard', function () {
    User::factory()->unverified()->withProfile()->create(['email' => 'mari@example.com', 'password' => 'droppie-2026']);

    $this->post(route('login.store'), ['email' => 'mari@example.com', 'password' => 'droppie-2026'])
        ->assertRedirect(route('dashboard'));

    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
});

it('opens the link without a session, for example on another device', function () {
    $user = User::factory()->unverified()->create();
    $user->sendEmailVerificationNotification();

    $this->get(verificationUrl($user))
        ->assertRedirect(route('login'))
        ->assertSessionHas('success', 'Your email address is verified. You can sign in now.');

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
});

it('rejects tampered, expired and outdated links', function () {
    $user = User::factory()->unverified()->create(['email' => 'mari@example.com']);
    $other = User::factory()->unverified()->create();
    $user->sendEmailVerificationNotification();
    $url = verificationUrl($user);

    // Another user's id in a link signed for this user.
    $this->get(str_replace('/email/verify/'.$user->id.'/', '/email/verify/'.$other->id.'/', $url))->assertForbidden();

    // Unsigned.
    $this->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1('mari@example.com')]))->assertForbidden();

    // Signed, but for an email the account no longer has.
    $user->forceFill(['email' => 'new@example.com'])->save();
    $this->get($url)->assertForbidden();

    // Expired.
    $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
        'id' => $user->id,
        'hash' => sha1('new@example.com'),
    ]);
    $this->get($expired)->assertForbidden();

    expect($user->refresh()->hasVerifiedEmail())->toBeFalse()
        ->and($other->refresh()->hasVerifiedEmail())->toBeFalse();
});

it('sends a new link from the verify page and limits how often', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->from(route('verification.notice'))
        ->post(route('verification.send'))
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('success');

    Notification::assertSentToTimes($user, VerifyEmail::class, 1);

    $this->post(route('verification.send'));
    $this->post(route('verification.send'))->assertTooManyRequests();
    Notification::assertSentToTimes($user, VerifyEmail::class, 2);
});

it('does not send links to verified users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('verification.send'))->assertRedirect(route('dashboard'));
    $this->postJson('/api/email/verification-notification')
        ->assertOk()
        ->assertJson(['message' => 'Your email address is already verified.']);

    Notification::assertNothingSent();
});

it('registers through the api and limits the token until the email is verified', function () {
    $response = $this->postJson('/api/register', [
        'name' => 'Mari',
        'email' => 'mari@example.com',
        'password' => 'droppie-2026',
    ])->assertCreated()
        ->assertJsonPath('verification_email_sent', true)
        ->assertJsonPath('user.email_verified_at', null);

    $token = $response->json('token');
    $user = User::query()->sole();

    // No Accept header: still a JSON 403, never a redirect to the web page.
    $this->withToken($token)->get('/api/routes')
        ->assertForbidden()
        ->assertJson(['message' => 'Your email address is not verified.']);
    $this->withToken($token)->getJson('/api/profile')->assertForbidden();
    $this->withToken($token)->postJson('/api/reports/routes/pdf', [])->assertForbidden();
    $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('user.email_verified_at', null);

    $this->withToken($token)->postJson('/api/email/verification-notification')
        ->assertOk()
        ->assertJson(['message' => 'We have sent a new verification link.']);
    Notification::assertSentToTimes($user, VerifyEmail::class, 2);

    // Opened in a browser: no API token there.
    $url = verificationUrl($user);
    $this->flushHeaders();
    app('auth')->forgetGuards();
    $this->get($url)->assertRedirect(route('login'));

    $this->withToken($token)->getJson('/api/routes')->assertOk();
    $this->withToken($token)->getJson('/api/me')->assertJsonPath('user.email_verified_at', fn ($value) => $value !== null);
});

it('still creates the account when the verification email cannot be sent', function () {
    Notification::swap(new ChannelManager(app()));
    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => '127.0.0.1',
        'mail.mailers.smtp.port' => 1,
        'mail.mailers.smtp.timeout' => 2,
    ]);

    $this->post(route('register.store'), [
        'name' => 'Mari',
        'email' => 'mari@example.com',
        'password' => 'droppie-2026',
    ])->assertRedirect(route('verification.notice'))
        ->assertSessionHasErrors(['email' => EmailVerificationController::NOT_SENT]);

    $this->assertAuthenticated();

    $this->postJson('/api/register', [
        'name' => 'Jaan',
        'email' => 'jaan@example.com',
        'password' => 'droppie-2026',
    ])->assertCreated()->assertJsonPath('verification_email_sent', false);
});

it('treats google sign-in and password reset as a verified email', function () {
    // Google: covered in GoogleAuthenticationTest. Password reset proves the mailbox too.
    $user = User::factory()->unverified()->create(['email' => 'mari@example.com']);

    $this->post(route('password.email'), ['email' => 'mari@example.com']);

    $token = null;
    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'mari@example.com',
        'password' => 'brand-new-pass-2',
        'password_confirmation' => 'brand-new-pass-2',
    ])->assertRedirect(route('login'));

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
});
