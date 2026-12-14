<?php

namespace App\Tests\Unit\Service;

use App\Entity\Datenweitergabe;
use App\Entity\Team;
use App\Entity\User;
use App\Entity\VVT;
use App\Entity\VVTDsfa;
use App\Repository\DatenweitergabeGrundlagenRepository;
use App\Repository\DatenweitergabeStandRepository;
use App\Repository\KontakteRepository;
use App\Repository\SoftwareRepository;
use App\Repository\VVTRepository;
use App\Service\CurrentTeamService;
use App\Service\DatenweitergabeService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

class DatenweitergabeServiceTest extends TestCase
{
    /** @dataProvider disabledOptions */
    public function testTransferCreateFormChoosesRepositoryMethodByDisabledOption(array $options, string $method): void
    {
        $team = new Team();
        $processes = $this->createMock(VVTRepository::class);
        $processes->expects($this->once())->method($method)->with($team)->willReturn(['proc']);
        $software = $this->createMock(SoftwareRepository::class);
        $software->expects($this->once())->method($method)->willReturn(['sw']);
        $contacts = $this->createMock(KontakteRepository::class);
        $contacts->expects($this->once())->method($method)->willReturn(['ct']);
        $status = $this->createMock(DatenweitergabeStandRepository::class);
        $status->method('findActiveByTeam')->willReturn(['st']);
        $basis = $this->createMock(DatenweitergabeGrundlagenRepository::class);
        $basis->method('findActiveByTeam')->willReturn(['ba']);
        $transfer = new Datenweitergabe();
        $factory = $this->createMock(FormFactoryInterface::class);
        $factory->expects($this->once())->method('create')->with(
            \App\Form\Type\DatenweitergabeType::class,
            $transfer,
            $this->callback(fn(array $o) => $o['verfahren'] === ['proc'] && $o['software'] === ['sw'] && $o['kontakt'] === ['ct'] && $o['stand'] === ['st'] && $o['grundlage'] === ['ba'])
        )->willReturn($this->createMock(FormInterface::class));

        (new DatenweitergabeService($factory, $this->createMock(CurrentTeamService::class), $processes, $software, $status, $basis, $contacts))
            ->createForm($transfer, $team, $options);
    }

    public function disabledOptions(): array
    {
        return [
            'enabled' => [[], 'findActiveByTeam'],
            'disabled' => [['disabled' => true], 'findAllByTeam'],
        ];
    }

    private function transferService(?CurrentTeamService $current = null): DatenweitergabeService
    {
        return new DatenweitergabeService(
            $this->createMock(FormFactoryInterface::class),
            $current ?? $this->createMock(CurrentTeamService::class),
            $this->createMock(VVTRepository::class),
            $this->createMock(SoftwareRepository::class),
            $this->createMock(DatenweitergabeStandRepository::class),
            $this->createMock(DatenweitergabeGrundlagenRepository::class),
            $this->createMock(KontakteRepository::class),
        );
    }

    public function testNewTransferUsesPrefixByType(): void
    {
        $team = new Team();
        $user = new User();
        $current = $this->createMock(CurrentTeamService::class);
        $current->method('getCurrentTeam')->with($user)->willReturn($team);
        $service = $this->transferService($current);

        $transfer = $service->newDatenweitergabe($user, 1);
        $this->assertStringStartsWith('DW-', $transfer->getNummer());
        $this->assertSame($team, $transfer->getTeam());
        $this->assertSame(1, $transfer->getArt());

        $processing = $service->newDatenweitergabe($user, 2);
        $this->assertStringStartsWith('AVV-', $processing->getNummer());
        $this->assertSame($user, $processing->getUser());
    }

    public function testTransferCloneAndDsfa(): void
    {
        $service = $this->transferService();
        $user = new User();
        $transfer = new Datenweitergabe();

        $clone = $service->cloneDatenweitergabe($transfer, $user);
        $this->assertSame($transfer, $clone->getPrevious());
        $this->assertSame($user, $clone->getUser());

        $vvt = new VVT();
        $dsfa = $service->newDsfa(new Team(), $user, $vvt);
        $this->assertInstanceOf(VVTDsfa::class, $dsfa);
        $this->assertSame($vvt, $dsfa->getVvt());
        $cloned = $service->cloneDsfa($dsfa, $user);
        $this->assertSame($dsfa, $cloned->getPrevious());
        $this->assertSame($vvt, $cloned->getVvt());
    }
}
