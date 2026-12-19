<?php

namespace Tests\Unit\Testpaper\Service;

use Biz\BaseTestCase;

class ExerciseReviewAccessTest extends BaseTestCase
{
    public function testStudentCanReviewOwnPendingPracticeReport()
    {
        $this->loadCurrentUserWithNormalUser();
        $scene = $this->createDao('ItemBank:Answer:AnswerSceneDao')->create(['name' => 'Practice']);
        $fields = [
            'answer_scene_id' => $scene['id'],
            'user_id' => $this->getCurrentUser()->getId(),
            'assessment_id' => 1,
        ];
        $records = $this->createDao('ItemBank:Answer:AnswerRecordDao');
        $record = $records->create($fields + ['status' => 'reviewing']);
        $report = $this->createDao('ItemBank:Answer:AnswerReportDao')->create($fields + ['answer_record_id' => $record['id']]);
        $record = $records->update($record['id'], ['answer_report_id' => $report['id']]);

        $access = $this->createService('Testpaper:AnswerRecordAccessService');
        $this->assertTrue($access->canReviewRecord($record, $report));
        $record = $records->update($record['id'], ['status' => 'finished']);
        $this->assertFalse($access->canReviewRecord($record, $report));
    }
}
