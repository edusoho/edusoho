<?php

namespace Tests\Unit\Activity\Job;

use AppBundle\Common\ReflectionUtils;
use Biz\Activity\Job\DeleteActivityJob;
use Biz\BaseTestCase;

class DeleteActivityJobTest extends BaseTestCase
{
    public function testExecuteLegacyJob()
    {
        $activityService = $this->mockBiz('Activity:ActivityService', [
            ['functionName' => 'deleteActivity', 'withParams' => [11]],
            ['functionName' => 'deleteActivity', 'withParams' => [12]],
        ]);

        $job = new DeleteActivityJob();
        ReflectionUtils::setProperty($job, 'biz', $this->biz);
        $job->args = ['ids' => [11, 12]];

        $job->execute();

        $activityService->shouldHaveReceived('deleteActivity')->with(11)->once();
        $activityService->shouldHaveReceived('deleteActivity')->with(12)->once();
    }
}
