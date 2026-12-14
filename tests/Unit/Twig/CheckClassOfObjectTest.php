<?php

namespace App\Tests\Unit\Twig;

use App\Entity\Tom;
use App\Entity\User;
use App\Twig\CheckClassOfObject;
use PHPUnit\Framework\TestCase;

class CheckClassOfObjectTest extends TestCase
{
    public function testMatchesExactClassName(): void
    {
        $ext = new CheckClassOfObject();
        $this->assertTrue($ext->checkClass(new Tom(), Tom::class));
        $this->assertFalse($ext->checkClass(new Tom(), User::class));
    }

    public function testRegistersFunction(): void
    {
        $this->assertSame('checkClass', (new CheckClassOfObject())->getFunctions()[0]->getName());
    }
}
