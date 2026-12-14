<?php

namespace App\Tests\Unit\Service;

use App\Service\MailerService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class MailerServiceTest extends TestCase
{
    public function testMailerSendsHtmlMailWithAttachments(): void
    {
        $sent = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (Email $m) use (&$sent) {
            $sent[] = $m;
        });
        $service = new MailerService(new ParameterBag(), $mailer);

        $service->sendEmail('Sender', 'from@example.org', 'to@example.org', 'Subject', '<p>hi</p>', [
            ['body' => 'data', 'filename' => 'a.txt', 'type' => 'text/plain'],
        ]);

        $this->assertCount(1, $sent);
        $this->assertSame('Subject', $sent[0]->getSubject());
        $this->assertSame('<p>hi</p>', $sent[0]->getHtmlBody());
        $this->assertSame('from@example.org', $sent[0]->getFrom()[0]->getAddress());
        $this->assertSame('Sender', $sent[0]->getFrom()[0]->getName());
        $this->assertSame('to@example.org', $sent[0]->getTo()[0]->getAddress());
        $this->assertCount(1, $sent[0]->getAttachments());
    }

    public function testMailerSendsPgpEncryptedTextMail(): void
    {
        $sent = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (Email $m) use (&$sent) {
            $sent[] = $m;
        });
        // throwaway public key generated for tests only (no private part exists in the repo)
        $key = file_get_contents(dirname(__DIR__, 2) . '/fixtures/pgp-test-public.asc');

        (new MailerService(new ParameterBag(), $mailer))->sendEncrypt($key, 'Sender', 'f@example.org', 't@example.org', 'S', 'secret', [
            ['body' => 'x', 'filename' => 'a.txt', 'type' => 'text/plain'],
        ]);

        $this->assertCount(1, $sent);
        $this->assertStringNotContainsString('secret', $sent[0]->getTextBody());
        $this->assertStringContainsString('BEGIN PGP MESSAGE', $sent[0]->getTextBody());
        $this->assertCount(1, $sent[0]->getAttachments());
    }
}
