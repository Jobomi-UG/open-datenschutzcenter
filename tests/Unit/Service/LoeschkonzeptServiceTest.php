<?php

namespace App\Tests\Unit\Service;

use App\Entity\Loeschkonzept;
use App\Entity\Team;
use App\Entity\User;
use App\Entity\VVTDatenkategorie;
use App\Repository\VVTDatenkategorieRepository;
use App\Service\LoeschkonzeptService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

class LoeschkonzeptServiceTest extends TestCase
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

    public function testLoeschkonzept(): void
    {
        $team = new Team();
        $user = new User();
        $repo = $this->createMock(VVTDatenkategorieRepository::class);
        $repo->method('findByTeam')->with($team)->willReturn(['cat']);
        $concept = new Loeschkonzept();
        $factory = $this->formFactoryExpecting(\App\Form\Type\LoeschkonzeptType::class, $concept, ['vvtdatenkategories' => ['cat']]);
        $service = new LoeschkonzeptService($this->emWithRepo(VVTDatenkategorie::class, $repo), $factory);

        $this->assertInstanceOf(FormInterface::class, $service->createForm($concept, $team));

        $new = $service->newLoeschkonzept($team, $user);
        $this->assertSame($team, $new->getTeam());
        $this->assertSame($user, $new->getUser());

        $clone = $service->cloneLoeschkonzept($new);
        $this->assertNotSame($new, $clone);
        $this->assertSame($new, $clone->getPrevious());
    }
}
