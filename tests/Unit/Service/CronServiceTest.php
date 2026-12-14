<?php

namespace App\Tests\Unit\Service;

use App\Entity\AkademieBuchungen;
use App\Entity\Team;
use App\Entity\User;
use App\Repository\AkademieBuchungenRepository;
use App\Service\CronService;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

class CronServiceTest extends TestCase
{
    private function translator(): TranslatorInterface
    {
        $t = $this->createMock(TranslatorInterface::class);
        $t->method('trans')->willReturnCallback(fn(string $id) => 'T:' . $id);

        return $t;
    }

    private function cron(?EntityManagerInterface $em = null, ?NotificationService $n = null, ?Environment $twig = null, ?LoggerInterface $logger = null): CronService
    {
        return new CronService(
            $em ?? $this->createMock(EntityManagerInterface::class),
            $logger ?? $this->createMock(LoggerInterface::class),
            $this->translator(),
            $n ?? $this->createMock(NotificationService::class),
            $twig ?? $this->createMock(Environment::class),
            '10.0.0.1',
            'secret-token',
        );
    }

    private function request(string $token, string $ip): Request
    {
        return Request::create('/cron/x', 'GET', ['token' => $token], [], [], ['REMOTE_ADDR' => $ip]);
    }

    public function testCheckAcceptsCorrectTokenAndIp(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('error');

        $this->assertFalse($this->cron(logger: $logger)->check($this->request('secret-token', '10.0.0.1')));
    }

    public function testCheckRejectsWrongToken(): void
    {
        $result = $this->cron()->check($this->request('wrong', '10.0.0.1'));

        $this->assertTrue($result['error']);
        $this->assertSame('T:cron.token.invalid', $result['hinweis']);
    }

    public function testCheckRejectsWrongIp(): void
    {
        $result = $this->cron()->check($this->request('secret-token', '6.6.6.6'));

        $this->assertTrue($result['error']);
        $this->assertSame('T:cron.ip.unauthorized', $result['hinweis']);
    }

    public function testSendEmailsForAcademyCountsNewAndReminders(): void
    {
        $user = (new User())->setEmail('u@x');
        $user->addTeam(new Team());
        $new = (new AkademieBuchungen())->setUser($user)->setInvitation(false);
        $old = (new AkademieBuchungen())->setUser($user)->setInvitation(true);
        $repo = $this->createMock(AkademieBuchungenRepository::class);
        $repo->method('findOffenByDate')->willReturn([$new, $old]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $em->expects($this->once())->method('flush');
        $twig = $this->createMock(Environment::class);
        $twig->expects($this->exactly(2))->method('render')->withConsecutive(
            ['email/neuerKurs.html.twig', $this->anything()],
            ['email/errinnerungKurs.html.twig', $this->anything()]
        )->willReturn('mail');
        $notification = $this->createMock(NotificationService::class);
        $notification->expects($this->exactly(2))->method('sendNotificationAkademie');

        $result = $this->cron($em, $notification, $twig)->sendEmailsForAcademy();

        $this->assertFalse($result['error']);
        $this->assertSame(1, $result['neu']);
        $this->assertSame(1, $result['wdh']);
        $this->assertTrue($new->getInvitation());
    }
}
