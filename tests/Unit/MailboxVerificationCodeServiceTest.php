<?php

namespace Tests\Unit;

use App\Portals\Assistant\MailboxVerificationCodeService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class MailboxVerificationCodeServiceTest extends TestCase
{
    public function test_identifies_mailboxes_that_require_microsoft_oauth(): void
    {
        $service = new MailboxVerificationCodeService();

        self::assertTrue($service->requiresMicrosoftOAuth('person@outlook.com'));
        self::assertTrue($service->requiresMicrosoftOAuth('PERSON@HOTMAIL.COM'));
        self::assertFalse($service->requiresMicrosoftOAuth('person@qq.com'));
    }

    public function test_extracts_contextual_chinese_verification_code(): void
    {
        $service = new MailboxVerificationCodeService();
        $method = new ReflectionMethod($service, 'extractCode');
        $method->setAccessible(true);

        self::assertSame('638291', $method->invoke($service, '您的登录验证码：638291，十分钟内有效。'));
    }

    public function test_extracts_code_from_base64_multipart_message(): void
    {
        $service = new MailboxVerificationCodeService();
        $method = new ReflectionMethod($service, 'parseMessage');
        $method->setAccessible(true);
        $body = base64_encode('Your verification code is 7A9K2Q.');
        $message = "Subject: =?UTF-8?B?".base64_encode('安全验证')."?=\r\n"
            ."From: Security <security@example.com>\r\n"
            ."Content-Type: multipart/alternative; boundary=mail-boundary\r\n\r\n"
            ."--mail-boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            .$body."\r\n--mail-boundary--\r\n";

        $parsed = $method->invoke($service, $message);
        $extract = new ReflectionMethod($service, 'extractCode');
        $extract->setAccessible(true);

        self::assertSame('安全验证', $parsed['subject']);
        self::assertSame('7A9K2Q', $extract->invoke($service, $parsed['text']));
    }

    public function test_matches_only_the_original_forwarded_recipient(): void
    {
        $service = new MailboxVerificationCodeService();
        $method = new ReflectionMethod($service, 'messageMatchesTarget');
        $method->setAccessible(true);
        $mail = [
            'headers' => ['to' => 'Target User <target.user@outlook.com>'],
            'subject' => 'Your verification code',
            'text' => 'Your verification code is 638291.',
        ];

        self::assertTrue($method->invoke($service, $mail, 'target.user@outlook.com'));
        self::assertFalse($method->invoke($service, $mail, 'another@outlook.com'));
    }
}
