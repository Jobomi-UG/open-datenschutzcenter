<?php

namespace App\Tests\Unit\Service;

use App\Entity\Team;
use App\Entity\User;
use App\Service\TaskService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class TaskServiceTest extends TestCase
{
    public function testNewTask(): void
    {
        $team = new Team();
        $user = new User();
        $task = (new TaskService($this->createMock(EntityManagerInterface::class)))->newTask($team, $user);

        $this->assertSame($team, $task->getTeam());
        $this->assertSame($user, $task->getUser());
        $this->assertFalse($task->getDone());
    }
}
