<?php

namespace App\Tests\Unit\Service;

use App\Entity\Tom;
use App\Entity\User;
use App\Service\ApproveService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class ApproveServiceTest extends TestCase
{
    private function service(EntityManagerInterface $em): ApproveService
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn(string $id) => 'T:' . $id);

        return new ApproveService($em, $translator);
    }

    public function testUnapprovedEntryIsPublished(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist');
        $em->expects($this->once())->method('flush');
        $tom = (new Tom())->setApproved(false);
        $user = new User();

        $result = $this->service($em)->approve($tom, $user);

        $this->assertTrue($tom->getApproved());
        $this->assertSame($user, $tom->getApprovedBy());
        $this->assertTrue($result['status']);
        $this->assertFalse($result['clone']);
        $this->assertSame('T:element.published', $result['snack']);
    }

    public function testApprovedEntryIsClonedAsDraftAndOriginalDeactivated(): void
    {
        $persisted = [];
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(function ($o) use (&$persisted) {
            $persisted[] = $o;
        });
        $em->expects($this->once())->method('flush');
        $tom = (new Tom())->setApproved(true)->setApprovedBy(new User())->setActiv(1);

        $result = $this->service($em)->approve($tom, new User());

        $this->assertCount(2, $persisted);
        $clone = $persisted[0];
        $this->assertNotSame($tom, $clone);
        $this->assertSame($tom, $clone->getPrevious());
        $this->assertFalse($clone->getApproved());
        $this->assertNull($clone->getApprovedBy());
        $this->assertSame(0, $tom->getActiv());
        $this->assertTrue($result['clone']);
        $this->assertSame('T:element.unpublished', $result['snack']);
    }

    public function testFlushFailureIsReportedAsError(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('flush')->willThrowException(new \RuntimeException('db down'));

        $result = $this->service($em)->approve((new Tom())->setApproved(false), new User());

        $this->assertFalse($result['status']);
        $this->assertSame('T:element.error', $result['snack']);
    }
}
