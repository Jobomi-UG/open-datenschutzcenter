<?php

namespace App\Tests\Unit\Service;

use App\Entity\Team;
use App\Entity\User;
use App\Repository\TeamRepository;
use App\Service\CurrentTeamService;
use App\Service\SecurityService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class CurrentTeamServiceTest extends TestCase
{
    private Session $session;
    private SecurityService $security;
    private TeamRepository $teams;
    private CurrentTeamService $service;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $stack = new RequestStack();
        $stack->push(new \Symfony\Component\HttpFoundation\Request());
        $stack->getCurrentRequest()->setSession($this->session);
        $this->security = $this->createMock(SecurityService::class);
        $this->teams = $this->createMock(TeamRepository::class);
        $this->service = new CurrentTeamService($stack, $this->security, $this->teams);
    }

    private function team(int $id): Team
    {
        $team = $this->createMock(Team::class);
        $team->method('getId')->willReturn($id);
        $team->method('__toString')->willReturn((string) $id);

        return $team;
    }

    public function testUserWithoutTeamsHasNoCurrentTeam(): void
    {
        $this->assertNull($this->service->getCurrentTeam(new User()));
        $this->assertNull($this->service->getCurrentAdminTeam(new User()));
    }

    public function testFirstTeamIsUsedAndStoredWhenSessionIsEmpty(): void
    {
        $user = new User();
        $first = $this->team(7);
        $user->addTeam($first);
        $user->addTeam($this->team(8));

        $this->assertSame($first, $this->service->getCurrentTeam($user));
    }

    public function testTeamFromSessionWins(): void
    {
        $user = new User();
        $user->addTeam($this->team(7));
        $second = $this->team(8);
        $user->addTeam($second);

        $this->service->switchToTeam('8');

        $this->assertSame($second, $this->service->getCurrentTeam($user));
    }

    public function testAdminTeamUsesAdminRoles(): void
    {
        $user = new User();
        $team = $this->team(3);
        $user->getAdminRoles()->add($team);

        $this->assertSame($team, $this->service->getCurrentAdminTeam($user));
    }

    public function testTeamsWithoutCurrentHierarchyIsOnlyForSuperAdmins(): void
    {
        $this->security->method('superAdminCheck')->willReturn(false);

        $this->assertNull($this->service->getTeamsWithoutCurrentHierarchy(new User(), new Team()));
    }

    public function testTeamsWithoutCurrentHierarchyExcludesCurrentAndDescendants(): void
    {
        // array_search() in the service compares loosely, so the teams must differ in content
        $current = (new Team())->setName('current');
        $child = (new Team())->setName('child');
        $other = (new Team())->setName('other');
        $this->security->method('superAdminCheck')->willReturn(true);
        $this->teams->method('findAll')->willReturn([$current, $child, $other]);
        $this->teams->method('getChildren')->willReturn([$current, $child]);

        $this->assertSame([$other], $this->service->getTeamsWithoutCurrentHierarchy(new User(), $current));
    }

    public function testTeamsWithoutCurrentHierarchyIsEmptyWithoutNode(): void
    {
        $this->security->method('superAdminCheck')->willReturn(true);
        $this->teams->method('findAll')->willReturn([new Team()]);
        $this->teams->method('getChildren')->willReturn([]);

        $this->assertSame([], $this->service->getTeamsWithoutCurrentHierarchy(new User()));
    }
}
