<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Team;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

class UserTest extends TestCase
{
    public function testEveryUserHasRoleUserExactlyOnce(): void
    {
        $user = new User();
        $this->assertSame(['ROLE_USER'], $user->getRoles());

        $user->setRoles(['ROLE_ADMIN', 'ROLE_USER']);
        $this->assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_USER'], $user->getRoles());
    }

    public function testHasAdminRoleChecksGivenTeamOrAnyTeam(): void
    {
        $team = (new Team())->setName('a');
        $other = (new Team())->setName('b');
        $user = new User();
        $this->assertFalse($user->hasAdminRole());

        $user->getAdminRoles()->add($team);

        $this->assertTrue($user->hasAdminRole());
        $this->assertTrue($user->hasAdminRole($team));
        $this->assertFalse($user->hasAdminRole($other));
    }

    public function testHasTeam(): void
    {
        $team = (new Team())->setName('a');
        $user = new User();
        $this->assertFalse($user->hasTeam($team));

        $user->addTeam($team);

        $this->assertTrue($user->hasTeam($team));
        $this->assertFalse($user->hasTeam((new Team())->setName('b')));
    }
}
