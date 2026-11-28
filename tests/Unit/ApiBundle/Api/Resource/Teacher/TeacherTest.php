<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Teacher;

use ApiBundle\Api\Resource\Teacher\Teacher;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class TeacherTest extends TestCase
{
    public function testNonAdminCannotReceiveSensitiveTeacherFields()
    {
        $resource = $this->buildResource();
        $teachers = $resource->filterSensitiveFields([$this->buildTeacher()], $this->buildCurrentUser(false));

        foreach ($this->getSensitiveFields() as $field) {
            $this->assertArrayNotHasKey($field, $teachers[0]);
        }
        $this->assertSame('teacher', $teachers[0]['nickname']);
    }

    public function testAdminCanReceiveTeacherLoginInformation()
    {
        $resource = $this->buildResource();
        $teachers = $resource->filterSensitiveFields([$this->buildTeacher()], $this->buildCurrentUser(true));

        $this->assertSame('127.0.0.1', $teachers[0]['loginIp']);
        $this->assertSame(1234567890, $teachers[0]['loginTime']);
    }

    private function buildResource()
    {
        return new TestableTeacher(
            $this->getMockBuilder(ContainerInterface::class)->getMock(),
            $this->getMockBuilder(Biz::class)->disableOriginalConstructor()->getMock()
        );
    }

    private function buildCurrentUser($isAdmin)
    {
        $user = $this->getMockBuilder(CurrentUser::class)->getMock();
        $user->method('hasPermission')->with('admin_v2')->willReturn($isAdmin);

        return $user;
    }

    private function buildTeacher()
    {
        return array_merge([
            'id' => 1,
            'nickname' => 'teacher',
        ], array_fill_keys($this->getSensitiveFields(), 'sensitive'), [
            'loginIp' => '127.0.0.1',
            'loginTime' => 1234567890,
        ]);
    }

    private function getSensitiveFields()
    {
        return [
            'email', 'verifiedMobile', 'roles', 'locked', 'currentIp', 'loginIp', 'loginTime',
            'lastPasswordFailTime', 'approvalTime', 'token', 'havePayPassword', 'fingerPrintSetting',
        ];
    }
}

class TestableTeacher extends Teacher
{
    public function filterSensitiveFields($teachers, $currentUser)
    {
        return $this->filterSensitiveFieldsForNonAdmin($teachers, $currentUser);
    }
}
