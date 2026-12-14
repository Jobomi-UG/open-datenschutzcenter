<?php

namespace App\Tests\Unit\Security;

use App\Entity\Settings;
use App\Entity\Team;
use App\Entity\User;
use App\Repository\SettingsRepository;
use App\Repository\TeamRepository;
use App\Security\KeycloakAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2ClientInterface;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Stevenmaguire\OAuth2\Client\Provider\KeycloakResourceOwner;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class KeycloakAuthenticatorTest extends TestCase
{
    private LoggerInterface $logger;
    private EntityManagerInterface $em;
    private EntityRepository $users;
    private SettingsRepository $settingsRepo;
    private TeamRepository $teams;
    private RouterInterface $router;
    private OAuth2ClientInterface $client;
    private Session $session;
    private array $persisted = [];

    protected function setUp(): void
    {
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->users = $this->createMock(EntityRepository::class);
        $this->settingsRepo = $this->createMock(SettingsRepository::class);
        $this->settingsRepo->method('findOne')->willReturn(null);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->em->method('getRepository')->willReturnCallback(fn(string $c) => $c === Settings::class ? $this->settingsRepo : $this->users);
        $this->em->method('persist')->willReturnCallback(function ($o) {
            $this->persisted[] = $o;
        });
        $this->teams = $this->createMock(TeamRepository::class);
        $this->router = $this->createMock(RouterInterface::class);
        $this->router->method('generate')->willReturnCallback(fn(string $name) => "/$name");
        $this->client = $this->createMock(OAuth2ClientInterface::class);
        $this->session = new Session(new MockArraySessionStorage());
    }

    private function authenticator(?HttpClientInterface $http = null, bool $grantAdmin = false, array $roles = ['r1']): KeycloakAuthenticator
    {
        $registry = $this->createMock(ClientRegistry::class);
        $registry->method('getClient')->with('keycloak_main')->willReturn($this->client);

        return new KeycloakAuthenticator(
            'userId', $roles, $grantAdmin, $this->logger,
            new ParameterBag(['KEYCLOAK_ID' => 'odc', 'superAdminRole' => 'odc-super-admin']),
            $this->createMock(TokenStorageInterface::class),
            $registry, $this->em, $this->router, $this->teams,
            $http ?? new MockHttpClient([], 'https://groups.test'),
        );
    }

    private function request(): Request
    {
        $request = new Request();
        $request->setSession($this->session);

        return $request;
    }

    /** Runs authenticate() and resolves the user badge, like the security firewall does. */
    private function login(KeycloakAuthenticator $authenticator, array $claims): User
    {
        $this->client->method('getAccessToken')->willReturn(new AccessToken(['access_token' => 'tok', 'id_token' => 'idtok']));
        $this->client->method('fetchUserFromToken')->willReturn(new KeycloakResourceOwner($claims));

        $passport = $authenticator->authenticate($this->request());

        return $passport->getBadge(UserBadge::class)->getUser();
    }

    private function claims(array $extra = []): array
    {
        return array_merge(['sub' => 'kc-1', 'email' => 'jane@example.org', 'given_name' => 'Jane', 'family_name' => 'Doe'], $extra);
    }

    public function testSupportsOnlyTheKeycloakCheckRoute(): void
    {
        $authenticator = $this->authenticator();

        $this->assertTrue($authenticator->supports(new Request([], [], ['_route' => 'connect_keycloak_check'])));
        $this->assertFalse($authenticator->supports(new Request([], [], ['_route' => 'dashboard'])));
    }

    public function testNewUserIsCreatedFromKeycloakClaims(): void
    {
        $this->users->method('findOneBy')->willReturn(null);
        $this->em->expects($this->atLeastOnce())->method('flush');

        $user = $this->login($this->authenticator(), $this->claims());

        $this->assertSame('jane@example.org', $user->getEmail());
        $this->assertSame('jane@example.org', $user->getUsername());
        $this->assertSame('kc-1', $user->getKeycloakId());
        $this->assertSame('Jane', $user->getFirstName());
        $this->assertSame('Doe', $user->getLastName());
        $this->assertNotNull($user->getLastLogin());
        $this->assertNotNull($user->getCreatedAt());
        $this->assertSame(['ROLE_USER'], $user->getRoles());
        $this->assertSame('idtok', $this->session->get('id_token'));
        $this->assertContains($user, $this->persisted);
    }

    public function testExistingUserIsFoundByKeycloakIdBeforeEmail(): void
    {
        $existing = new User();
        $this->users->method('findOneBy')->willReturnCallback(fn(array $c) => isset($c['keycloakId']) ? $existing : null);

        $this->assertSame($existing, $this->login($this->authenticator(), $this->claims()));
    }

    public function testExistingUserIsFoundByEmailAsFallback(): void
    {
        $existing = new User();
        $this->users->method('findOneBy')->willReturnCallback(fn(array $c) => isset($c['email']) ? $existing : null);

        $user = $this->login($this->authenticator(), $this->claims());

        $this->assertSame($existing, $user);
        $this->assertSame('kc-1', $user->getKeycloakId());
    }

    public function testEmailFallsBackToPreferredUsername(): void
    {
        $this->users->method('findOneBy')->willReturn(null);

        $user = $this->login($this->authenticator(), ['sub' => 'kc-2', 'preferred_username' => 'jdoe']);

        $this->assertSame('jdoe', $user->getEmail());
        $this->assertSame('', $user->getFirstName());
    }

    public function testSuperAdminRoleOfTheClientGrantsRoleAdmin(): void
    {
        $this->users->method('findOneBy')->willReturn(null);

        $admin = $this->login($this->authenticator(), $this->claims(['resource_access' => ['odc' => ['roles' => ['odc-super-admin']]]]));

        $this->assertContains('ROLE_ADMIN', $admin->getRoles());
    }

    public function testRolesOfOtherClientsOrOtherNamesDoNotGrantRoleAdmin(): void
    {
        $this->users->method('findOneBy')->willReturn(null);

        $user = $this->login($this->authenticator(), $this->claims(['resource_access' => [
            'other' => ['roles' => ['odc-super-admin']],
            'odc' => ['roles' => ['viewer']],
        ]]));

        $this->assertNotContains('ROLE_ADMIN', $user->getRoles());
    }

    public function testKeycloakGroupMappingAssignsMatchingTeams(): void
    {
        $this->users->method('findOneBy')->willReturn(null);
        $this->settingsRepo = $this->createMock(SettingsRepository::class);
        $this->settingsRepo->method('findOne')->willReturn((new Settings())->setGroupMapping(Settings::KEYCLOAK_GROUP_MAPPING));
        $matching = (new Team())->setName('a')->setKeycloakGroup('/group-a');
        $other = (new Team())->setName('b')->setKeycloakGroup('/group-b');
        $this->teams->method('findAll')->willReturn([$matching, $other]);

        $user = $this->login($this->authenticator(), $this->claims(['groups' => ['/group-a', '/unknown']]));

        $this->assertSame([$matching], $user->getTeams()->toArray());
    }

    public function testKeycloakGroupMappingWithoutGroupsClearsTeams(): void
    {
        $this->users->method('findOneBy')->willReturn(null);
        $this->settingsRepo = $this->createMock(SettingsRepository::class);
        $this->settingsRepo->method('findOne')->willReturn((new Settings())->setGroupMapping(Settings::KEYCLOAK_GROUP_MAPPING));

        $user = $this->login($this->authenticator(), $this->claims());

        $this->assertCount(0, $user->getTeams());
    }

    private function apiPayload(): array
    {
        return [
            'groups' => [
                ['divisionKey' => 'root', 'parentKey' => null, 'displayName' => 'Root'],
                ['divisionKey' => 'child', 'parentKey' => 'root', 'displayName' => 'Child'],
            ],
            'roles' => [
                ['id' => 'r1', 'divisionKey' => 'child'],
                ['id' => 'ignored', 'divisionKey' => 'root'],
            ],
        ];
    }

    private function apiClient(array $payload, ?array &$requestedUrls = null): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url) use ($payload, &$requestedUrls) {
            $requestedUrls[] = "$method $url";

            return new MockResponse(json_encode($payload));
        }, 'https://groups.test');
    }

    private function useApiMapping(): void
    {
        $this->settingsRepo = $this->createMock(SettingsRepository::class);
        $this->settingsRepo->method('findOne')->willReturn((new Settings())->setGroupMapping(Settings::API_GROUP_MAPPING));
        $this->users->method('findOneBy')->willReturn(null);
    }

    public function testApiGroupMappingCreatesTeamHierarchyAndGrantsAdmin(): void
    {
        $this->useApiMapping();
        $this->teams->method('findOneBy')->willReturn(null);

        $user = $this->login($this->authenticator($this->apiClient($this->apiPayload(), $urls), true), $this->claims(['userId' => 'u-42']));

        $this->assertSame(['GET https://groups.test/v1/users/u-42/rbac-structure'], $urls);
        $this->assertCount(1, $user->getTeams());
        $child = $user->getTeams()->first();
        $this->assertSame('Child', $child->getName());
        $this->assertTrue($child->isImmutable());
        $this->assertSame('Root', $child->getParent()->getName());
        $this->assertTrue($child->getAdmins()->contains($user));
    }

    public function testApiGroupMappingReusesExistingTeamsAndSkipsAdminGrantWhenDisabled(): void
    {
        $this->useApiMapping();
        $root = (new Team())->setName('Root');
        $child = (new Team())->setName('Child');
        $this->teams->method('findOneBy')->willReturnCallback(fn(array $c) => ['Root' => $root, 'Child' => $child][$c['name']]);

        $user = $this->login($this->authenticator($this->apiClient($this->apiPayload())), $this->claims(['userId' => 'u-42']));

        $this->assertSame([$child], $user->getTeams()->toArray());
        $this->assertCount(0, $child->getAdmins());
    }

    /** @dataProvider brokenPayloads */
    public function testApiGroupMappingFailuresAreLoggedAndYieldNoTeams(array $payload): void
    {
        $this->useApiMapping();
        $this->teams->method('findOneBy')->willReturn(null);
        $this->logger->expects($this->once())->method('error')->with($this->stringContains('Exception'));

        $user = $this->login($this->authenticator($this->apiClient($payload)), $this->claims(['userId' => 'u-42']));

        $this->assertCount(0, $user->getTeams());
    }

    public function brokenPayloads(): array
    {
        return [
            'group without parentKey' => [['groups' => [['divisionKey' => 'x', 'displayName' => 'X']], 'roles' => [['id' => 'r1', 'divisionKey' => 'x']]]],
            'parent missing in tree' => [['groups' => [['divisionKey' => 'x', 'parentKey' => 'nope', 'displayName' => 'X']], 'roles' => [['id' => 'r1', 'divisionKey' => 'x']]]],
            'no groups key' => [['roles' => []]],
        ];
    }

    public function testSuccessRedirectsToStoredTargetPathOrDashboard(): void
    {
        $authenticator = $this->authenticator();
        $token = $this->createMock(TokenInterface::class);

        $response = $authenticator->onAuthenticationSuccess($this->request(), $token, 'main');
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/dashboard', $response->getTargetUrl());

        $this->session->set('_security.main.target_path', '/vvt');
        $this->assertSame('/vvt', $authenticator->onAuthenticationSuccess($this->request(), $token, 'main')->getTargetUrl());
    }

    public function testFailureIsLoggedAndRedirectsToNoTeamPage(): void
    {
        $this->logger->expects($this->once())->method('error')->with('boom');

        $response = $this->authenticator()->onAuthenticationFailure($this->request(), new AuthenticationException('boom'));

        $this->assertSame('/no_team', $response->getTargetUrl());
    }

    public function testStartRedirectsToKeycloakLogin(): void
    {
        $this->assertSame('/login_keycloak', $this->authenticator()->start($this->request())->getTargetUrl());
    }
}
