<?php

namespace App\Tests\Unit\Service;

use App\Entity\Team;
use App\Entity\User;
use App\Entity\VVT;
use App\Repository\AuditTomAbteilungRepository;
use App\Repository\DatenweitergabeRepository;
use App\Repository\ProdukteRepository;
use App\Repository\SoftwareRepository;
use App\Repository\TomRepository;
use App\Repository\VVTDatenkategorieRepository;
use App\Repository\VVTGrundlageRepository;
use App\Repository\VVTPersonenRepository;
use App\Repository\VVTRisikenRepository;
use App\Repository\VVTStatusRepository;
use App\Service\VVTService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

class VVTServiceTest extends TestCase
{
    private function vvtService(FormFactoryInterface $factory): VVTService
    {
        $repo = fn(string $class, string $method) => (function () use ($class, $method) {
            $r = $this->createMock($class);
            $r->method($method)->willReturn([$class]);

            return $r;
        })();

        return new VVTService(
            $factory,
            $repo(TomRepository::class, 'findActiveByTeam'),
            $repo(SoftwareRepository::class, 'findActiveByTeam'),
            $repo(DatenweitergabeRepository::class, 'findActiveByTeam'),
            $repo(VVTStatusRepository::class, 'findActiveByTeam'),
            $repo(VVTPersonenRepository::class, 'findActiveByTeam'),
            $repo(VVTDatenkategorieRepository::class, 'findByTeam'),
            $repo(VVTGrundlageRepository::class, 'findActiveByTeam'),
            $repo(VVTRisikenRepository::class, 'findActiveByTeam'),
            $repo(AuditTomAbteilungRepository::class, 'findActiveByTeam'),
            $repo(ProdukteRepository::class, 'findActiveByTeam'),
        );
    }

    public function testVvtCreateFormPassesAllChoiceListsAndLetsOptionsOverride(): void
    {
        $team = new Team();
        $vvt = new VVT();
        $factory = $this->createMock(FormFactoryInterface::class);
        $factory->expects($this->once())->method('create')->with(
            \App\Form\Type\VVTType::class,
            $vvt,
            $this->callback(function (array $o) {
                foreach (['personen', 'kategorien', 'risiken', 'status', 'grundlage', 'user', 'daten', 'tom', 'abteilung', 'produkte', 'software'] as $key) {
                    if (!array_key_exists($key, $o)) {
                        return false;
                    }
                }

                return $o['tom'] === [TomRepository::class] && $o['disabled'] === true;
            })
        )->willReturn($this->createMock(FormInterface::class));

        $this->vvtService($factory)->createForm($vvt, $team, ['disabled' => true]);
    }

    public function testVvtNewCloneAndDsfa(): void
    {
        $service = $this->vvtService($this->createMock(FormFactoryInterface::class));
        $team = new Team();
        $user = new User();

        $vvt = $service->newVvt($team, $user);
        $this->assertSame($team, $vvt->getTeam());
        $this->assertStringStartsWith('VVT-', $vvt->getNummer());

        $other = new User();
        $clone = $service->cloneVvt($vvt, $other);
        $this->assertSame($vvt, $clone->getPrevious());
        $this->assertSame($other, $clone->getUser());

        $dsfa = $service->newDsfa($user, $vvt);
        $this->assertSame($vvt, $dsfa->getVvt());
        $dsfaClone = $service->cloneDsfa($dsfa, $other);
        $this->assertSame($dsfa, $dsfaClone->getPrevious());
        $this->assertSame($vvt, $dsfaClone->getVvt());
        $this->assertSame($other, $dsfaClone->getUser());
    }
}
