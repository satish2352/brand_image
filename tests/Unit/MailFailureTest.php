<?php

namespace Tests\Unit;

use App\Support\MailFailure;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** The plain reason Super Admin sees for real mailer errors (texts as Gmail and Symfony give them). */
class MailFailureTest extends TestCase
{
    public static function errors(): array
    {
        return [
            'Gmail daily limit' => ["Expected response code \"354\" but got code \"550\", with message \"550-5.4.5 Daily user sending limit exceeded. For more information on Gmail\r\n550-5.4.5 sending limits go to\r\n550 5.4.5  https://support.google.com/a/answer/166852 d9443c01a7336-2a1b.\".", 'limit'],
            'wrong app password' => ['Failed to authenticate on SMTP server with username "someone@gmail.com" using the following authenticators: "LOGIN", "PLAIN", "XOAUTH2". Authenticator "LOGIN" returned "Expected response code "235" but got code "535", with message "535-5.7.8 Username and Password not accepted.".', 'login'],
            'port blocked' => ['Connection could not be established with host "ssl://smtp.gmail.com:465": stream_socket_client(): Unable to connect to ssl://smtp.gmail.com:465 (Connection timed out)', 'connect'],
            'unknown host' => ['Connection could not be established with host "smtp.gmial.com:587": stream_socket_client(): php_network_getaddresses: getaddrinfo for smtp.gmial.com failed', 'connect'],
            'no TLS' => ['Expected response code "250" but got code "530", with message "530 5.7.0 Must issue a STARTTLS command first. d2e1a72fcca58-7a2.".', 'secure'],
            'placeholder from address' => ['Email "YOUR_QA_MAIL_USERNAME" does not comply with addr-spec of RFC 2822.', 'address'],
            'something else' => ['Expected response code "250" but got code "421", with message "421 4.7.0 Try again later, closing connection.".', 'other'],
        ];
    }

    /** @dataProvider errors */
    public function test_a_mailer_error_gets_a_plain_reason(string $error, string $kind): void
    {
        [$found, $reason, $todo] = MailFailure::explain(new RuntimeException($error));

        $this->assertSame($kind, $found);
        $this->assertNotSame('', $reason);
        $this->assertStringNotContainsString('someone@gmail.com', $reason . $todo);   // the reason carries no address
    }

    public function test_the_detail_is_the_first_line_only(): void
    {
        $detail = MailFailure::detail(new RuntimeException(self::errors()['Gmail daily limit'][0]));

        $this->assertStringStartsWith('Expected response code "354" but got code "550"', $detail);
        $this->assertStringNotContainsString("\n", $detail);
        $this->assertLessThanOrEqual(200, mb_strlen($detail));
    }
}
