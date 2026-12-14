<?php

namespace App\Tests\Unit\Service;

use App\Entity\Tom;
use App\Entity\User;
use App\Service\DisableService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class DisableServiceTest extends TestCase
{
    private function service(?EntityManagerInterface $em = null): DisableService
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn(string $id) => 'T:' . $id);

        return new DisableService($em ?? $this->createMock(EntityManagerInterface::class), $translator);
    }

    public function testActiveEntryIsDisabled(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $tom = (new Tom())->setActiv(1);
        $user = new User();
        $em->expects($this->once())->method('persist')->with($tom);
        $em->expects($this->once())->method('flush');

        $result = $this->service($em)->disable($tom, $user);

        $this->assertSame(2, $tom->getActiv());
        $this->assertSame($user, $tom->getApprovedBy());
        $this->assertSame(['status' => true, 'snack' => 'T:deleted'], $result);
    }

    public function testDisabledEntryIsRestored(): void
    {
        $tom = (new Tom())->setActiv(2);
        $user = new User();

        $result = $this->service()->disable($tom, $user);

        $this->assertSame(1, $tom->getActiv());
        $this->assertSame($user, $tom->getApprovedBy());
        $this->assertSame(['status' => true, 'snack' => 'T:restored'], $result);
    }
}
