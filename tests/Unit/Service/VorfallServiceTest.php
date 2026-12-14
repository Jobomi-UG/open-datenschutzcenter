<?php

namespace App\Tests\Unit\Service;

use App\Entity\Team;
use App\Entity\User;
use App\Entity\Vorfall;
use App\Entity\VVTDatenkategorie;
use App\Entity\VVTPersonen;
use App\Repository\VVTDatenkategorieRepository;
use App\Repository\VVTPersonenRepository;
use App\Service\VorfallService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

class VorfallServiceTest extends TestCase
{
    private function emWithRepo(string $entity, EntityRepository $repo): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(fn(string $c) => $c === $entity ? $repo : $this->fail("unexpected repo $c"));

        return $em;
    }

    private function formFactoryExpecting(string $type, object $data, array $options): FormFactoryInterface
    {
        $form = $this->createMock(FormInterface::class);
        $factory = $this->createMock(FormFactoryInterface::class);
        $factory->expects($this->once())->method('create')->with($type, $data, $options)->willReturn($form);

        return $factory;
    }

    public function testVorfall(): void
    {
        $team = new Team();
        $user = new User();
        $people = $this->createMock(VVTPersonenRepository::class);
        $people->method('findActiveByTeam')->willReturn(['p']);
        $cats = $this->createMock(VVTDatenkategorieRepository::class);
        $cats->method('findByTeam')->willReturn(['c']);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnMap([[VVTPersonen::class, $people], [VVTDatenkategorie::class, $cats]]);
        $incident = new Vorfall();
        $factory = $this->formFactoryExpecting(\App\Form\Type\VorfallType::class, $incident, ['personen' => ['p'], 'daten' => ['c'], 'extra' => 1]);
        $service = new VorfallService($em, $factory);

        $service->createForm($incident, $team, ['extra' => 1]);

        $new = $service->newVorfall($team, $user);
        $this->assertSame($team, $new->getTeam());
        $this->assertSame($user, $new->getUser());
        $this->assertNotEmpty($new->getNummer());

        $other = new User();
        $clone = $service->cloneVorfall($new, $other);
        $this->assertSame($new, $clone->getPrevious());
        $this->assertSame($other, $clone->getUser());
    }
}
