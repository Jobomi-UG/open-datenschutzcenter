<?php

namespace App\Tests\Unit\Service;

use App\Entity\AuditTomZiele;
use App\Entity\Datenweitergabe;
use App\Entity\DatenweitergabeGrundlagen;
use App\Entity\DatenweitergabeStand;
use App\Entity\Kontakte;
use App\Entity\Policies;
use App\Entity\Produkte;
use App\Entity\Software;
use App\Entity\Team;
use App\Entity\Tom;
use App\Entity\VVT;
use App\Entity\VVTGrundlage;
use App\Entity\VVTPersonen;
use App\Entity\VVTRisiken;
use App\Entity\VVTStatus;
use App\Repository\KontakteRepository;
use App\Repository\SoftwareRepository;
use App\Service\InheritanceService;
use App\Tests\Support\InitializesCollectionsTrait;
use PHPUnit\Framework\TestCase;

class InheritanceServiceTest extends TestCase
{
    use InitializesCollectionsTrait;

    private SoftwareRepository $software;
    private KontakteRepository $contacts;
    private InheritanceService $service;

    protected function setUp(): void
    {
        $this->software = $this->createMock(SoftwareRepository::class);
        $this->contacts = $this->createMock(KontakteRepository::class);
        $this->service = new InheritanceService($this->software, $this->contacts);
    }

    private function process(bool $active, bool $inherited): VVT
    {
        $vvt = (new VVT())->setActiv($active ? 1 : 0)->setInherited($inherited);
        $this->initCollections($vvt, 'ignoredInTeams');

        return $vvt;
    }

    public function testSoftwareDelegatesToRepository(): void
    {
        $software = $this->createMock(Software::class);
        $software->method('getId')->willReturn(5);
        $team = new Team();
        $this->software->method('findIsInheritedById')->with(5)->willReturn(true);
        $this->software->method('findIsUsedByTeamAndId')->with($team, 5)->willReturn(true);

        $this->assertTrue($this->service->checkSoftwareIsInherited($software));
        $this->assertTrue($this->service->checkTeamUsesSoftware($team, $software));
    }

    public function testContactNeedsAnIdAndDelegatesToRepository(): void
    {
        $team = new Team();
        $this->assertFalse($this->service->checkContactIsInherited(new Kontakte()));
        $this->assertFalse($this->service->checkTeamUsesContact($team, new Kontakte()));

        $contact = $this->createMock(Kontakte::class);
        $contact->method('getId')->willReturn(9);
        $this->contacts->method('findIsInheritedById')->with(9)->willReturn(true);
        $this->contacts->method('findIsUsedByTeamAndId')->with($team, 9)->willReturn(true);

        $this->assertTrue($this->service->checkContactIsInherited($contact));
        $this->assertTrue($this->service->checkTeamUsesContact($team, $contact));
    }

    public function testTomInheritedAndUsedByTeam(): void
    {
        $team = new Team();
        $tom = new Tom();
        $this->assertFalse($this->service->checkTomIsInherited($tom));
        $this->assertFalse($this->service->checkTeamUsesTom($team, $tom));

        $inherited = $this->process(true, true);
        $tom->getVvts()->add($this->process(false, true));
        $this->assertFalse($this->service->checkTomIsInherited($tom), 'inactive processes are ignored');
        $tom->getVvts()->add($inherited);
        $this->assertTrue($this->service->checkTomIsInherited($tom));
        $this->assertTrue($this->service->checkTeamUsesTom($team, $tom));

        $team->addIgnoredInheritance($inherited);
        $tom2 = new Tom();
        $tom2->getVvts()->add($inherited);
        $this->assertFalse($this->service->checkTeamUsesTom($team, $tom2), 'ignored inheritance is not used');
    }

    public function testPolicyAndTransferUseTheirProcesses(): void
    {
        $team = new Team();
        $policy = new Policies();
        $policy->addProcess($this->process(true, true));
        $transfer = new Datenweitergabe();
        $transfer->addVerfahren($this->process(true, true));

        $this->assertTrue($this->service->checkPolicyIsInherited($policy));
        $this->assertTrue($this->service->checkTeamUsesPolicy($team, $policy));
        $this->assertTrue($this->service->checkTransferIsInherited($transfer));
        $this->assertTrue($this->service->checkTeamUsesTransfer($team, $transfer));
        $this->assertFalse($this->service->checkPolicyIsInherited(new Policies()));
        $this->assertFalse($this->service->checkTransferIsInherited(new Datenweitergabe()));
    }

    /** @dataProvider presetClasses */
    public function testSetIgnoredAddsAndRemovesPresetOnTeam(string $class, string $getter): void
    {
        $preset = $this->initCollections(new $class(), 'ignoredInTeams');
        $team = $this->initCollections(new Team(), 'ignoredVVTStates', 'ignoredVVTRisks', 'ignoredDWGrounds', 'ignoredDWStates', 'ignoredVVTPersons', 'ignoredVVTGrounds', 'ignoredProducts', 'ignoredAuditGoals');

        $this->service->setIgnored($preset, $team, true);
        $this->assertTrue($preset->getIgnoredInTeams()->contains($team));
        $this->assertTrue($team->$getter()->contains($preset));

        $this->service->setIgnored($preset, $team, false);
        $this->assertFalse($preset->getIgnoredInTeams()->contains($team));
        $this->assertFalse($team->$getter()->contains($preset));
    }

    public function presetClasses(): array
    {
        return [
            [VVTStatus::class, 'getIgnoredVVTStates'],
            [VVTRisiken::class, 'getIgnoredVVTRisks'],
            [DatenweitergabeGrundlagen::class, 'getIgnoredDWGrounds'],
            [DatenweitergabeStand::class, 'getIgnoredDWStates'],
            [VVTPersonen::class, 'getIgnoredVVTPersons'],
            [VVTGrundlage::class, 'getIgnoredVVTGrounds'],
            [Produkte::class, 'getIgnoredProducts'],
            [AuditTomZiele::class, 'getIgnoredAuditGoals'],
        ];
    }
}
