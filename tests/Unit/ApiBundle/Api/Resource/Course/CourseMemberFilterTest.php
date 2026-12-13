<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Course;

use ApiBundle\Api\Resource\Course\CourseMemberFilter;
use PHPUnit\Framework\TestCase;

class CourseMemberFilterTest extends TestCase
{
    public function testPublicIdentityFieldsArePreserved()
    {
        $property = new \ReflectionProperty(CourseMemberFilter::class, 'publicFields');
        $property->setAccessible(true);
        $fields = $property->getValue(new CourseMemberFilter());

        $this->assertContains('assistantName', $fields);
        $this->assertContains('assistantAvatar', $fields);
    }
}
