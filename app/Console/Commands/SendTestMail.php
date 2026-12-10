<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one plain-text email through the configured mailer, to check the SMTP settings
 * after changing them.
 */
class SendTestMail extends Command
{
    protected $signature = 'mail:test {to? : Recipient; defaults to ADMIN_ALERT_EMAIL}';

    protected $description = 'Send a test email through the configured mailer';

    public function handle(): int
    {
        $to = $this->argument('to') ?: config('services.alerts.email');

        if (blank($to) || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error('Give a valid recipient address, or set ADMIN_ALERT_EMAIL.');

            return self::FAILURE;
        }

        $mailer = (string) config('mail.default');
        $from = (string) config('mail.from.address');
        $this->components->twoColumnDetail('Mailer', $mailer);
        $this->components->twoColumnDetail('From', $from);
        $this->components->twoColumnDetail('To', $to);

        if (in_array($mailer, ['log', 'array'], true)) {
            $this->components->warn("MAIL_MAILER is [{$mailer}]: the email is not delivered, only written to the log.");
        }

        try {
            Mail::raw(
                'This is a test email from '.config('app.name').' ('.config('app.url').").\n\n"
                .'If it arrived in the inbox, not in spam, outgoing mail works.',
                fn ($message) => $message->to($to)->subject('['.config('app.name').'] Test email'),
            );
        } catch (Throwable $exception) {
            $this->components->error('Sending failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('The mail server accepted the email. Check the inbox and the spam folder.');

        return self::SUCCESS;
    }
}
