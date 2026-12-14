<?php

namespace App\Tests\Unit\Service;

use App\Entity\AkademieBuchungen;
use App\Entity\User;
use App\Service\MailerService;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Contracts\Translation\TranslatorInterface;

class NotificationServiceTest extends TestCase
{
    private function translator(): TranslatorInterface
    {
        $t = $this->createMock(TranslatorInterface::class);
        $t->method('trans')->willReturnCallback(fn(string $id) => 'T:' . $id);

        return $t;
    }

    public function testNotificationsGoThroughMailerWithTranslatedSubjects(): void
    {
        $calls = [];
        $mailer = $this->createMock(MailerService::class);
        $mailer->method('sendEmail')->willReturnCallback(function (...$args) use (&$calls) {
            $calls[] = array_slice($args, 0, 5); // ignore the defaulted $attachment argument
        });
        $mailer->method('sendEncrypt')->willReturnCallback(function (...$args) use (&$calls) {
            $calls[] = ['encrypt', ...array_slice($args, 0, 6)];
        });
        $params = new ParameterBag(['defaultEmail' => 'default@x', 'akademieEmail' => 'academy@x']);
        $service = new NotificationService($this->createMock(EntityManagerInterface::class), $mailer, $params, $this->translator());
        $user = (new User())->setEmail('user@x');
        $booking = (new AkademieBuchungen())->setUser($user);

        $this->assertTrue($service->sendNotificationAkademie($booking, 'c1'));
        $this->assertTrue($service->sendNotificationAssign('c2', $user));
        $this->assertTrue($service->sendNotificationRequest('c3', 'r@x'));
        $this->assertTrue($service->sendRequestNew('c4', 'n@x'));
        $this->assertTrue($service->sendRequestVerify('c5', 'v@x'));
        $this->assertTrue($service->sendEncrypt('PGP', 'c6', 'e@x', 'Betreff'));

        $this->assertSame(['T:notification.academy.sender', 'academy@x', 'user@x', 'T:notification.academy.lesson.assigned', 'c1'], $calls[0]);
        $this->assertSame(['T:notification.odc.sender', 'default@x', 'user@x', 'T:notification.odc.element.assign', 'c2'], $calls[1]);
        $this->assertSame(['T:notification.odc.sender', 'default@x', 'r@x', 'T:notification.odc.new.message.available', 'c3'], $calls[2]);
        $this->assertSame('T:notification.odc.new.clientRequest', $calls[3][3]);
        $this->assertSame('T:notification.odc.email.verify', $calls[4][3]);
        $this->assertSame(['encrypt', 'PGP', 'T:notification.odc.sender', 'default@x', 'e@x', 'Betreff', 'c6'], $calls[5]);
    }
}
