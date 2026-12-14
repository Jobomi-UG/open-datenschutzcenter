<?php

namespace App\Tests\Unit\Service;

use App\Entity\AkademieBuchungen;
use App\Entity\AkademieKurse;
use App\Entity\Questionnaire;
use App\Entity\Team;
use App\Entity\User;
use App\Repository\AkademieBuchungenRepository;
use App\Service\AkademieService;
use App\Service\CurrentTeamService;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Twig\Environment;

class AkademieServiceTest extends TestCase
{
    private function course(): AkademieKurse
    {
        return (new AkademieKurse())->setQuestionnaire(new Questionnaire());
    }

    private function akademie(EntityManagerInterface $em, ?NotificationService $notification = null, ?CurrentTeamService $current = null): AkademieService
    {
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturn('mail');

        return new AkademieService(
            $twig,
            $em,
            $notification ?? $this->createMock(NotificationService::class),
            $current ?? $this->createMock(CurrentTeamService::class),
        );
    }

    public function testAddUserCreatesBookingPerUserAndInvitesOnRequest(): void
    {
        $kurs = $this->course();
        $users = [new User(), new User()];
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->atLeast(2))->method('flush');
        $notification = $this->createMock(NotificationService::class);
        $notification->expects($this->exactly(2))->method('sendNotificationAkademie');
        $current = $this->createMock(CurrentTeamService::class);
        $current->method('getCurrentTeam')->willReturn(new Team());

        $this->akademie($em, $notification, $current)->addUser($kurs, [
            'wiedervorlage' => 'w', 'zugewiesen' => new \DateTime(), 'user' => $users, 'invite' => true,
        ]);
    }

    public function testAddUserWithoutInviteSendsNothing(): void
    {
        $notification = $this->createMock(NotificationService::class);
        $notification->expects($this->never())->method('sendNotificationAkademie');

        $this->akademie($this->createMock(EntityManagerInterface::class), $notification)->addUser($this->course(), [
            'wiedervorlage' => 'w', 'zugewiesen' => new \DateTime(), 'user' => [new User()], 'invite' => false,
        ]);
    }

    public function testRemoveKursDeletesBookingsOnlyForAssignedTeam(): void
    {
        $team = (new Team())->setName('a');
        $other = (new Team())->setName('b');
        $kurs = new AkademieKurse();
        $kurs->addTeam($team);
        $booking = new AkademieBuchungen();
        $repo = $this->createMock(AkademieBuchungenRepository::class);
        $repo->method('findBuchungenByTeam')->willReturn([$booking]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $em->expects($this->once())->method('remove')->with($booking);
        $service = $this->akademie($em);

        $this->assertTrue($service->removeKurs($other, $kurs));
        $this->assertTrue($kurs->getTeam()->contains($team));

        $this->assertTrue($service->removeKurs($team, $kurs));
        $this->assertFalse($kurs->getTeam()->contains($team));
    }
}
