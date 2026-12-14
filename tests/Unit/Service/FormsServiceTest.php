<?php

namespace App\Tests\Unit\Service;

use App\Entity\AuditTomAbteilung;
use App\Entity\Forms;
use App\Entity\Produkte;
use App\Entity\Team;
use App\Entity\User;
use App\Service\CurrentTeamService;
use App\Service\FormsService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

class FormsServiceTest extends TestCase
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

    public function testForms(): void
    {
        $team = new Team();
        $user = new User();
        $deps = $this->createMock(EntityRepository::class);
        $deps->method('findBy')->with(['team' => $team, 'activ' => true])->willReturn(['x']);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnMap([[AuditTomAbteilung::class, $deps], [Produkte::class, $deps]]);
        $forms = new Forms();
        $factory = $this->formFactoryExpecting(\App\Form\Type\FormsType::class, $forms, ['products' => ['x'], 'departments' => ['x']]);
        $current = $this->createMock(CurrentTeamService::class);
        $current->method('getCurrentTeam')->with($user)->willReturn($team);
        $service = new FormsService($em, $factory, $current);

        $service->createForm($forms, $team);

        $new = $service->newForm($user);
        $this->assertSame($team, $new->getTeam());
        $this->assertSame($user, $new->getUser());
        $this->assertSame(0, $new->getStatus());

        $clone = $service->cloneForms($new, new User());
        $this->assertSame($new, $clone->getPrevious());
    }
}
