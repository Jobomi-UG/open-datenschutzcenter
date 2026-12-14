<?php

namespace App\Tests\Unit\Service;

use App\Entity\Team;
use App\Entity\Tom;
use App\Entity\User;
use App\Entity\VVT;
use App\Service\TomService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class TomServiceTest extends TestCase
{
    public function testNewTom(): void
    {
        $team = new Team();
        $user = new User();
        $tom = (new TomService($this->createMock(EntityManagerInterface::class)))->newTom($team, $user);

        $this->assertSame($team, $tom->getTeam());
        $this->assertSame($user, $tom->getUser());
        $this->assertSame(1, $tom->getActiv());
    }

    public function testCloneTomRelinksOnlyActiveProcesses(): void
    {
        $active = (new VVT())->setActiv(1);
        $inactive = (new VVT())->setActiv(0);
        $tom = new Tom();
        $tom->getVvts()->add($active);
        $tom->getVvts()->add($inactive);
        $user = new User();

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with($active);

        $clone = (new TomService($em))->cloneTom($tom, $user);

        $this->assertSame($tom, $clone->getPrevious());
        $this->assertSame($user, $clone->getUser());
        $this->assertSame($clone, $active->getTomLink());
        $this->assertNotSame($clone, $inactive->getTomLink());
    }
}
