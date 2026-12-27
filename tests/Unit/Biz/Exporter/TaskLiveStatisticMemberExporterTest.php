<?php

namespace Tests\Unit\Biz\Exporter;

use Biz\Activity\Service\ActivityService;
use Biz\Course\Service\StudentLearningDataService;
use Biz\Exporter\TaskLiveStatisticMemberExporter;
use Biz\LiveStatistics\Dao\Impl\LiveMemberStatisticsDaoImpl;
use Biz\LiveStatistics\Service\Impl\LiveCloudStatisticsServiceImpl;
use Biz\User\Service\UserService;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\Framework\Dao\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

class TaskLiveStatisticMemberExporterTest extends TestCase
{
    public function statisticsSchemas()
    {
        return ['install' => [false], 'migration' => [true]];
    }

    /**
     * @dataProvider statisticsSchemas
     */
    public function testExportUsesLiveAndCourseRoster($hasCourseId)
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => Connection::class]);
        $db->exec('CREATE TABLE live_statistics_member_data (
            liveId INTEGER, userId INTEGER, firstEnterTime INTEGER, watchDuration INTEGER,
            checkinNum INTEGER, chatNum INTEGER, answerNum INTEGER
        )');
        if ($hasCourseId) {
            $db->exec('ALTER TABLE live_statistics_member_data ADD courseId INTEGER DEFAULT 0');
        }
        $db->exec('INSERT INTO live_statistics_member_data (liveId, userId, firstEnterTime, watchDuration, checkinNum, chatNum, answerNum)
            VALUES (8, 2, 100, 150, 1, 3, 4), (9, 1, 100, 600, 2, 5, 6), (8, 3, 100, 300, 2, 5, 6)');
        $dao = new LiveMemberStatisticsDaoImpl(new Biz(['db' => $db]));
        $activity = $this->createMock(ActivityService::class);
        $activity->method('getActivity')->willReturn([
            'fromCourseId' => 7, 'startTime' => 100, 'endTime' => 700,
            'ext' => ['liveId' => 8, 'liveStartTime' => 100, 'liveEndTime' => 700, 'cloudStatisticData' => ['checkinNum' => 2]],
        ]);
        $students = $this->createMock(StudentLearningDataService::class);
        $students->expects($this->once())->method('searchStudents')->with(7, ['memberStatus' => 'all', 'includeProgress' => false])->willReturn([
            ['userId' => 1, 'memberStatus' => 'active'],
            ['userId' => 2, 'memberStatus' => 'exited'],
        ]);
        $live = $this->createMock(LiveCloudStatisticsServiceImpl::class);
        $live->method('getLiveData')->willReturn([]);
        $users = $this->createMock(UserService::class);
        $users->method('searchUsers')->willReturn([]);
        $biz = $this->createMock(Biz::class);
        $biz->method('dao')->with('LiveStatistics:LiveMemberStatisticsDao')->willReturn($dao);
        $biz->method('service')->willReturnMap([
            ['Activity:ActivityService', $activity],
            ['Course:StudentLearningDataService', $students],
            ['LiveStatistics:LiveCloudStatisticsService', $live],
            ['User:UserService', $users],
        ]);
        $exporter = new class($biz) extends TaskLiveStatisticMemberExporter {
            public function rows($params)
            {
                $this->task = ['activityId' => 6, 'courseId' => 7];
                $this->buildResult();

                return $this->buildData($params);
            }
        };
        $rows = $exporter->rows(['courseId' => 7, 'userIds' => [1, 2, 3]]);
        $this->assertEquals([2, 1], array_column($rows, 'userId'));
        $this->assertSame(['已退出', '在读'], array_column($rows, 'studentStatus'));
        $this->assertEquals([2.5, 0], array_column($rows, 'watchDuration'));
        $this->assertSame('1/2', $rows[0]['checkinNum']);
        $this->assertEquals(3, $rows[0]['chatNum']);
        $this->assertEquals(4, $rows[0]['answerNum']);
    }
}
