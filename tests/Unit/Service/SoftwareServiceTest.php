<?php

namespace App\Tests\Unit\Service;

use App\Entity\Software;
use App\Entity\SoftwareConfig;
use App\Entity\Team;
use App\Entity\User;
use App\Repository\DatenweitergabeRepository;
use App\Repository\VVTRepository;
use App\Service\SoftwareService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;

class SoftwareServiceTest extends TestCase
{
    public function testSoftware(): void
    {
        $team = new Team();
        $user = new User();
        $processes = $this->createMock(VVTRepository::class);
        $processes->method('findActiveByTeam')->willReturn(['p']);
        $transfers = $this->createMock(DatenweitergabeRepository::class);
        $transfers->method('findActiveByTeam')->willReturn(['t']);
        $software = new Software();
        $factory = $this->createMock(FormFactoryInterface::class);
        $factory->expects($this->exactly(2))->method('create')->withConsecutive(
            [\App\Form\Type\SoftwareType::class, $software, ['processes' => ['p'], 'datenweitergabe' => ['t'], 'o' => 1]],
            [\App\Form\Type\SoftwareConfigType::class, $this->isInstanceOf(SoftwareConfig::class)]
        );
        $service = new SoftwareService($this->createMock(EntityManagerInterface::class), $factory, $processes, $transfers);

        $service->createForm($software, $team, ['o' => 1]);

        $new = $service->newSoftware($team, $user);
        $this->assertSame($team, $new->getTeam());
        $this->assertSame($user, $new->getUser());

        $config = $service->newConfig($new);
        $this->assertSame($new, $config->getSoftware());
        $service->createConfigForm($config);

        $clone = $service->cloneSoftware($new, new User());
        $this->assertSame($new, $clone->getPrevious());
    }
}
