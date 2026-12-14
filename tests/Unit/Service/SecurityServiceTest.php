<?php

namespace App\Tests\Unit\Service;

use App\Entity\AkademieKurse;
use App\Entity\Datenweitergabe;
use App\Entity\Kontakte;
use App\Entity\Policies;
use App\Entity\Software;
use App\Entity\Team;
use App\Entity\Tom;
use App\Entity\User;
use App\Entity\VVT;
use App\Repository\DatenweitergabeRepository;
use App\Repository\KontakteRepository;
use App\Repository\PoliciesRepository;
use App\Repository\SoftwareRepository;
use App\Repository\TeamRepository;
use App\Repository\TomRepository;
use App\Service\SecurityService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Tenant gate: every controller relies on these checks. */
class SecurityServiceTest extends TestCase
{
    private LoggerInterface $logger;
    private TeamRepository $teams;
    private DatenweitergabeRepository $transfers;
    private TomRepository $toms;
    private SoftwareRepository $software;
    private KontakteRepository $contacts;
    private PoliciesRepository $policies;
    private SecurityService $service;

    protected function setUp(): void
    {
        $this->logger = $this->createMock(LoggerInterface::class);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $this->teams = $this->createMock(TeamRepository::class);
        $this->transfers = $this->createMock(DatenweitergabeRepository::class);
        $this->toms = $this->createMock(TomRepository::class);
        $this->software = $this->createMock(SoftwareRepository::class);
        $this->contacts = $this->createMock(KontakteRepository::class);
        $this->policies = $this->createMock(PoliciesRepository::class);
        $this->service = new SecurityService(
            $this->logger, $translator, $this->teams, $this->transfers, $this->toms, $this->software, $this->contacts, $this->policies
        );
    }

    /** Team::== compares properties, and the checks use loose in_array(), so teams must differ. */
    private function team(string $name): Team
    {
        return (new Team())->setName($name);
    }

    private function user(array $roles = [], ?Team $adminOf = null): User
    {
        $user = new User();
        $user->setRoles($roles);
        $user->setUsername('u');
        if ($adminOf) {
            $adminOf->addAdmin($user);
            $user->getAdminRoles()->add($adminOf);
        }

        return $user;
    }

    public function testTeamCheck(): void
    {
        $this->assertTrue($this->service->teamCheck(new Team()));
        $this->logger->expects($this->once())->method('error');
        $this->assertFalse($this->service->teamCheck(null));
    }

    public function testAdminCheck(): void
    {
        $team = new Team();
        $this->assertTrue($this->service->adminCheck($this->user(['ROLE_ADMIN']), $team), 'super admin');
        $this->assertTrue($this->service->adminCheck($this->user([], $team), $team), 'team admin');
        $this->assertFalse($this->service->adminCheck($this->user([], new Team()), $team), 'admin of another team');
        $this->assertFalse($this->service->adminCheck($this->user(), $team), 'plain user');
    }

    public function testSuperAdminCheck(): void
    {
        $this->assertTrue($this->service->superAdminCheck($this->user(['ROLE_ADMIN'])));
        $this->assertFalse($this->service->superAdminCheck($this->user()));
    }

    public function testTeamDataCheck(): void
    {
        $team = new Team();
        $own = (new Tom())->setTeam($team);
        $foreign = (new Tom())->setTeam(new Team());

        $this->assertTrue($this->service->teamDataCheck($own, $team));
        $this->assertFalse($this->service->teamDataCheck($foreign, $team));
        $this->assertFalse($this->service->teamDataCheck($own, null));
    }

    public function testTeamArrayDataCheck(): void
    {
        $team = $this->team('mine');
        $data = new AkademieKurse();
        $data->addTeam($team);
        $user = $this->user();

        $this->assertTrue($this->service->teamArrayDataCheck($data, $team, $user));
        $this->assertFalse($this->service->teamArrayDataCheck($data, $this->team('other'), $user));
        $this->assertFalse($this->service->teamArrayDataCheck($data, null, $user));
    }

    public function testCheckTeamAccessToDataAllowsOwnAndInheritedFromAncestor(): void
    {
        $team = $this->team('child');
        $parent = $this->team('parent');
        $this->teams->method('getPath')->willReturn([$parent, $team]);

        $own = (new Tom())->setTeam($team);
        $this->assertTrue($this->service->checkTeamAccessToData($team, $own));

        $inherited = (new VVT())->setTeam($parent)->setInherited(true);
        $this->assertTrue($this->service->checkTeamAccessToData($team, $inherited));

        $notShared = (new VVT())->setTeam($parent)->setInherited(false);
        $this->assertFalse($this->service->checkTeamAccessToData($team, $notShared));

        $foreign = (new VVT())->setTeam($this->team('stranger'))->setInherited(true);
        $this->assertFalse($this->service->checkTeamAccessToData($team, $foreign));
    }

    public function testCheckTeamAccessToProcess(): void
    {
        $team = $this->team('child');
        $parent = $this->team('parent');
        $this->teams->method('getPath')->willReturn([$parent, $team]);

        $this->assertTrue($this->service->checkTeamAccessToProcess((new VVT())->setTeam($team), $team));
        $this->assertTrue($this->service->checkTeamAccessToProcess((new VVT())->setTeam($parent)->setInherited(true), $team));
        $this->assertFalse($this->service->checkTeamAccessToProcess((new VVT())->setTeam($parent), $team));
        $this->assertFalse($this->service->checkTeamAccessToProcess((new VVT())->setTeam($this->team('stranger')), $team));
    }

    public function testRepositoryBackedAccessChecks(): void
    {
        $team = new Team();
        // checks use loose in_array(), so the team's objects must differ from the foreign ones
        $tom = (new Tom())->setTitel('in team');
        $transfer = (new Datenweitergabe())->setNummer('in team');
        $software = (new Software())->setName('in team');
        $contact = (new Kontakte())->setNummer('in team');
        $policy = (new Policies())->setTitle('in team');

        $this->toms->method('findAllByTeam')->willReturn([$tom]);
        $this->transfers->method('findAllByTeam')->willReturn([$transfer]);
        $this->software->method('findAllByTeam')->willReturn([$software]);
        $this->contacts->method('findAllByTeam')->willReturn([$contact]);
        $this->policies->method('findAllByTeam')->willReturn([$policy]);

        $this->assertTrue($this->service->checkTeamAccessToTom($tom, $team));
        $this->assertTrue($this->service->checkTeamAccessToTransfer($transfer, $team));
        $this->assertTrue($this->service->checkTeamAccessToSoftware($software, $team));
        $this->assertTrue($this->service->checkTeamAccessToContact($contact, $team));
        $this->assertTrue($this->service->checkTeamAccessToPolicy($policy, $team));

        $this->assertFalse($this->service->checkTeamAccessToTom(new Tom(), $team));
        $this->assertFalse($this->service->checkTeamAccessToTransfer(new Datenweitergabe(), $team));
        $this->assertFalse($this->service->checkTeamAccessToSoftware(new Software(), $team));
        $this->assertFalse($this->service->checkTeamAccessToContact(new Kontakte(), $team));
        $this->assertFalse($this->service->checkTeamAccessToPolicy(new Policies(), $team));
    }
}
