<?php

namespace App\Tests\Unit\Service;

use App\Entity\Team;
use App\Entity\User;
use App\Service\InviteService;
use App\Service\MailerService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

class InviteServiceTest extends TestCase
{
    private function translator(): TranslatorInterface
    {
        $t = $this->createMock(TranslatorInterface::class);
        $t->method('trans')->willReturnCallback(fn(string $id) => 'T:' . $id);

        return $t;
    }

    private function inviteService(EntityManagerInterface $em, ?MailerService $mailer = null, ?UrlGeneratorInterface $router = null, ?Environment $twig = null): InviteService
    {
        return new InviteService(
            $em,
            $this->translator(),
            $router ?? $this->createMock(UrlGeneratorInterface::class),
            $mailer ?? $this->createMock(MailerService::class),
            new ParameterBag(['defaultEmail' => 'default@x']),
            $twig ?? $this->createMock(Environment::class),
        );
    }

    public function testConnectUserWithEmailMergesTeamsAndRemovesPlaceholderUser(): void
    {
        $team = new Team();
        $placeholder = (new User())->setRegisterId('abc');
        $placeholder->addTeam($team);
        $user = (new User())->setRegisterId('def');

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('remove')->with($placeholder);
        $em->expects($this->once())->method('flush');

        $result = $this->inviteService($em)->connectUserWithEmail($placeholder, $user);

        $this->assertSame($user, $result);
        $this->assertTrue($user->getTeams()->contains($team));
        $this->assertNull($user->getRegisterId());
    }

    public function testConnectUserWithEmailForSameUserOnlyClearsRegisterId(): void
    {
        $user = (new User())->setRegisterId('abc');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('remove');

        $this->inviteService($em)->connectUserWithEmail($user, $user);

        $this->assertNull($user->getRegisterId());
    }

    public function testNewUserCreatesUserAndSendsInvitation(): void
    {
        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $em->expects($this->once())->method('persist')->with($this->isInstanceOf(User::class));
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->with('invitation_accept', $this->anything(), UrlGeneratorInterface::ABSOLUTE_URL)->willReturn('https://x/accept');
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->with('email/addUser/resetting_html.html.twig', ['link' => 'https://x/accept'])->willReturn('<html>');
        $mailer = $this->createMock(MailerService::class);
        $mailer->expects($this->once())->method('sendEmail')->with('default@x', 'default@x', 'new@x', 'T:subject.invite', '<html>');

        $user = $this->inviteService($em, $mailer, $router, $twig)->newUser('new@x');

        $this->assertSame('new@x', $user->getEmail());
        $this->assertNotEmpty($user->getRegisterId());
    }

    public function testNewUserReusesExistingUser(): void
    {
        $existing = (new User())->setEmail('old@x');
        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findOneBy')->with(['email' => 'old@x'])->willReturn($existing);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('l');
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturn('c');

        $this->assertSame($existing, $this->inviteService($em, null, $router, $twig)->newUser('old@x'));
        $this->assertNotEmpty($existing->getRegisterId());
    }
}
