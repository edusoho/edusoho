<?php

namespace Tests\Unit\AppBundle\Command;

use AppBundle\Command\TechSupportFixExerciseDeadlineCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class TechSupportFixExerciseDeadlineCommandTest extends TestCase
{
    public function testExecuteWhenDryRunThenDoesNotUpdateDeadline()
    {
        $logger = new FakeLogger();
        $exerciseMemberService = new FakeExerciseMemberService([
            [
                'id' => 11,
                'userId' => 22,
                'exerciseId' => 33,
                'deadline' => 0,
                'joinedChannel' => 'bind_join',
                'createdTime' => 1,
            ],
            [
                'id' => 12,
                'userId' => 23,
                'exerciseId' => 33,
                'deadline' => 0,
                'joinedChannel' => 'bind_join',
                'createdTime' => 2,
            ],
            [
                'id' => 13,
                'userId' => 24,
                'exerciseId' => 34,
                'deadline' => 0,
                'joinedChannel' => 'bind_join',
                'createdTime' => 3,
            ],
        ]);
        $command = new TestableTechSupportFixExerciseDeadlineCommand(
            $exerciseMemberService,
            new FakeExerciseService([
                33 => [
                    ['bindType' => 'classroom', 'bindId' => 44],
                    ['bindType' => 'classroom', 'bindId' => 45],
                    ['bindType' => 'classroom', 'bindId' => 46],
                ],
            ]),
            new FakeExerciseDeadlineClassroomService([
                44 => ['id' => 44, 'title' => '测试班级', 'expiryMode' => 'date', 'expiryValue' => 1893427200],
                45 => ['id' => 45, 'title' => '测试班级2', 'expiryMode' => 'date', 'expiryValue' => 1893513600],
                46 => ['id' => 46, 'title' => '测试班级3', 'expiryMode' => 'date', 'expiryValue' => 1893600000],
            ], [
                22 => [
                    ['classroomId' => 44, 'userId' => 22, 'deadline' => 1893427200],
                    ['classroomId' => 46, 'userId' => 22, 'deadline' => 1893600000],
                ],
                23 => [
                    ['classroomId' => 45, 'userId' => 23, 'deadline' => 1893513600],
                ],
            ]),
            $logger
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute(['exerciseId' => 33]);

        $this->assertSame(0, $exitCode);
        $this->assertSame(1, $exerciseMemberService->searchCount);
        $this->assertSame([], $exerciseMemberService->batchUpdateMembersCalls);
        $this->assertContains('处理进度: 1/2', $logger->messages);
        $this->assertContains('处理进度: 2/2', $logger->messages);
        $this->assertContains('当前未加 --real，不会真正修复 deadline。', $logger->messages);
    }

    public function testExecuteWhenRealThenUpdateDeadline()
    {
        $logger = new FakeLogger();
        $exerciseMemberService = new FakeExerciseMemberService([
            [
                'id' => 11,
                'userId' => 22,
                'exerciseId' => 33,
                'deadline' => 0,
                'joinedChannel' => 'bind_join',
                'createdTime' => 1,
            ],
            [
                'id' => 12,
                'userId' => 23,
                'exerciseId' => 33,
                'deadline' => 0,
                'joinedChannel' => 'bind_join',
                'createdTime' => 2,
            ],
            [
                'id' => 13,
                'userId' => 24,
                'exerciseId' => 34,
                'deadline' => 0,
                'joinedChannel' => 'bind_join',
                'createdTime' => 3,
            ],
        ]);
        $command = new TestableTechSupportFixExerciseDeadlineCommand(
            $exerciseMemberService,
            new FakeExerciseService([
                33 => [
                    ['bindType' => 'classroom', 'bindId' => 44],
                    ['bindType' => 'classroom', 'bindId' => 45],
                    ['bindType' => 'classroom', 'bindId' => 46],
                ],
            ]),
            new FakeExerciseDeadlineClassroomService([
                44 => ['id' => 44, 'title' => '测试班级', 'expiryMode' => 'date', 'expiryValue' => 1893427200],
                45 => ['id' => 45, 'title' => '测试班级2', 'expiryMode' => 'date', 'expiryValue' => 1893513600],
                46 => ['id' => 46, 'title' => '测试班级3', 'expiryMode' => 'date', 'expiryValue' => 1893600000],
            ], [
                22 => [
                    ['classroomId' => 44, 'userId' => 22, 'deadline' => 1893427200],
                    ['classroomId' => 46, 'userId' => 22, 'deadline' => 1893600000],
                ],
                23 => [
                    ['classroomId' => 45, 'userId' => 23, 'deadline' => 1893513600],
                ],
            ]),
            $logger
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute(['exerciseId' => 33, '--real' => true]);

        $this->assertSame(0, $exitCode);
        $this->assertSame([
            [11 => ['deadline' => 1893600000]],
            [12 => ['deadline' => 1893513600]],
        ], $exerciseMemberService->batchUpdateMembersCalls);
        $this->assertContains('待修复学员: member_id=11, user_id=22, exercise_id=33, classroom_id=46 (测试班级3), old_deadline=0, new_deadline=1893600000', $logger->messages);
        $this->assertContains('member_id=11 修复成功', $logger->messages);
        $this->assertContains('member_id=12 修复成功', $logger->messages);
        $this->assertContains('修复完成，共处理 2/2 条记录，成功更新 2 条记录', $logger->messages);
    }

    public function testExecuteWhenNoAffectedMembersThenSkipUpdate()
    {
        $logger = new FakeLogger();
        $exerciseMemberService = new FakeExerciseMemberService([]);
        $command = new TestableTechSupportFixExerciseDeadlineCommand(
            $exerciseMemberService,
            new FakeExerciseService([]),
            new FakeExerciseDeadlineClassroomService([]),
            $logger
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute(['exerciseId' => 33, '--real' => true]);

        $this->assertSame(0, $exitCode);
        $this->assertSame(0, $exerciseMemberService->searchCount);
        $this->assertSame([], $exerciseMemberService->batchUpdateMembersCalls);
        $this->assertContains('题库练习 #33 没有需要修复的学员', $logger->messages);
    }
}

class TestableTechSupportFixExerciseDeadlineCommand extends TechSupportFixExerciseDeadlineCommand
{
    private $exerciseMemberService;

    private $exerciseService;

    private $classroomService;

    private $logger;

    public function __construct(
        FakeExerciseMemberService $exerciseMemberService,
        FakeExerciseService $exerciseService,
        FakeExerciseDeadlineClassroomService $classroomService,
        FakeLogger $logger
    )
    {
        parent::__construct();
        $this->exerciseMemberService = $exerciseMemberService;
        $this->exerciseService = $exerciseService;
        $this->classroomService = $classroomService;
        $this->logger = $logger;
    }

    protected function initServiceKernel()
    {
    }

    protected function getExerciseMemberService()
    {
        return $this->exerciseMemberService;
    }

    protected function getExerciseService()
    {
        return $this->exerciseService;
    }

    protected function getClassroomService()
    {
        return $this->classroomService;
    }

    protected function getLogger()
    {
        return $this->logger;
    }
}

class FakeExerciseMemberService
{
    private $members = [];

    public $searchCount = 0;

    public $batchUpdateMembersCalls = [];

    public function __construct(array $members)
    {
        foreach ($members as $member) {
            $this->members[$member['id']] = $member;
        }
    }

    public function count($conditions)
    {
        return count($this->filterMembers($conditions));
    }

    public function search($conditions, $orderBy, $start, $limit, $columns = [])
    {
        ++$this->searchCount;
        if (isset($conditions['id'])) {
            return empty($this->members[$conditions['id']]) ? [] : [$this->members[$conditions['id']]];
        }

        return array_slice($this->filterMembers($conditions), $start, $limit);
    }

    public function batchUpdateMembers($updateFields)
    {
        $this->batchUpdateMembersCalls[] = $updateFields;
        foreach ($updateFields as $id => $fields) {
            $this->members[$id] = array_merge($this->members[$id], $fields);
        }
    }

    private function filterMembers($conditions)
    {
        $excludeIds = empty($conditions['excludeIds']) ? [] : $conditions['excludeIds'];
        $members = [];
        foreach ($this->members as $member) {
            if (!empty($conditions['exerciseId']) && $member['exerciseId'] != $conditions['exerciseId']) {
                continue;
            }
            if (!empty($conditions['joinedChannel']) && $member['joinedChannel'] != $conditions['joinedChannel']) {
                continue;
            }
            if (isset($conditions['deadlineLessThen']) && $member['deadline'] > $conditions['deadlineLessThen']) {
                continue;
            }
            if (in_array($member['id'], $excludeIds)) {
                continue;
            }

            $members[] = $member;
        }

        return $members;
    }
}

class FakeExerciseService
{
    private $exerciseBinds;

    public function __construct(array $exerciseBinds)
    {
        $this->exerciseBinds = $exerciseBinds;
    }

    public function findExerciseBindByExerciseId($exerciseId)
    {
        return empty($this->exerciseBinds[$exerciseId]) ? [] : $this->exerciseBinds[$exerciseId];
    }
}

class FakeExerciseDeadlineClassroomService
{
    private $classrooms;

    private $members;

    public function __construct(array $classrooms, array $members = [])
    {
        $this->classrooms = $classrooms;
        $this->members = $members;
    }

    public function getClassroom($id)
    {
        return empty($this->classrooms[$id]) ? null : $this->classrooms[$id];
    }

    public function findMembersByUserIdAndClassroomIds($userId, $classroomIds)
    {
        if (empty($this->members[$userId])) {
            return [];
        }

        return array_values(array_filter($this->members[$userId], function ($member) use ($classroomIds) {
            return in_array($member['classroomId'], $classroomIds);
        }));
    }
}

class FakeLogger
{
    public $messages = [];

    public function info($message, array $context = [])
    {
        $this->messages[] = $message;
    }

    public function warning($message, array $context = [])
    {
        $this->messages[] = $message;
    }
}
