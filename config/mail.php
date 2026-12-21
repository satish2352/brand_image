<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
            'admin_email' => env('ADMIN_EMAIL'),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    /*
     * The address is checked here rather than trusted straight from the
     * environment.
     *
     * A deployment whose .env still carries an unreplaced placeholder (a test
     * server went out with MAIL_FROM_ADDRESS=YOUR_QA_MAIL_USERNAME) hands that
     * literal string to Symfony, which rejects it with an RfcComplianceException
     * — a 500 raised deep inside the mailer, on a page that was only trying to
     * send an OTP. Falling back to the authenticated SMTP user, and then to a
     * safe default, keeps that a delivery problem instead of a crash.
     */
    'from' => [
        'address' => collect([env('MAIL_FROM_ADDRESS'), env('MAIL_USERNAME')])
            ->first(
                fn ($address) => is_string($address)
                    && filter_var($address, FILTER_VALIDATE_EMAIL) !== false
            ) ?: 'no-reply@' . (parse_url((string) env('APP_URL'), PHP_URL_HOST) ?: 'localhost'),
        'name' => env('MAIL_FROM_NAME', 'Example'),
    ],
    'admin_email' => env('ADMIN_EMAIL'),

    /*
     * Where website contact-form enquiries go. Falls back to the admin address
     * so an install without the key set still delivers somewhere.
     */
    'sales_email' => env('SALES_EMAIL', env('ADMIN_EMAIL')),

    /*
     * Who else gets a copy (CC) of the login details emailed to a vendor; several
     * addresses with commas. The copy carries the vendor's password.
     */
    'vendor_login_cc' => env('VENDOR_LOGIN_CC'),

];
