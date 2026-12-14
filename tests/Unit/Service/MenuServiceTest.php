<?php

namespace App\Tests\Unit\Service;

use App\Entity\Team;
use App\Entity\User;
use App\Service\CurrentTeamService;
use App\Service\MenuService;
use Knp\Menu\Integration\Symfony\RoutingExtension;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Security;
use Symfony\Contracts\Translation\TranslatorInterface;

class MenuServiceTest extends TestCase
{
    private function menuService(User $user, ?Team $currentTeam, string $route = 'dashboard'): MenuService
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(fn(string $name) => "/$name");
        $factory = new MenuFactory();
        $factory->addExtension(new RoutingExtension($urls));
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn($user);
        $current = $this->createMock(CurrentTeamService::class);
        $current->method('getCurrentTeam')->willReturn($currentTeam);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn(string $id) => $id);
        $stack = new RequestStack();
        $stack->push(new Request([], [], ['_route' => $route]));

        return new MenuService($factory, $translator, $security, $current, $stack);
    }

    private function names(ItemInterface $menu): array
    {
        return array_keys($menu->getChildren());
    }

    private function currentNames(ItemInterface $menu): array
    {
        return array_keys(array_filter($menu->getChildren(), fn(ItemInterface $i) => $i->isCurrent()));
    }

    public function testMainMenuOfUserWithTeam(): void
    {
        $menu = $this->menuService((new User())->setUsername('u'), new Team())->createMainMenu([]);

        $this->assertSame(['dashboard', 'myAssignments', 'tasks', 'assistant', 'reports'], $this->names($menu));
        $this->assertSame(['dashboard'], $this->currentNames($menu));
    }

    public function testMainMenuOfUserWithoutTeamHasOnlyExternalDpoEntry(): void
    {
        $user = new User();
        $user->addTeamDsb(new Team());

        $menu = $this->menuService($user, null)->createMainMenu([]);

        $this->assertSame(['externalDsb'], $this->names($menu));
    }

    public function testMainMenuMarksTasksRouteAsCurrentViaRouteAlias(): void
    {
        $menu = $this->menuService(new User(), new Team(), 'tasks_new')->createMainMenu([]);

        $this->assertSame(['tasks'], $this->currentNames($menu));
    }

    public function testElementsMenuIsEmptyWithoutTeams(): void
    {
        $this->assertSame([], $this->names($this->menuService(new User(), null)->createElementsMenu([])));
    }

    public function testElementsMenuHighlightsCurrentModule(): void
    {
        $user = new User();
        $user->addTeam(new Team());

        $menu = $this->menuService($user, new Team(), 'vvt_edit')->createElementsMenu([]);

        $this->assertCount(15, $menu->getChildren());
        $this->assertSame(['processings'], $this->currentNames($menu));
    }

    public function testElementsMenuMapsPolicyAndAppPrefixedRoutes(): void
    {
        $user = new User();
        $user->addTeam(new Team());

        $this->assertSame(['policies'], $this->currentNames($this->menuService($user, new Team(), 'policy_new')->createElementsMenu([])));
        $this->assertSame(['dataCategories'], $this->currentNames($this->menuService($user, new Team(), 'app_vvtdatenkategorie_edit')->createElementsMenu([])));
    }

    public function testAcademyMenuNeedsAcademyUser(): void
    {
        $this->assertSame([], $this->names($this->menuService(new User(), null)->createAcademyMenu([])));

        $user = (new User())->setAkademieUser(new Team());
        $this->assertSame(['academyCourses'], $this->names($this->menuService($user, null, 'akademie_x')->createAcademyMenu([])));
    }

    public function testTeamAdminMenuNeedsAdminRole(): void
    {
        $this->assertSame([], $this->names($this->menuService(new User(), new Team())->createTeamAdminMenu([])));

        $team = new Team();
        $user = new User();
        $user->getAdminRoles()->add($team);
        $menu = $this->menuService($user, $team, 'team_mitglieder')->createTeamAdminMenu([]);

        $this->assertSame(['teamData', 'presets', 'departments', 'users', 'academy', 'externalDsb'], $this->names($menu));
        $this->assertSame(['users'], $this->currentNames($menu));
    }

    public function testAdminMenuNeedsRoleAdmin(): void
    {
        $this->assertSame([], $this->names($this->menuService(new User(), null)->createAdminMenu([])));

        $admin = new User();
        $admin->setRoles(['ROLE_ADMIN']);
        $menu = $this->menuService($admin, null, 'manage_teams')->createAdminMenu([]);

        $this->assertSame(['manageOdc', 'manageTeams'], $this->names($menu));
        $this->assertSame(['manageTeams'], $this->currentNames($menu));
    }

    public function testTeamCreateRouteHighlightsTeamManagement(): void
    {
        $admin = new User();
        $admin->setRoles(['ROLE_ADMIN']);

        $menu = $this->menuService($admin, null, 'team_create')->createAdminMenu([]);

        $this->assertSame(['manageTeams'], $this->currentNames($menu));
    }

    /**
     * Known bug, pinned on purpose: MenuService::getRoutePrefix() appends '_' for akademie* routes, and
     * handleCurrentItem() appends another '_' to the item route, so the academy admin entry is never highlighted.
     * When that is fixed this test fails: assert ['academy'] instead.
     */
    public function testAcademyAdminEntryIsNotHighlightedBecauseOfRoutePrefixBug(): void
    {
        $team = new Team();
        $user = new User();
        $user->getAdminRoles()->add($team);

        $menu = $this->menuService($user, $team, 'akademie_admin')->createTeamAdminMenu([]);

        $this->assertSame([], $this->currentNames($menu));
    }
}
