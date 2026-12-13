<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Course;

use ApiBundle\Api\Resource\Course\CourseMember;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class CourseMemberTest extends TestCase
{
    public function testFormatJoinedChannelTextInEnglish()
    {
        $resource = $this->createResource('Add');

        $this->assertSame('admin Add', $resource->formatJoinedChannelTextForTest('admin'));
    }

    public function testFormatJoinedChannelTextInChinese()
    {
        $resource = $this->createResource('添加');

        $this->assertSame('admin 添加', $resource->formatJoinedChannelTextForTest('admin'));
    }

    private function createResource($translatedAdd)
    {
        return new TestableCourseMember(
            $this->getMockBuilder(ContainerInterface::class)->getMock(),
            $this->getMockBuilder(Biz::class)->disableOriginalConstructor()->getMock(),
            $translatedAdd
        );
    }
}

class TestableCourseMember extends CourseMember
{
    private $translatedAdd;

    public function __construct(ContainerInterface $container, Biz $biz, $translatedAdd)
    {
        parent::__construct($container, $biz);
        $this->translatedAdd = $translatedAdd;
    }

    public function formatJoinedChannelTextForTest($nickname)
    {
        return $this->formatJoinedChannelText($nickname);
    }

    protected function trans($message, $arguments = [], $domain = null, $locale = null)
    {
        TestCase::assertSame('course.members_manage.official_student.add', $message);

        return $this->translatedAdd;
    }
}
