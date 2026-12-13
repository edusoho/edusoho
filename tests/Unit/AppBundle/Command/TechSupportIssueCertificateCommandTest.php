<?php

namespace Tests\Unit\AppBundle\Command;

use AppBundle\Command\TechSupportIssueCertificateCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class TechSupportIssueCertificateCommandTest extends TestCase
{
    public function testExecuteWhenRealAndEligibleThenAutoIssueCertificate()
    {
        $recordService = new FakeRecordService();
        $command = new TestableTechSupportIssueCertificateCommand(
            ['id' => 84, 'status' => 'published', 'targetType' => 'course', 'targetId' => 106],
            ['id' => 106, 'compulsoryTaskNum' => 60],
            [
                81024 => [
                    'userId' => 81024,
                    'role' => 'student',
                    'finishedTime' => time(),
                    'learnedCompulsoryTaskNum' => 60,
                ],
            ],
            $recordService
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute([
            'certificateId' => 84,
            'userIds' => '81024',
            '--real' => true,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertSame([[84, [81024]]], $recordService->calls);
        $this->assertContains('已调用证书发放服务', $tester->getDisplay());
    }

    public function testExecuteWhenDryRunThenDoesNotAutoIssueCertificate()
    {
        $recordService = new FakeRecordService();
        $command = new TestableTechSupportIssueCertificateCommand(
            ['id' => 84, 'status' => 'published', 'targetType' => 'course', 'targetId' => 106],
            ['id' => 106, 'compulsoryTaskNum' => 60],
            [
                81024 => [
                    'userId' => 81024,
                    'role' => 'student',
                    'finishedTime' => time(),
                    'learnedCompulsoryTaskNum' => 60,
                ],
            ],
            $recordService
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute([
            'certificateId' => 84,
            'userIds' => '81024',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertSame([], $recordService->calls);
        $this->assertContains('预检查通过', $tester->getDisplay());
    }

    public function testExecuteWhenMemberIsNotFinishedThenSkipUser()
    {
        $recordService = new FakeRecordService();
        $command = new TestableTechSupportIssueCertificateCommand(
            ['id' => 84, 'status' => 'published', 'targetType' => 'course', 'targetId' => 106],
            ['id' => 106, 'compulsoryTaskNum' => 60],
            [
                81024 => [
                    'userId' => 81024,
                    'role' => 'student',
                    'finishedTime' => 0,
                    'learnedCompulsoryTaskNum' => 60,
                ],
            ],
            $recordService
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute([
            'certificateId' => 84,
            'userIds' => '81024',
            '--real' => true,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertSame([], $recordService->calls);
        $this->assertContains('没有符合补发条件的用户', $tester->getDisplay());
    }
}

class TestableTechSupportIssueCertificateCommand extends TechSupportIssueCertificateCommand
{
    private $certificate;

    private $course;

    private $members;

    private $recordService;

    public function __construct($certificate, $course, array $members, FakeRecordService $recordService)
    {
        parent::__construct();
        $this->certificate = $certificate;
        $this->course = $course;
        $this->members = $members;
        $this->recordService = $recordService;
    }

    protected function initServiceKernel()
    {
    }

    protected function getCertificateService()
    {
        return new FakeCertificateService($this->certificate);
    }

    protected function getCourseService()
    {
        return new FakeCourseService($this->course);
    }

    protected function getCourseMemberService()
    {
        return new FakeCourseMemberService($this->members);
    }

    protected function getRecordService()
    {
        return $this->recordService;
    }
}

class FakeCertificateService
{
    private $certificate;

    public function __construct($certificate)
    {
        $this->certificate = $certificate;
    }

    public function get($id)
    {
        return $this->certificate;
    }
}

class FakeCourseService
{
    private $course;

    public function __construct($course)
    {
        $this->course = $course;
    }

    public function getCourse($id)
    {
        return $this->course;
    }
}

class FakeCourseMemberService
{
    private $members;

    public function __construct(array $members)
    {
        $this->members = $members;
    }

    public function getCourseMember($courseId, $userId)
    {
        return empty($this->members[$userId]) ? null : $this->members[$userId];
    }
}

class FakeRecordService
{
    public $calls = [];

    public function autoIssueCertificates($certificateId, $userIds)
    {
        $this->calls[] = [$certificateId, $userIds];

        return true;
    }
}
