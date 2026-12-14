<?php

namespace App\Tests\Unit\Service;

use App\Entity\AuditTom;
use App\Entity\AuditTomZiele;
use App\Entity\Datenweitergabe;
use App\Entity\DatenweitergabeGrundlagen;
use App\Entity\DatenweitergabeStand;
use App\Entity\Policies;
use App\Entity\Team;
use App\Entity\VVT;
use App\Entity\VVTDatenkategorie;
use App\Entity\VVTGrundlage;
use App\Entity\VVTPersonen;
use App\Entity\VVTRisiken;
use App\Entity\VVTStatus;
use App\Entity\Vorfall;
use App\Service\ConnectDefaultToTeamsService;
use App\Tests\Support\InitializesCollectionsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * connectDefault() copies every global preset (team = null) into the team, deactivates the global
 * one, and re-points the team's existing records from the global preset to the team copy.
 */
class ConnectDefaultToTeamsServiceTest extends TestCase
{
    use InitializesCollectionsTrait;

    private Team $team;
    /** @var array<class-string, object[]> */
    private array $defaults = [];
    /** @var array<class-string, object[]> */
    private array $consumers = [];
    private array $persisted = [];
    private ConnectDefaultToTeamsService $service;

    protected function setUp(): void
    {
        $this->team = (new Team())->setName('team');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(function (string $class) {
            $repo = $this->createMock(EntityRepository::class);
            $repo->method('findBy')->willReturnCallback(
                fn(array $criteria) => ($criteria['team'] === null ? $this->defaults[$class] ?? [] : $this->consumers[$class] ?? [])
            );

            return $repo;
        });
        $em->method('persist')->willReturnCallback(function ($o) {
            $this->persisted[] = $o;
        });
        $this->service = new ConnectDefaultToTeamsService($em);
    }

    private function preset(string $class, int $id): object
    {
        $preset = $this->withId(new $class(), $id);
        $preset->setActiv(true);

        return $preset;
    }

    public function testNothingToCopyIsANoOp(): void
    {
        $this->service->connectDefault($this->team);

        $this->assertSame([], $this->persisted);
    }

    public function testEveryDefaultPresetIsCopiedToTheTeamAndDeactivated(): void
    {
        $classes = [VVTPersonen::class, VVTDatenkategorie::class, VVTRisiken::class, VVTGrundlage::class, VVTStatus::class,
            DatenweitergabeGrundlagen::class, DatenweitergabeStand::class, AuditTomZiele::class];
        $originals = [];
        foreach ($classes as $i => $class) {
            $originals[$class] = $this->defaults[$class][] = $this->preset($class, $i + 1);
        }

        $this->service->connectDefault($this->team);

        foreach ($originals as $class => $original) {
            $this->assertFalse((bool) $original->getActiv(), "$class default must be deactivated");
            $copies = array_filter($this->persisted, fn($o) => $o instanceof $class && $o !== $original);
            $this->assertCount(1, $copies, "$class copy");
            $copy = array_values($copies)[0];
            $this->assertSame($this->team, $copy->getTeam());
            $this->assertTrue((bool) $copy->getActiv());
        }
    }

    public function testRecordsOfTheTeamAreRelinkedToTheTeamCopies(): void
    {
        $person = $this->defaults[VVTPersonen::class][] = $this->preset(VVTPersonen::class, 1);
        $category = $this->defaults[VVTDatenkategorie::class][] = $this->preset(VVTDatenkategorie::class, 2);
        $risk = $this->defaults[VVTRisiken::class][] = $this->preset(VVTRisiken::class, 3);
        $ground = $this->defaults[VVTGrundlage::class][] = $this->preset(VVTGrundlage::class, 4);
        $status = $this->defaults[VVTStatus::class][] = $this->preset(VVTStatus::class, 5);
        $dwGround = $this->defaults[DatenweitergabeGrundlagen::class][] = $this->preset(DatenweitergabeGrundlagen::class, 6);
        $dwStatus = $this->defaults[DatenweitergabeStand::class][] = $this->preset(DatenweitergabeStand::class, 7);
        $goal = $this->defaults[AuditTomZiele::class][] = $this->preset(AuditTomZiele::class, 8);

        $vvt = $this->initCollections(new VVT(), 'personengruppen', 'kategorien', 'risiko', 'grundlage');
        $vvt->addPersonengruppen($person)->addKategorien($category)->addRisiko($risk)->addGrundlage($ground)->setStatus($status);
        $policy = $this->initCollections(new Policies(), 'people', 'categories');
        $policy->addPerson($person)->addCategory($category);
        $incident = $this->initCollections(new Vorfall(), 'personen', 'daten');
        $incident->addPersonen($person)->addDaten($category);
        $transfer = (new Datenweitergabe())->setGrundlage($dwGround)->setStand($dwStatus);
        $audit = $this->initCollections(new AuditTom(), 'ziele');
        $audit->addZiele($goal);
        $this->consumers = [
            VVT::class => [$vvt], Policies::class => [$policy], Vorfall::class => [$incident],
            Datenweitergabe::class => [$transfer], AuditTom::class => [$audit],
        ];

        $this->service->connectDefault($this->team);

        $this->assertOnlyTeamCopy($vvt->getPersonengruppen(), $person);
        $this->assertOnlyTeamCopy($vvt->getKategorien(), $category);
        $this->assertOnlyTeamCopy($vvt->getRisiko(), $risk);
        $this->assertOnlyTeamCopy($vvt->getGrundlage(), $ground);
        $this->assertOnlyTeamCopy($policy->getPeople(), $person);
        $this->assertOnlyTeamCopy($policy->getCategories(), $category);
        $this->assertOnlyTeamCopy($incident->getPersonen(), $person);
        $this->assertOnlyTeamCopy($incident->getDaten(), $category);
        $this->assertOnlyTeamCopy($audit->getZiele(), $goal);
        $this->assertNotSame($status, $vvt->getStatus());
        $this->assertSame($this->team, $vvt->getStatus()->getTeam());
        $this->assertNotSame($dwGround, $transfer->getGrundlage());
        $this->assertSame($this->team, $transfer->getGrundlage()->getTeam());
        $this->assertNotSame($dwStatus, $transfer->getStand());
        $this->assertSame($this->team, $transfer->getStand()->getTeam());
    }

    public function testRecordsUsingOtherPresetsAreLeftAlone(): void
    {
        $default = $this->defaults[VVTStatus::class][] = $this->preset(VVTStatus::class, 1);
        $own = $this->preset(VVTStatus::class, 99);
        $vvt = (new VVT())->setStatus($own);
        $this->consumers[VVT::class] = [$vvt];

        $this->service->connectDefault($this->team);

        $this->assertSame($own, $vvt->getStatus());
        $this->assertNotSame($default, $vvt->getStatus());
    }

    public function testProgressIsReportedWhenOutputIsGiven(): void
    {
        $this->defaults[VVTPersonen::class][] = $this->preset(VVTPersonen::class, 1);
        $output = new BufferedOutput();

        $this->service->connectDefault($this->team, $output);

        $this->assertStringContainsString('%', $output->fetch());
    }

    private function assertOnlyTeamCopy($collection, object $original): void
    {
        $this->assertCount(1, $collection);
        $item = $collection->first();
        $this->assertNotSame($original, $item);
        $this->assertSame($this->team, $item->getTeam());
    }
}
