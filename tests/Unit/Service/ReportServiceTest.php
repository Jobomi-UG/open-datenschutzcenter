<?php

namespace App\Tests\Unit\Service;

use App\Entity\Team;
use App\Service\ReportService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class ReportServiceTest extends TestCase
{
    public function testNewReport(): void
    {
        $team = new Team();
        $report = (new ReportService($this->createMock(EntityManagerInterface::class)))->newReport($team);

        $this->assertSame($team, $report->getTeam());
        $this->assertSame(1, $report->getActiv());
        $this->assertNotNull($report->getCreatedAt());
    }
}
