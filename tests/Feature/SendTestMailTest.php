<?php

use Illuminate\Support\Facades\Config;

function sentTestMessages(): array
{
    return iterator_to_array(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
}

it('sends a test email to the given address', function () {
    Config::set('mail.default', 'array');
    Config::set('mail.from.address', 'noreply@droppie.test');

    $this->artisan('mail:test', ['to' => 'mari@example.com'])
        ->expectsOutputToContain('The mail server accepted the email')
        ->assertSuccessful();

    $messages = sentTestMessages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('mari@example.com')
        ->and($messages[0]->getOriginalMessage()->getSubject())->toContain('Test email');
});

it('falls back to the admin alert address', function () {
    Config::set('mail.default', 'array');
    Config::set('services.alerts.email', 'admin@example.com');

    $this->artisan('mail:test')->assertSuccessful();

    expect(sentTestMessages()[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('admin@example.com');
});

it('warns that the log mailer delivers nothing', function () {
    Config::set('mail.default', 'log');

    $this->artisan('mail:test', ['to' => 'mari@example.com'])
        ->expectsOutputToContain('only written to the log')
        ->assertSuccessful();
});

it('rejects a missing or invalid recipient', function () {
    Config::set('services.alerts.email', null);

    $this->artisan('mail:test')->expectsOutputToContain('valid recipient')->assertFailed();
    $this->artisan('mail:test', ['to' => 'not-an-email'])->expectsOutputToContain('valid recipient')->assertFailed();
});

it('reports a mail server that cannot be reached instead of crashing', function () {
    Config::set('mail.default', 'smtp');
    Config::set('mail.mailers.smtp.host', '127.0.0.1');
    Config::set('mail.mailers.smtp.port', 1);
    Config::set('mail.mailers.smtp.timeout', 2);

    $this->artisan('mail:test', ['to' => 'mari@example.com'])
        ->expectsOutputToContain('Sending failed')
        ->assertFailed();
});
