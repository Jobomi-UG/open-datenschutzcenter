<?php

namespace App\Tests\Unit\Service;

use App\Entity\AuditTomZiele;
use App\Entity\DatenweitergabeGrundlagen;
use App\Entity\DatenweitergabeStand;
use App\Entity\Produkte;
use App\Entity\Team;
use App\Entity\VVTDatenkategorie;
use App\Entity\VVTGrundlage;
use App\Entity\VVTPersonen;
use App\Entity\VVTRisiken;
use App\Entity\VVTStatus;
use App\Repository\AuditTomZieleRepository;
use App\Repository\DatenweitergabeGrundlagenRepository;
use App\Repository\DatenweitergabeStandRepository;
use App\Repository\ProdukteRepository;
use App\Repository\VVTGrundlageRepository;
use App\Repository\VVTPersonenRepository;
use App\Repository\VVTRisikenRepository;
use App\Repository\VVTStatusRepository;
use App\Service\TeamService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class TeamServiceTest extends TestCase
{
    /** @var array<string, MockObject> */
    private array $repos;
    private EntityManagerInterface $em;
    private TeamService $service;

    protected function setUp(): void
    {
        $this->repos = [
            'person' => $this->createMock(VVTPersonenRepository::class),
            'risk' => $this->createMock(VVTRisikenRepository::class),
            'ground' => $this->createMock(VVTGrundlageRepository::class),
            'product' => $this->createMock(ProdukteRepository::class),
            'status' => $this->createMock(VVTStatusRepository::class),
            'dwGround' => $this->createMock(DatenweitergabeGrundlagenRepository::class),
            'dwStatus' => $this->createMock(DatenweitergabeStandRepository::class),
            'goal' => $this->createMock(AuditTomZieleRepository::class),
            'category' => $this->createMock(EntityRepository::class),
        ];
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->em->method('getRepository')->with(VVTDatenkategorie::class)->willReturn($this->repos['category']);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn(string $id) => 'T:' . $id);
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(fn(string $name, array $p) => $name . '?' . http_build_query(array_diff_key($p, ['title' => 1])));

        $this->service = new TeamService(
            $this->em, $router, $translator,
            $this->repos['status'], $this->repos['risk'], $this->repos['person'], $this->repos['ground'],
            $this->repos['product'], $this->repos['dwStatus'], $this->repos['dwGround'], $this->repos['goal'],
        );
    }

    public function types(): array
    {
        return [
            'person' => [1, VVTPersonen::class, 'person'],
            'category' => [2, VVTDatenkategorie::class, 'category'],
            'risk' => [3, VVTRisiken::class, 'risk'],
            'ground' => [4, VVTGrundlage::class, 'ground'],
            'product' => [5, Produkte::class, 'product'],
            'status' => [6, VVTStatus::class, 'status'],
            'dwGround' => [11, DatenweitergabeGrundlagen::class, 'dwGround'],
            'dwStatus' => [12, DatenweitergabeStand::class, 'dwStatus'],
            'goal' => [21, AuditTomZiele::class, 'goal'],
        ];
    }

    /** @dataProvider types */
    public function testCreateWithoutIdBuildsNewActiveEntityForTeam(int $type, string $class, string $repo): void
    {
        $team = new Team();

        $entity = $this->service->create($type, null, $team);

        $this->assertInstanceOf($class, $entity);
        $this->assertSame($team, $entity->getTeam());
        $this->assertTrue((bool) $entity->getActiv());
    }

    /** @dataProvider types */
    public function testCreateWithIdLoadsExistingEntity(int $type, string $class, string $repo): void
    {
        $existing = new $class();
        $this->repos[$repo]->expects($this->once())->method('find')->with(5)->willReturn($existing);
        $team = new Team();

        $this->assertSame($existing, $this->service->create($type, 5, $team));
        $this->assertSame($team, $existing->getTeam());
    }

    /** @dataProvider types */
    public function testDeleteLooksUpEntityById(int $type, string $class, string $repo): void
    {
        $existing = new $class();
        $this->repos[$repo]->expects($this->once())->method('findOneBy')->with(['id' => 4])->willReturn($existing);

        $this->assertSame($existing, $this->service->delete($type, 4));
    }

    public function testUnknownTypeIsRejected(): void
    {
        $this->expectException(\Exception::class);
        $this->service->create(99, null, new Team());
    }

    public function testUnknownTypeIsRejectedOnDelete(): void
    {
        $this->expectException(\Exception::class);
        $this->service->delete(99, 1);
    }

    public function testShowListsEveryPresetTypeAndMarksDefaults(): void
    {
        $team = new Team();
        $own = $this->item(10, 'own', $team);
        $default = $this->item(11, 'default', null);
        foreach (['person', 'risk', 'ground', 'product', 'status', 'dwGround', 'dwStatus', 'goal'] as $repo) {
            $this->repos[$repo]->method('findAllByTeam')->with($team)->willReturn([$own, $default]);
        }

        $data = $this->service->show($team);

        $this->assertSame([1, 3, 4, 5, 6, 11, 12, 21], array_keys($data));
        foreach ($data as $type => $section) {
            $this->assertStringStartsWith('T:', $section['title']);
            $this->assertSame('team_custom_create?type=' . $type, $section['newLink']);
            $this->assertFalse($section['data'][10]['default']);
            $this->assertTrue($section['data'][11]['default']);
            $this->assertSame('own', $section['data'][10]['name']);
            $this->assertSame("team_custom_deativate?id=10&type=$type", $section['data'][10]['deactivate']);
            $this->assertSame("team_custom_create?id=11&type=$type", $section['data'][11]['edit']);
            $this->assertSame($own, $section['data'][10]['object']);
        }
        $this->assertSame(1, $data[1]['type']);
    }

    private function item(int $id, string $name, ?Team $team): object
    {
        $item = $this->createMock(VVTPersonen::class);
        $item->method('getId')->willReturn($id);
        $item->method('getName')->willReturn($name);
        $item->method('getTeam')->willReturn($team);

        return $item;
    }
}
