<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Assessment;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Assessment\Assessment;
use Biz\User\UserException;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class AssessmentTest extends TestCase
{
    public function testSearchRejectsUserWhoCannotManageQuestionBank()
    {
        $questionBankService = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getQuestionBankByItemBankId', 'canManageBank'])
            ->getMock();
        $questionBankService->expects($this->once())
            ->method('getQuestionBankByItemBankId')
            ->with(3)
            ->willReturn(['id' => 10]);
        $questionBankService->expects($this->once())
            ->method('canManageBank')
            ->with(10)
            ->willReturn(false);

        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service'])
            ->getMock();
        $biz->method('service')->with('QuestionBank:QuestionBankService')->willReturn($questionBankService);

        $resource = new Assessment(
            $this->getMockBuilder(ContainerInterface::class)->getMock(),
            $biz
        );

        $this->expectException(UserException::class);
        $this->expectExceptionCode(UserException::PERMISSION_DENIED);

        $resource->search(new ApiRequest('/api/assessments', 'GET', ['itemBankId' => 3]));
    }
}
