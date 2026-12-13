<?php

namespace Tests\Unit\ItemBankExercise\Event;

use Biz\BaseTestCase;
use Biz\ItemBankExercise\Event\ExerciseBindEventSubscriber;
use Codeages\Biz\Framework\Event\Event;

class ExerciseBindEventSubscriberTest extends BaseTestCase
{
    /**
     * 当用户已经是 exercise 的 student(joinedChannel = buy_join/free_join,不是 bind_join),
     * 加入绑定该 exercise 的班级后,该 student 记录的 deadline 应该被刷新为班级 expiryValue。
     *
     * 之前 updateMemberExpiredTime 的过滤是 joinedChannel='bind_join',导致 buy_join/free_join
     * 现有成员的 deadline 永远不会被刷,bug 由此而来。
     */
    public function testOnExerciseBindAddStudent_refreshesBuyJoinStudentDeadline()
    {
        $this->mockBuyJoinStudentMember();
        $this->mockClassroomService();
        $this->mockExerciseService();

        $subscriber = new ExerciseBindEventSubscriber($this->biz);
        $event = new Event([
            'userIds' => [18748],
            'bindId' => 267,
            'bindType' => 'classroom',
        ]);

        $subscriber->onExerciseBindAddStudent($event);

        $member = $this->getExerciseMemberDao()->get(870);
        $this->assertNotNull($member, 'jerry 的 exercise member 记录应仍在');
        $this->assertEquals(1782662399, $member['deadline'], 'buy_join student 的 deadline 应被刷为班级 expiryValue');
    }

    protected function mockBuyJoinStudentMember()
    {
        $this->getExerciseMemberDao()->create([
            'id' => 870,
            'exerciseId' => 70,
            'questionBankId' => 1,
            'userId' => 18748,
            'role' => 'student',
            'joinedChannel' => 'buy_join',
            'deadline' => 0,
        ]);
    }

    protected function mockClassroomService()
    {
        $this->mockBiz('Classroom:ClassroomService', [
            [
                'functionName' => 'getClassroom',
                'withParams' => [267],
                'returnValue' => [
                    'id' => 267,
                    'expiryMode' => 'date',
                    'expiryValue' => 1782662399,
                ],
            ],
            [
                'functionName' => 'searchClassrooms',
                'returnValue' => [],
            ],
            [
                'functionName' => 'searchMembers',
                'returnValue' => [],
            ],
        ]);
    }

    protected function mockExerciseService()
    {
        $this->mockBiz('ItemBankExercise:ExerciseService', [
            [
                'functionName' => 'findBindExercise',
                'withParams' => ['classroom', 267],
                'returnValue' => [
                    ['id' => 52, 'itemBankExerciseId' => 70, 'bindId' => 267, 'bindType' => 'classroom'],
                ],
            ],
            [
                'functionName' => 'get',
                'withParams' => [70],
                'returnValue' => [
                    'id' => 70,
                    'questionBankId' => 1,
                ],
            ],
            [
                'functionName' => 'findBindExerciseByIds',
                'returnValue' => [
                    ['id' => 52, 'itemBankExerciseId' => 70, 'bindId' => 267, 'bindType' => 'classroom'],
                ],
            ],
            [
                'functionName' => 'findExerciseAutoJoinRecordByUserIdsAndExerciseId',
                'returnValue' => [],
            ],
            [
                'functionName' => 'batchCreateExerciseAutoJoinRecord',
                'returnValue' => null,
            ],
        ]);
    }

    protected function getExerciseMemberDao()
    {
        return $this->createDao('ItemBankExercise:ExerciseMemberDao');
    }
}
