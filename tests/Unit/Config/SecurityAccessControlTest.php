<?php

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Guards the access matrix in config/packages/security.yaml.
 * Symfony uses the FIRST matching rule, so the order matters as much as the content.
 */
class SecurityAccessControlTest extends TestCase
{
    private array $rules;

    protected function setUp(): void
    {
        $config = Yaml::parseFile(dirname(__DIR__, 3) . '/config/packages/security.yaml');
        $this->rules = $config['security']['access_control'];
    }

    private function roleFor(string $path): ?string
    {
        foreach ($this->rules as $rule) {
            if (preg_match('{' . $rule['path'] . '}', $path)) {
                return $rule['role'];
            }
        }

        return null;
    }

    public function accessMatrix(): array
    {
        return [
            'backend root' => ['/backend/', 'ROLE_ADMIN'],
            'backend page' => ['/backend/teams', 'ROLE_ADMIN'],
            'register' => ['/register', 'ROLE_ADMIN'],
            'login' => ['/login', 'PUBLIC_ACCESS'],
            'no team' => ['/no_team', 'PUBLIC_ACCESS'],
            'password reset' => ['/resetting/request', 'PUBLIC_ACCESS'],
            'cron' => ['/cron/akademie_update', 'PUBLIC_ACCESS'],
            'client portal' => ['/client/abc', 'PUBLIC_ACCESS'],
            'health' => ['/health/check', 'PUBLIC_ACCESS'],
            'dashboard' => ['/', 'ROLE_USER'],
            'module' => ['/vvt/new', 'ROLE_USER'],
            'team admin' => ['/team/edit', 'ROLE_USER'],
        ];
    }

    /** @dataProvider accessMatrix */
    public function testAccessMatrix(string $path, string $expectedRole): void
    {
        $this->assertSame($expectedRole, $this->roleFor($path));
    }

    public function testCatchAllRuleIsLastAndRequiresLogin(): void
    {
        $last = end($this->rules);

        $this->assertSame('/', $last['path']);
        $this->assertSame('ROLE_USER', $last['role']);
    }

    public function testSuperAdminInheritsAdminAndAdminMayImpersonate(): void
    {
        $config = Yaml::parseFile(dirname(__DIR__, 3) . '/config/packages/security.yaml');

        $this->assertSame('ROLE_ADMIN', $config['security']['role_hierarchy']['ROLE_SUPER_ADMIN']);
        $this->assertContains('ROLE_ALLOWED_TO_SWITCH', (array) $config['security']['role_hierarchy']['ROLE_ADMIN']);
    }
}
