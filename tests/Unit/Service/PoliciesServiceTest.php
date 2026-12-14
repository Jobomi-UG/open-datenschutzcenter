<?php

namespace App\Tests\Unit\Service;

use App\Entity\Policies;
use App\Entity\Team;
use App\Entity\User;
use App\Repository\VVTDatenkategorieRepository;
use App\Repository\VVTPersonenRepository;
use App\Repository\VVTRepository;
use App\Service\PoliciesService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;

class PoliciesServiceTest extends TestCase
{
    /** @dataProvider disabledOptions */
    public function testPoliciesCreateFormLoadsProcessesDependingOnDisabled(array $options, string $expectedRepoMethod): void
    {
        $team = new Team();
        $processes = $this->createMock(VVTRepository::class);
        $processes->expects($this->once())->method($expectedRepoMethod)->with($team)->willReturn(['proc']);
        $people = $this->createMock(VVTPersonenRepository::class);
        $people->method('findActiveByTeam')->willReturn(['p']);
        $cats = $this->createMock(VVTDatenkategorieRepository::class);
        $cats->method('findByTeam')->willReturn(['c']);
        $policy = new Policies();
        $factory = $this->createMock(FormFactoryInterface::class);
        $factory->expects($this->once())->method('create')->with(
            \App\Form\Type\PolicyType::class,
            $policy,
            $this->callback(fn(array $o) => $o['processes'] === ['proc'] && $o['personen'] === ['p'] && $o['kategorien'] === ['c'])
        );

        (new PoliciesService($factory, $processes, $people, $cats))->createForm($policy, $team, $options);
    }

    public function disabledOptions(): array
    {
        return [
            'enabled form' => [[], 'findActiveByTeam'],
            'disabled form' => [['disabled' => true], 'findAllByTeam'],
        ];
    }

    public function testPoliciesNewAndClone(): void
    {
        $service = new PoliciesService(
            $this->createMock(FormFactoryInterface::class),
            $this->createMock(VVTRepository::class),
            $this->createMock(VVTPersonenRepository::class),
            $this->createMock(VVTDatenkategorieRepository::class),
        );
        $team = new Team();
        $user = new User();

        $policy = $service->newPolicy($team, $user);
        $this->assertSame($team, $policy->getTeam());
        $this->assertSame($user, $policy->getUser());

        $policy->setApproved(true)->setApprovedBy($user);
        $clone = $service->clonePolicy($policy, new User());
        $this->assertSame($policy, $clone->getPrevious());
        $this->assertFalse($clone->getApproved());
        $this->assertNull($clone->getApprovedBy());
    }
}
