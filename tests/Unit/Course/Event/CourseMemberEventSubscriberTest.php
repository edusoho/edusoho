<?php

namespace Tests\Unit\Course\Event;

use Biz\Course\Event\CourseMemberEventSubscriber;
use Biz\BaseTestCase;

class CourseMemberEventSubscriberTest extends BaseTestCase
{
    public function testCourseTaskFinishShouldRefreshCourseMemberLearningDataBeforeOtherSubscribers()
    {
        $events = CourseMemberEventSubscriber::getSubscribedEvents();

        $this->assertEquals(['onTaskFinish', 100], $events['course.task.finish']);
        $this->assertEquals(['onLessonOptionalChange', 100], $events['course.lesson.setOptional']);
    }
}
