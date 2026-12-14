<?php

namespace App\Tests\Unit\Service;

use App\Entity\Loeschkonzept;
use App\Entity\Team;
use App\Entity\User;
use App\Entity\VVTDatenkategorie;
use App\Service\VVTDatenkategorieService;
use App\Tests\Support\InitializesCollectionsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

class VVTDatenkategorieServiceTest extends TestCase
{
    use InitializesCollectionsTrait;

    private function categoryService(?EntityManagerInterface $em = null, ?FormFactoryInterface $factory = null): VVTDatenkategorieService
    {
        return new VVTDatenkategorieService(
            $em ?? $this->createMock(EntityManagerInterface::class),
            $factory ?? $this->createMock(FormFactoryInterface::class),
        );
    }

    private function category(string $name): VVTDatenkategorie
    {
        return $this->initCollections(
            (new VVTDatenkategorie())->setName($name)->setDatenarten('arten'),
            'loeschkonzept'
        );
    }

    public function testCategoryNewCloneAndForm(): void
    {
        $team = new Team();
        $user = new User();
        $category = $this->category('x');
        $factory = $this->createMock(FormFactoryInterface::class);
        $factory->expects($this->once())->method('create')->with(\App\Form\Type\VVTDatenkategorieType::class, $category)
            ->willReturn($this->createMock(FormInterface::class));
        $service = $this->categoryService(null, $factory);

        $service->createForm($category, $team);
        $new = $service->newVVTDatenkategorie($team, $user);
        $this->assertSame($team, $new->getTeam());
        $this->assertSame($user, $new->getUser());

        $clone = $service->cloneVVTDatenkategorie($category);
        $this->assertSame($category, $clone->getPrevious());
    }

    public function testCreateChildCopiesCategoryAndItsLatestDeletionConcept(): void
    {
        $team = new Team();
        $user = new User();
        $category = $this->category('Kunden')->setTeam($team)->setUser($user);
        $concept = (new Loeschkonzept())->setUser($user)->setTeam($team)->setBeschreibung('b')->setLoeschfrist('1y')->setLoeschbeauftragter('lb')->setSpeicherorte('so')->setStandartlf('sl')->setActiv(true);
        $category->addLoeschkonzept($concept);

        $child = $this->categoryService()->createChild($category);

        $this->assertSame($category, $child->getCloneOf());
        $this->assertSame('Kunden', $child->getName());
        $this->assertSame($team, $child->getTeam());
        $this->assertFalse((bool) $child->getActiv());
        $childConcept = $child->getLastLoeschkonzept();
        $this->assertNotNull($childConcept);
        $this->assertNotSame($concept, $childConcept);
        $this->assertSame($concept, $childConcept->getCloneOf());
        $this->assertSame('b', $childConcept->getBeschreibung());
    }

    public function testCreateChildWithoutDeletionConcept(): void
    {
        $child = $this->categoryService()->createChild($this->category('x'));

        $this->assertNull($child->getLastLoeschkonzept());
    }

    public function testFindLatestKategorieFollowsPreviousChain(): void
    {
        $v1 = $this->category('v1');
        $v2 = $this->category('v2');
        $v3 = $this->category('v3');
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findOneBy')->willReturnCallback(fn(array $c) => match ($c['previous']) {
            $v1 => $v2,
            $v2 => $v3,
            default => null,
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);

        $this->assertSame($v3, $this->categoryService($em)->findLatestKategorie($v1));
        $this->assertSame($v3, $this->categoryService($em)->findLatestKategorie($v3));
    }

    public function testGetInheritedEntitiesAttachesOnlyActiveDeletionConcepts(): void
    {
        $withActive = $this->category('a');
        $withActive->addLoeschkonzept((new Loeschkonzept())->setActiv(true));
        $withInactive = $this->category('b');
        $withInactive->addLoeschkonzept((new Loeschkonzept())->setActiv(false));
        $without = $this->category('c');

        $result = $this->categoryService()->getInheritedEntities([$withActive, $withInactive, $without]);

        $this->assertCount(3, $result);
        $this->assertSame($withActive, $result[0]->getCategory());
        $this->assertNotNull($result[0]->getDeletionConcept());
        $this->assertNull($result[1]->getDeletionConcept());
        $this->assertNull($result[2]->getDeletionConcept());
    }
}
