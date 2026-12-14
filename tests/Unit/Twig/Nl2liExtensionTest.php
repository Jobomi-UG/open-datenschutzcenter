<?php

namespace App\Tests\Unit\Twig;

use App\Twig\Nl2liExtension;
use PHPUnit\Framework\TestCase;

class Nl2liExtensionTest extends TestCase
{
    public function testNl2liWrapsEachLine(): void
    {
        $this->assertSame('<li>a</li><li>b</li><li>c</li>', (new Nl2liExtension())->nl2li("a\nb\nc"));
    }

    public function testSingleLineAndEmptyString(): void
    {
        $ext = new Nl2liExtension();
        $this->assertSame('<li>a</li>', $ext->nl2li('a'));
        $this->assertSame('<li></li>', $ext->nl2li(''));
    }

    public function testRegistersFilterAndFunction(): void
    {
        $ext = new Nl2liExtension();
        $filters = $ext->getFilters();
        $this->assertSame('nl2li', $filters[0]->getName());
        $this->assertSame(['html'], $filters[0]->getSafe(new \Twig\Node\Node()));
        $this->assertSame('nl2li', $ext->getFunctions()[0]->getName());
    }
}
