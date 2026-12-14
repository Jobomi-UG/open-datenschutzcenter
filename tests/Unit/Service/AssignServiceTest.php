<?php

namespace App\Tests\Unit\Service;

use App\Entity\AuditTom;
use App\Entity\Datenweitergabe;
use App\Entity\Forms;
use App\Entity\Policies;
use App\Entity\Software;
use App\Entity\Task;
use App\Entity\Team;
use App\Entity\User;
use App\Entity\VVT;
use App\Entity\VVTDsfa;
use App\Entity\Vorfall;
use App\Service\AssignService;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

class AssignServiceTest extends TestCase
{
    private EntityManagerInterface $em;
    private EntityRepository $users;
    private NotificationService $notification;
    private Environment $twig;
    private FormFactoryInterface $formFactory;
    private AssignService $service;

    protected function setUp(): void
    {
        $this->users = $this->createMock(EntityRepository::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->em->method('getRepository')->willReturn($this->users);
        $this->notification = $this->createMock(NotificationService::class);
        $this->twig = $this->createMock(Environment::class);
        $this->formFactory = $this->createMock(FormFactoryInterface::class);
        $this->service = new AssignService($this->em, $this->formFactory, $this->notification, $this->twig);
    }

    private function request(int $userId = 1): Request
    {
        return new Request([], ['assign' => ['user' => $userId]]);
    }

    private function member(Team $team): User
    {
        $user = new User();
        $user->addTeam($team);

        return $user;
    }

    public function assignables(): array
    {
        $team = fn() => (new Team())->setName('t');

        return [
            'audit' => ['assignAudit', fn() => (new AuditTom())->setTeam($team()), 'email/assignementAudit.html.twig'],
            'transfer' => ['assignDatenweitergabe', fn() => (new Datenweitergabe())->setTeam($team()), 'email/assignementDatenweitergabe.html.twig'],
            'form' => ['assignForm', fn() => (new Forms())->setTeam($team()), 'email/assignementForm.html.twig'],
            'policy' => ['assignPolicy', fn() => (new Policies())->setTeam($team()), 'email/assignementPolicy.html.twig'],
            'software' => ['assignSoftware', fn() => (new Software())->setTeam($team()), 'email/assignementSoftware.html.twig'],
            'task' => ['assignTask', fn() => (new Task())->setTeam($team()), 'email/assignementTask.html.twig'],
            'incident' => ['assignVorfall', fn() => (new Vorfall())->setTeam($team()), 'email/assignementVorfall.html.twig'],
            'process' => ['assignVvt', fn() => (new VVT())->setTeam($team()), 'email/assignementVvt.html.twig'],
        ];
    }

    /** @dataProvider assignables */
    public function testAssignsTeamMemberAndNotifiesThem(string $method, callable $factory, string $template): void
    {
        $entity = $factory();
        $user = $this->member($entity->getTeam());
        $this->users->method('find')->with(1)->willReturn($user);
        $this->twig->expects($this->once())->method('render')->with($template, $this->anything())->willReturn('mail');
        $this->notification->expects($this->once())->method('sendNotificationAssign')->with('mail', $user);
        $this->em->expects($this->once())->method('persist')->with($entity);
        $this->em->expects($this->once())->method('flush');

        $this->assertTrue($this->service->$method($this->request(), $entity));
        $this->assertSame($user, $entity->getAssignedUser());
    }

    /** @dataProvider assignables */
    public function testDoesNotAssignUserOutsideTheTeam(string $method, callable $factory): void
    {
        $entity = $factory();
        $this->users->method('find')->willReturn($this->member((new Team())->setName('other team')));
        $this->notification->expects($this->never())->method('sendNotificationAssign');

        $this->assertTrue($this->service->$method($this->request(), $entity));
        $this->assertNull($entity->getAssignedUser());
    }

    /** @dataProvider assignables */
    public function testAssignedEntityIsUnassignedOnSecondCall(string $method, callable $factory): void
    {
        $entity = $factory();
        $entity->setAssignedUser($this->member($entity->getTeam()));
        $this->notification->expects($this->never())->method('sendNotificationAssign');

        $this->assertTrue($this->service->$method($this->request(), $entity));
        $this->assertNull($entity->getAssignedUser());
    }

    /** @dataProvider assignables */
    public function testReturnsFalseWhenPersistenceFails(string $method, callable $factory): void
    {
        $entity = $factory();
        $entity->setAssignedUser($this->member($entity->getTeam()));
        $this->em->method('flush')->willThrowException(new \RuntimeException('db'));

        $this->assertFalse($this->service->$method($this->request(), $entity));
    }

    public function testAssignDsfa(): void
    {
        $team = (new Team())->setName('t');
        $dsfa = (new VVTDsfa())->setVvt((new VVT())->setTeam($team));
        $user = $this->member($team);
        $this->users->method('find')->willReturn($user);
        $this->twig->method('render')->with('email/assignementDsfa.html.twig', $this->anything())->willReturn('mail');
        $this->notification->expects($this->once())->method('sendNotificationAssign')->with('mail', $user);

        $this->assertTrue($this->service->assignDsfa($this->request(), $dsfa));
        $this->assertSame($user, $dsfa->getAssignedUser());
        $this->assertTrue($user->getAssignedDsfa()->contains($dsfa));
    }

    public function testAssignDsfaIgnoresForeignUser(): void
    {
        $dsfa = (new VVTDsfa())->setVvt((new VVT())->setTeam((new Team())->setName('t')));
        $this->users->method('find')->willReturn(null);
        $this->notification->expects($this->never())->method('sendNotificationAssign');

        $this->assertTrue($this->service->assignDsfa($this->request(), $dsfa));
        $this->assertNull($dsfa->getAssignedUser());
    }

    public function testAssignDsfaReturnsFalseOnError(): void
    {
        $this->users->method('find')->willThrowException(new \RuntimeException());

        $this->assertFalse($this->service->assignDsfa($this->request(), new VVTDsfa()));
    }

    public function testAssignCollectsAssignmentsAndLetsFiltersHideTypes(): void
    {
        $user = new User();
        $vvt = new VVT();
        $dsfa = new VVTDsfa();
        $user->addAssignedVvt($vvt);
        $user->addAssignedDsfa($dsfa);

        $all = $this->service->assign(new Request(), $user);
        $this->assertCount(2, $all);

        $this->assertCount(1, $this->service->assign(new Request(['vvt' => 1]), $user));
        $this->assertCount(1, $this->service->assign(new Request(['dsfa' => 1]), $user));
        $this->assertCount(2, $this->service->assign(new Request(['audit' => 1, 'daten' => 1]), $user));
        $this->assertCount(0, $this->service->assign(new Request(['vvt' => 1, 'dsfa' => 1]), $user));
    }

    public function testCreateFormOffersTeamMembersIncludingDpo(): void
    {
        $team = new Team();
        $member = new User();
        $dpo = new User();
        $dpo->setUsername('dpo');
        $member->setUsername('member');
        $team->addMember($member);
        $team->setDsbUser($dpo);
        $this->formFactory->expects($this->once())->method('create')->with(
            \App\Form\Type\AssignType::class,
            'data',
            $this->callback(fn(array $o) => $o['user']->contains($member) && $o['user']->contains($dpo) && $o['x'] === 1)
        )->willReturn($this->createMock(FormInterface::class));

        $this->service->createForm('data', $team, ['x' => 1]);
    }

    public function testCreateFormForTeamWithoutMembersPassesEmptyList(): void
    {
        $this->formFactory->expects($this->once())->method('create')->with(
            \App\Form\Type\AssignType::class, 'data', ['user' => []]
        )->willReturn($this->createMock(FormInterface::class));

        $this->service->createForm('data', new Team());
    }
}
