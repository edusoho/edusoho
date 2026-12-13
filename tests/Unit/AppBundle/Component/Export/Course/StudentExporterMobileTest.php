<?php

namespace Tests\Unit\AppBundle\Component\Export\Course;

use AppBundle\Component\Export\Course\StudentExporter;
use Biz\Activity\Service\ActivityService;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\LearningDataAnalysisService;
use Biz\Course\Service\MemberService;
use Biz\Course\Service\ThreadService;
use Biz\InfoSecurity\Service\Impl\MobileMaskServiceImpl;
use Biz\User\Service\UserFieldService;
use Biz\User\Service\UserService;
use Biz\Visualization\Service\CoursePlanLearnDataDailyStatisticsService;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Translation\TranslatorInterface;

class StudentExporterMobileTest extends TestCase
{
    /**
     * @dataProvider mobileVisibilityProvider
     */
    public function testStudentExportRespectsMobileVisibility($canViewMobile, $mobile, $expected)
    {
        $exporter = $this->createExporter($canViewMobile, $mobile);

        $rows = $exporter->getContent(0, 20);
        $titles = $exporter->getTitles();
        $mobileColumn = array_search('user.fields.mobile_label', $titles, true);

        $this->assertNotFalse($mobileColumn);
        $this->assertCount(1, $rows);
        $this->assertCount(count($titles), $rows[0]);
        $this->assertSame($expected, $rows[0][$mobileColumn]);
        $this->assertSame('student', $rows[0][0]);
        $this->assertSame('company', $rows[0][$mobileColumn + 1]);
        $this->assertSame("custom-value\t", end($rows[0]));
        if (!$canViewMobile && !empty($mobile)) {
            $this->assertNotContains($mobile, $rows[0]);
        }
    }

    public function mobileVisibilityProvider()
    {
        return [
            'restricted teacher' => [false, '13800138000', '138****8000'],
            'allowed viewer' => [true, '13800138000', '13800138000'],
            'restricted empty mobile' => [false, '', '-'],
            'allowed empty mobile' => [true, '', '-'],
        ];
    }

    private function createExporter($canViewMobile, $mobile)
    {
        $members = [[
            'userId' => 2,
            'courseId' => 1,
            'createdTime' => 1,
            'learnedCompulsoryTaskNum' => 0,
            'threadCount' => 0,
            'deadline' => 0,
            'startLearnTime' => 0,
            'joinedChannel' => 'free_join',
        ]];
        $profile = [
            'mobile' => $mobile,
            'truename' => 'student-name',
            'gender' => 'secret',
            'qq' => '',
            'weixin' => '',
            'company' => 'company',
            'job' => '',
            'weibo' => '',
            'textField1' => 'custom-value',
        ];
        $mobileMaskService = $this->getMockBuilder(MobileMaskServiceImpl::class)
            ->disableOriginalConstructor()
            ->setMethods(['canViewMobile'])
            ->getMock();
        $mobileMaskService->method('canViewMobile')->willReturn($canViewMobile);

        $services = [
            'Course:CourseService' => $this->mockService(CourseService::class, [
                'getCourse' => ['id' => 1, 'compulsoryTaskNum' => 0],
            ]),
            'Course:MemberService' => $this->mockService(MemberService::class, ['searchMembers' => $members]),
            'Course:ThreadService' => $this->mockService(ThreadService::class, ['fillThreadCounts' => $members]),
            'User:UserService' => $this->mockService(UserService::class, [
                'findUsersByIds' => [2 => ['nickname' => 'student', 'email' => 'student@example.test', 'title' => '']],
                'findUserProfilesByIds' => [2 => $profile],
            ]),
            'Course:LearningDataAnalysisService' => $this->mockService(LearningDataAnalysisService::class, [
                'makeProgress' => ['percent' => 0],
            ]),
            'Visualization:CoursePlanLearnDataDailyStatisticsService' => $this->mockService(CoursePlanLearnDataDailyStatisticsService::class, [
                'sumLearnedTimeByConditions' => 0,
            ]),
            'User:UserFieldService' => $this->mockService(UserFieldService::class, [
                'getEnabledFieldsOrderBySeq' => [['fieldName' => 'textField1', 'title' => 'custom-field']],
            ]),
            'Activity:ActivityService' => $this->mockService(ActivityService::class, [
                'count' => 0,
                'findActivitiesByCourseIdAndType' => [],
            ]),
            'InfoSecurity:MobileMaskService' => $mobileMaskService,
        ];
        $biz = $this->getMockBuilder(Biz::class)->disableOriginalConstructor()->setMethods(['service'])->getMock();
        $biz->method('service')->willReturnCallback(function ($alias) use ($services) {
            return $services[$alias];
        });
        $translator = $this->getMockBuilder(TranslatorInterface::class)->getMock();
        $translator->method('trans')->willReturnArgument(0);
        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $container->method('get')->willReturnMap([['biz', 1, $biz], ['translator', 1, $translator]]);

        return new StudentExporter($container, ['courseId' => 1, 'courseSetId' => 2]);
    }

    private function mockService($class, array $responses)
    {
        $service = $this->getMockBuilder($class)->getMock();
        foreach ($responses as $method => $response) {
            $service->method($method)->willReturn($response);
        }

        return $service;
    }
}
