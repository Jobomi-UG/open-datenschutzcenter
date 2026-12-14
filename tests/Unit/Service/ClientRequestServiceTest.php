<?php

namespace App\Tests\Unit\Service;

use App\Entity\ClientComment;
use App\Entity\ClientRequest;
use App\Entity\Team;
use App\Entity\User;
use App\Service\ClientRequestService;
use App\Service\CurrentTeamService;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

class ClientRequestServiceTest extends TestCase
{
    private EntityManagerInterface $em;
    private FormFactoryInterface $formFactory;
    private NotificationService $notification;
    private Environment $twig;
    private CurrentTeamService $currentTeam;
    private ClientRequestService $service;
    private array $persisted = [];

    protected function setUp(): void
    {
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->em->method('persist')->willReturnCallback(function ($o) {
            $this->persisted[] = $o;
        });
        $this->formFactory = $this->createMock(FormFactoryInterface::class);
        $this->notification = $this->createMock(NotificationService::class);
        $this->twig = $this->createMock(Environment::class);
        $this->twig->method('render')->willReturn('mail');
        $this->currentTeam = $this->createMock(CurrentTeamService::class);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn(string $id) => 'T:' . $id);
        $this->service = new ClientRequestService($this->em, $this->formFactory, $this->notification, $this->twig, $this->currentTeam, $translator);
    }

    private function team(): Team
    {
        $team = (new Team())->setName('team')->setKeycloakGroup('kc-group');
        $team->addAdmin((new User())->setEmail('admin@example.org'));

        return $team;
    }

    private function clientRequest(?Team $team = null, ?string $pgp = null): ClientRequest
    {
        $request = (new ClientRequest())->setTitle('Question')->setEmail('client@example.org')->setPgp($pgp)->setActiv(true)->setOpen(true);
        $request->setTeam($team ?? $this->team());

        return $request;
    }

    private function comments(): array
    {
        return array_values(array_filter($this->persisted, fn($o) => $o instanceof ClientComment));
    }

    public function testNewRequestReturnsPrefilledForm(): void
    {
        $team = $this->team();
        $form = $this->createMock(FormInterface::class);
        $this->formFactory->expects($this->once())->method('create')->with(
            \App\Form\Type\ClientRequestType::class,
            $this->callback(fn(ClientRequest $r) => $r->getTeam() === $team && $r->getOpen() && !$r->getEmailValid() && !$r->getValidUser() && strlen($r->getToken()) > 100 && $r->getUuid())
        )->willReturn($form);

        $this->assertSame($form, $this->service->newRequest($team));
    }

    public function testNewRequestReturnsFalseWhenFormCreationFails(): void
    {
        $this->formFactory->method('create')->willThrowException(new \RuntimeException());

        $this->assertFalse($this->service->newRequest($this->team()));
    }

    public function testCloseRequestClosesActiveRequestAndLogsInternalComment(): void
    {
        $team = $this->team();
        $user = (new User())->setUsername('agent');
        $this->currentTeam->method('getCurrentTeam')->willReturn($team);
        $request = $this->clientRequest($team);
        $this->notification->expects($this->once())->method('sendNotificationRequest')->with('mail', 'client@example.org');

        $this->assertTrue($this->service->closeRequest($request, $user));

        $this->assertFalse((bool) $request->getActiv());
        $comment = $this->comments()[0];
        $this->assertSame('T:request.closed', $comment->getComment());
        $this->assertSame('kc-group > agent', $comment->getName());
    }

    public function testCloseRequestReopensClosedRequest(): void
    {
        $team = $this->team();
        $this->currentTeam->method('getCurrentTeam')->willReturn($team);
        $request = $this->clientRequest($team)->setActiv(false)->setOpen(false);

        $this->assertTrue($this->service->closeRequest($request, (new User())->setUsername('agent')));

        $this->assertTrue((bool) $request->getActiv());
        $this->assertTrue($request->getOpen());
        $this->assertSame('T:request.reopened', $this->comments()[0]->getComment());
    }

    public function testCloseRequestReturnsFalseOnError(): void
    {
        $this->currentTeam->method('getCurrentTeam')->willThrowException(new \RuntimeException());

        $this->assertFalse($this->service->closeRequest($this->clientRequest(), new User()));
    }

    public function testInternalRequestTogglesOpenOnlyForClosedRequests(): void
    {
        $closed = $this->clientRequest()->setActiv(false)->setOpen(true);
        $this->assertTrue($this->service->interalRequest($closed));
        $this->assertFalse($closed->getOpen());
        $this->assertTrue($this->service->interalRequest($closed));
        $this->assertTrue($closed->getOpen());

        $active = $this->clientRequest()->setOpen(true);
        $this->assertTrue($this->service->interalRequest($active));
        $this->assertTrue($active->getOpen(), 'active requests are not toggled');
    }

    public function testInternalRequestReturnsFalseOnError(): void
    {
        $this->em->method('flush')->willThrowException(new \RuntimeException());

        $this->assertFalse($this->service->interalRequest($this->clientRequest()));
    }

    public function testPublicCommentNotifiesClientByPlainMail(): void
    {
        $this->notification->expects($this->once())->method('sendNotificationRequest')->with('mail', 'client@example.org');
        $this->notification->expects($this->never())->method('sendEncrypt');

        $this->assertTrue($this->service->newComment($this->clientRequest(), 'hello', 'agent', 1));

        $this->assertSame('hello', $this->comments()[0]->getComment());
    }

    public function testPublicCommentIsEncryptedWhenClientProvidedPgpKey(): void
    {
        $this->notification->expects($this->once())->method('sendEncrypt')->with('PGPKEY', 'mail', 'client@example.org', 'T:notification.new.message.available');
        $this->notification->expects($this->never())->method('sendNotificationRequest');

        $this->assertTrue($this->service->newComment($this->clientRequest(null, 'PGPKEY'), 'hello', 'agent', 1));
    }

    public function testInternalCommentNotifiesTeamAdminsInsteadOfClient(): void
    {
        $this->notification->expects($this->once())->method('sendNotificationRequest')->with('mail', 'admin@example.org');

        $this->assertTrue($this->service->newComment($this->clientRequest(), 'note', 'client', 0));
    }

    public function testNewCommentReturnsFalseWhenMailFails(): void
    {
        $this->notification->method('sendNotificationRequest')->willThrowException(new \RuntimeException());

        $this->assertFalse($this->service->newComment($this->clientRequest(), 'hello', 'agent', 1));
    }

    public function testUserValidTogglesValidation(): void
    {
        $team = $this->team();
        $user = (new User())->setUsername('agent');
        $this->currentTeam->method('getCurrentTeam')->willReturn($team);
        $request = $this->clientRequest($team)->setValidUser(false);

        $this->assertTrue($this->service->userValid($request, $user));
        $this->assertTrue($request->getValidUser());
        $this->assertSame($user, $request->getUserValidBy());

        $this->assertTrue($this->service->userValid($request, $user));
        $this->assertFalse($request->getValidUser());
        $this->assertNull($request->getUserValidBy());
        $this->assertSame('T:user.comment.validation.removed', $this->comments()[1]->getComment());
    }

    public function testUserValidReturnsFalseOnError(): void
    {
        $this->currentTeam->method('getCurrentTeam')->willThrowException(new \RuntimeException());

        $this->assertFalse($this->service->userValid($this->clientRequest(), new User()));
    }
}
