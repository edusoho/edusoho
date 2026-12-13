<?php

namespace Tests\Unit\ApiBundle\Api\Resource\AssessmentExercise;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AssessmentExercise\AssessmentExercise;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class AssessmentExerciseTest extends TestCase
{
    public function testSearchReturnsCorrectPagingLimitAndOffset()
    {
        $resource = new AssessmentExercise($this->buildContainer(), $this->buildBiz());

        $result = $resource->search(new ApiRequest('/api/assessmentExercise', 'GET', [
            'exerciseId' => 1,
            'moduleId' => 2,
            'offset' => 0,
            'limit' => 10,
        ]));

        $this->assertEquals(21, $result['paging']['total']);
        $this->assertEquals(0, $result['paging']['offset']);
        $this->assertEquals(10, $result['paging']['limit']);
    }

    private function buildContainer()
    {
        return $this->getMockBuilder(ContainerInterface::class)->getMock();
    }

    private function buildBiz()
    {
        $services = [
            'ItemBankExercise:ExerciseService' => $this->buildExerciseService(),
            'ItemBankExercise:ExerciseModuleService' => $this->buildExerciseModuleService(),
            'ItemBankExercise:AssessmentExerciseService' => $this->buildAssessmentExerciseService(),
            'ItemBank:Assessment:AssessmentService' => $this->buildAssessmentService(),
            'ItemBank:Assessment:AssessmentGenerateRuleService' => $this->buildAssessmentGenerateRuleService(),
        ];

        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service', 'offsetGet'])
            ->getMock();
        $biz->method('service')->willReturnCallback(function ($alias) use ($services) {
            return isset($services[$alias]) ? $services[$alias] : null;
        });
        $biz->method('offsetGet')->with('user')->willReturn($this->buildCurrentUser());

        return $biz;
    }

    private function buildExerciseService()
    {
        $service = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['tryManageExercise'])
            ->getMock();
        $service->method('tryManageExercise')->with(1)->willReturn([
            'id' => 1,
            'questionBankId' => 1,
        ]);

        return $service;
    }

    private function buildExerciseModuleService()
    {
        $service = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['findByExerciseIdAndType'])
            ->getMock();
        $service->method('findByExerciseIdAndType')->willReturn([
            ['id' => 2],
        ]);

        return $service;
    }

    private function buildAssessmentExerciseService()
    {
        $service = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['count', 'search'])
            ->getMock();
        $service->method('count')->willReturn(21);
        $service->method('search')
            ->with(['moduleId' => 2], ['createdTime' => 'ASC', 'id' => 'ASC'], 0, 10)
            ->willReturn([
                [
                    'id' => 11,
                    'exerciseId' => 1,
                    'moduleId' => 2,
                    'assessmentId' => 5,
                ],
            ]);

        return $service;
    }

    private function buildAssessmentService()
    {
        $service = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['findAssessmentsByIds'])
            ->getMock();
        $service->method('findAssessmentsByIds')->with([5])->willReturn([
            [
                'id' => 5,
                'name' => 'test',
                'question_count' => 1,
                'total_score' => '2.0',
            ],
        ]);

        return $service;
    }

    private function buildAssessmentGenerateRuleService()
    {
        $service = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['findAssessmentGenerateRuleByAssessmentIds'])
            ->getMock();
        $service->method('findAssessmentGenerateRuleByAssessmentIds')->with([5])->willReturn([
            [
                'assessment_id' => 5,
                'num' => 1,
            ],
        ]);

        return $service;
    }

    private function buildCurrentUser()
    {
        $user = $this->getMockBuilder(CurrentUser::class)->getMock();
        $user->method('isLogin')->willReturn(true);
        $user->method('getId')->willReturn(1);

        return $user;
    }
}
