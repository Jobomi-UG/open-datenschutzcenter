<?php

namespace App\Tests\Unit\Twig;

use App\Entity\Datenweitergabe;
use App\Entity\Kontakte;
use App\Entity\Policies;
use App\Entity\Software;
use App\Entity\Team;
use App\Entity\Tom;
use App\Service\InheritanceService;
use App\Twig\InheritanceExtension;
use PHPUnit\Framework\TestCase;

class InheritanceExtensionTest extends TestCase
{
    public function testDelegatesEveryFunctionToTheService(): void
    {
        $service = $this->createMock(InheritanceService::class);
        $service->method($this->anything())->willReturn(true);
        $ext = new InheritanceExtension($service);
        $team = new Team();

        $this->assertCount(10, $ext->getFunctions());
        $this->assertTrue($ext->checkSoftwareIsInherited(new Software()));
        $this->assertTrue($ext->checkTeamUsesSoftware($team, new Software()));
        $this->assertTrue($ext->checkTomIsInherited(new Tom()));
        $this->assertTrue($ext->checkTeamUsesTom($team, new Tom()));
        $this->assertTrue($ext->checkPolicyIsInherited(new Policies()));
        $this->assertTrue($ext->checkTeamUsesPolicy($team, new Policies()));
        $this->assertTrue($ext->checkContactIsInherited(new Kontakte()));
        $this->assertTrue($ext->checkTeamUsesContact($team, new Kontakte()));
        $this->assertTrue($ext->checkTransferIsInherited(new Datenweitergabe()));
        $this->assertTrue($ext->checkTeamUsesTransfer($team, new Datenweitergabe()));
    }
}
