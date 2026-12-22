<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Why an email could not be sent, in plain words, for Super Admin: shown on the
 * page where the admin sent it, and in the admin bell when a visitor's email failed
 * (at most once per kind of failure every ALERT_EVERY_HOURS). Visitors never see it.
 */
class MailFailure
{
    public const ALERT_EVERY_HOURS = 6;

    /** [kind, reason, what to do] from the mailer's error. */
    public static function explain(Throwable $e): array
    {
        $error = $e->getMessage();

        return match (true) {
            (bool) preg_match('/5\.4\.5|sending limit|daily limit/i', $error)
                => ['limit', 'Gmail\'s daily sending limit is used up', 'Emails go out again within 24 hours. Send fewer test emails, or use another mail account.'],
            (bool) preg_match('/\b535\b|5\.7\.8|Username and Password not accepted|authenticat/i', $error)
                => ['login', 'The mail account refused the password', 'Make a new Gmail App Password, put it in MAIL_PASSWORD in .env, then run php artisan optimize:clear.'],
            (bool) preg_match('/Connection could not be established|Connection refused|timed out|getaddrinfo|Unable to connect|Network is unreachable/i', $error)
                => ['connect', 'The server could not reach the mail server', 'Check MAIL_HOST and MAIL_PORT in .env, and ask the hosting to allow outgoing port 587.'],
            (bool) preg_match('/STARTTLS|5\.7\.0|Must issue|STARTTLS|certificate/i', $error)
                => ['secure', 'The mail server wants a secure connection', 'Check MAIL_PORT (587) and MAIL_ENCRYPTION (tls) in .env, then run php artisan optimize:clear.'],
            (bool) preg_match('/addr-spec|RFC 2822|RfcCompliance|5\.1\.[0-9]|\b553\b|not a valid|invalid address/i', $error) || str_contains(get_class($e), 'RfcCompliance')
                => ['address', 'An email address is not valid', 'Check MAIL_FROM_ADDRESS in .env (the Gmail address itself) and the receiver\'s address.'],
            default
                => ['other', 'The mail server did not take the email', 'The full error is in the server log, storage/logs/laravel.log.'],
        };
    }

    /** The mailer's own words, short: its first line. */
    public static function detail(Throwable $e): string
    {
        $line = trim(strtok(str_replace("\r", '', $e->getMessage()), "\n") ?: '');

        return mb_substr(preg_replace('/\s+/', ' ', $line), 0, 200);
    }

    /**
     * Log the failure and tell Super Admin through the bell, once per kind of failure
     * every few hours. Returns "reason. What to do" for an admin page.
     */
    public static function report(string $email, Throwable $e): string
    {
        [$kind, $reason, $todo] = self::explain($e);
        Log::error($email . ' could not be sent: ' . $e->getMessage());

        try {
            if (Cache::add('mail-alert:' . $kind, 1, now()->addHours(self::ALERT_EVERY_HOURS))) {
                VendorAudit::notifyAdmin('mail_failed', 'Emails are not being sent: ' . $reason,
                    $email . ' failed. ' . $todo . ' (' . self::detail($e) . ')');
            }
        } catch (Throwable $alert) {
            Log::warning('Mail failure alert not saved: ' . $alert->getMessage());
        }

        return $reason . '. ' . $todo;
    }
}
