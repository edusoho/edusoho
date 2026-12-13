<?php

namespace Tests\Assessment\Service;

use Biz\Activity\Event\HomeworkEventSubscriber;
use Codeages\Biz\ItemBank\Assessment\Event\AssessmentEventSubscriber;
use Tests\IntegrationTestCase;

class MaterialItemSynchronizationTest extends IntegrationTestCase
{
    private $bank;

    public function setUp()
    {
        parent::setUp();

        $this->biz['dispatcher']->addSubscriber(new AssessmentEventSubscriber($this->biz));
        $this->bank = $this->biz->service('ItemBank:ItemBank:ItemBankService')->createItemBank(['name' => '材料题同步测试']);
    }

    public function testEditedSubquestionIsUpdatedInAssessmentAndNewAttempt()
    {
        $material = $this->createItem();
        $paperItem = $material;
        $paperItem['questions'][1]['score'] = 7;
        $assessment = $this->createAssessment([[$paperItem]]);
        $scene = $this->createAnswerScene();
        $previousAttempt = $this->startAnswer($scene, $assessment);

        $material['questions'][1]['stem'] = '<p>更新后的子题题干</p>';
        $material['questions'][1]['answer'] = ['B'];
        $material['questions'][1]['analysis'] = '<p>更新后的解析</p>';
        $material['questions'][1]['response_points'][1]['radio']['text'] = '更新后的选项';
        $material['questions'][1]['score'] = 9;
        $this->getItemService()->updateItem($material['id'], $material);

        $updated = $this->getAssessmentService()->showAssessment($assessment['id']);
        $question = $updated['sections'][0]['items'][0]['questions'][1];
        $this->assertEquals($material['questions'][1]['id'], $question['id']);
        $this->assertEquals($material['questions'][1]['stem'], $question['stem']);
        $this->assertEquals(['B'], $question['answer']);
        $this->assertEquals($material['questions'][1]['analysis'], $question['analysis']);
        $this->assertEquals('更新后的选项', $question['response_points'][1]['radio']['text']);
        $this->assertEquals(7, $question['score']);
        $this->assertEquals(0, $this->snapshotCount());
        $this->assertEquals($assessment['id'], $this->getAnswerRecord($previousAttempt['id'])['assessment_id']);

        $newAttempt = $this->startAnswer($scene, $assessment);
        $retake = $this->getAssessmentService()->showAssessment($newAttempt['assessment_id']);
        $this->assertEquals($updated, $retake);
        $this->assertNotEquals($previousAttempt['id'], $newAttempt['id']);
    }

    public function testDeletingSubquestionUpdatesExistingAssessmentsAndPreservesHistory()
    {
        $material = $this->createItem();
        $normal = $this->createItem('single_choice', 1);
        $paperItem = $material;
        foreach ([2.5, 4, 6] as $index => $score) {
            $paperItem['questions'][$index]['score'] = $score;
        }
        $assessment = $this->createAssessment([[$paperItem], [$normal]]);
        $draft = $this->createAssessment([[$paperItem]], 'draft');
        $originalSectionItem = $this->getSectionItem($assessment['id'], $material['id']);
        $scene = $this->createAnswerScene();
        $finishedAttempt = $this->startAnswer($scene, $assessment);
        $doingAttempt = $this->startAnswer($scene, $assessment);
        $report = $this->biz->dao('ItemBank:Answer:AnswerReportDao')->create([
            'user_id' => 1,
            'answer_scene_id' => $scene['id'],
            'answer_record_id' => $finishedAttempt['id'],
            'assessment_id' => $assessment['id'],
            'total_score' => 14.5,
            'score' => 4,
        ]);
        $this->biz->dao('ItemBank:Answer:AnswerRecordDao')->update($finishedAttempt['id'], [
            'status' => 'finished',
            'answer_report_id' => $report['id'],
        ]);
        $deletedId = $material['questions'][1]['id'];
        $questionReport = $this->biz->dao('ItemBank:Answer:AnswerQuestionReportDao')->create([
            'identify' => $finishedAttempt['id'].'_'.$deletedId,
            'answer_record_id' => $finishedAttempt['id'],
            'assessment_id' => $assessment['id'],
            'section_id' => $assessment['sections'][0]['id'],
            'item_id' => $material['id'],
            'question_id' => $deletedId,
            'response' => ['A'],
            'status' => 'right',
            'score' => 4,
            'total_score' => 4,
        ]);

        array_splice($material['questions'], 1, 1);
        $material['questions'][0]['stem'] = '<p>同时更新保留子题</p>';
        $this->getItemService()->updateItem($material['id'], $material);

        $updated = $this->getAssessmentService()->showAssessment($assessment['id']);
        $this->assertAssessmentTotals($updated, 2, 3, 10.5);
        $this->assertAssessmentTotals($updated['sections'][0], 1, 2, 8.5);
        $this->assertEquals([1, 2], array_column($updated['sections'][0]['items'][0]['questions'], 'seq'));
        $this->assertEquals(3, $updated['sections'][1]['items'][0]['questions'][0]['seq']);
        $this->assertEquals([0, 0], array_column($updated['sections'][0]['items'][0]['questions'], 'isDelete'));
        $this->assertEquals($material['questions'][0]['stem'], $updated['sections'][0]['items'][0]['questions'][0]['stem']);
        $sectionItem = $this->getSectionItem($assessment['id'], $material['id']);
        $remainingIds = array_column($material['questions'], 'id');
        $this->assertEquals($remainingIds, array_column($sectionItem['score_rule'], 'question_id'));
        $this->assertEquals($remainingIds, array_column($sectionItem['question_scores'], 'question_id'));
        $this->assertEquals([2.5, 6], array_column($sectionItem['question_scores'], 'score'));
        $this->assertEquals($originalSectionItem['score_rule'][2]['rule'], $sectionItem['score_rule'][1]['rule']);
        $this->assertAssessmentTotals($this->getAssessmentService()->showAssessment($draft['id']), 1, 2, 8.5);

        $snapshotId = $this->getAnswerRecord($finishedAttempt['id'])['assessment_id'];
        $this->assertNotEquals($assessment['id'], $snapshotId);
        $this->assertEquals($snapshotId, $this->getAnswerRecord($doingAttempt['id'])['assessment_id']);
        $snapshot = $this->getAssessmentService()->showAssessment($snapshotId);
        $this->assertAssessmentTotals($snapshot, 2, 4, 14.5);
        $this->assertEquals(0, $snapshot['displayable']);
        $this->assertEquals($originalSectionItem['score_rule'], $this->getSectionItem($snapshotId, $material['id'])['score_rule']);
        $updatedReport = $this->biz->dao('ItemBank:Answer:AnswerReportDao')->get($report['id']);
        $this->assertEquals($snapshotId, $updatedReport['assessment_id']);
        $this->assertEquals(14.5, $updatedReport['total_score']);
        $this->assertEquals(4, $updatedReport['score']);
        $updatedQuestionReport = $this->biz->dao('ItemBank:Answer:AnswerQuestionReportDao')->get($questionReport['id']);
        $this->assertEquals($snapshotId, $updatedQuestionReport['assessment_id']);
        $this->assertEquals($snapshot['sections'][0]['id'], $updatedQuestionReport['section_id']);
        $this->assertEquals(['A'], $updatedQuestionReport['response']);

        $newAttempt = $this->startAnswer($scene, $assessment);
        $this->assertEquals($assessment['id'], $newAttempt['assessment_id']);
        $this->assertEquals($updated, $this->getAssessmentService()->showAssessment($newAttempt['assessment_id']));
        $this->getItemService()->updateItem($material['id'], $material);
        $this->assertEquals(1, $this->snapshotCount());
        $this->assertAssessmentTotals($this->getAssessmentService()->showAssessment($assessment['id']), 2, 3, 10.5);
        $this->assertEquals($sectionItem, $this->getSectionItem($assessment['id'], $material['id']));

        $this->getAssessmentService()->updateAssessment($draft['id'], $this->getAssessmentService()->showAssessment($draft['id']));
        $edited = $this->getAssessmentService()->showAssessment($draft['id']);
        $this->assertAssessmentTotals($edited, 1, 2, 8.5);
        $this->assertEquals($remainingIds, array_column($edited['sections'][0]['items'][0]['questions'], 'id'));
    }

    public function testDeletingAllSelectedSubquestionsRemovesEmptyItemsAndSections()
    {
        $material = $this->createItem();
        $selected = $material;
        $selected['questions'] = [$material['questions'][1]];
        $normal = $this->createItem('single_choice', 1);
        $assessment = $this->createAssessment([[$selected], [$normal]]);
        $emptyAssessment = $this->createAssessment([[$selected]]);

        array_splice($material['questions'], 1, 1);
        $this->getItemService()->updateItem($material['id'], $material);

        $updated = $this->getAssessmentService()->showAssessment($assessment['id']);
        $this->assertAssessmentTotals($updated, 1, 1, 2);
        $this->assertCount(1, $updated['sections']);
        $this->assertEquals(1, $updated['sections'][0]['seq']);
        $this->assertEquals($normal['id'], $updated['sections'][0]['items'][0]['id']);
        $this->assertEquals(1, $updated['sections'][0]['items'][0]['seq']);
        $this->assertEquals(1, $updated['sections'][0]['items'][0]['questions'][0]['seq']);
        $empty = $this->getAssessmentService()->showAssessment($emptyAssessment['id']);
        $this->assertAssessmentTotals($empty, 0, 0, 0);
        $this->assertEmpty($empty['sections']);
        $this->assertEmpty($this->getSectionItem($assessment['id'], $material['id']));
    }

    public function testReplacingAllSubquestionsRemovesOldPaperItemWithoutAddingNewQuestions()
    {
        $material = $this->createItem();
        $normal = $this->createItem('single_choice', 1);
        $assessment = $this->createAssessment([[$material, $normal]]);
        $material['questions'] = [$this->questionFields('新子题')];

        $this->getItemService()->updateItem($material['id'], $material);

        $updated = $this->getAssessmentService()->showAssessment($assessment['id']);
        $this->assertAssessmentTotals($updated, 1, 1, 2);
        $this->assertAssessmentTotals($updated['sections'][0], 1, 1, 2);
        $this->assertEquals([$normal['id']], array_column($updated['sections'][0]['items'], 'id'));
        $this->assertEquals(1, $updated['sections'][0]['items'][0]['questions'][0]['seq']);
    }

    public function testDeletionUpdatesBothPartialAndEmptyMaterialReferencesInOnePaper()
    {
        $material = $this->createItem();
        $selected = $material;
        $selected['questions'] = [$material['questions'][0], $material['questions'][1]];
        $normal = $this->createItem('single_choice', 1);
        $assessment = $this->createAssessment([[$selected, $normal], [$material], [$selected]]);

        $material['questions'] = [$material['questions'][2]];
        $this->getItemService()->updateItem($material['id'], $material);

        $updated = $this->getAssessmentService()->showAssessment($assessment['id']);
        $this->assertAssessmentTotals($updated, 2, 2, 4);
        $this->assertCount(2, $updated['sections']);
        $this->assertEquals([1, 2], array_column($updated['sections'], 'seq'));
        $this->assertAssessmentTotals($updated['sections'][0], 1, 1, 2);
        $this->assertAssessmentTotals($updated['sections'][1], 1, 1, 2);
        $this->assertEquals($normal['id'], $updated['sections'][0]['items'][0]['id']);
        $remainingMaterial = $updated['sections'][1]['items'][0];
        $this->assertEquals(2, $remainingMaterial['seq']);
        $this->assertEquals([$material['questions'][0]['id']], array_column($remainingMaterial['questions'], 'id'));
        $this->assertEquals(2, $remainingMaterial['questions'][0]['seq']);
        $this->assertEquals(1, $this->snapshotCount());
    }

    public function testAddingSubquestionDoesNotChangeExistingPaper()
    {
        $material = $this->createItem();
        $assessment = $this->createAssessment([[$material]]);
        $before = $this->getSectionItem($assessment['id'], $material['id']);
        $material['questions'][] = $this->questionFields('新增子题');

        $this->getItemService()->updateItem($material['id'], $material);

        $this->assertEquals($before, $this->getSectionItem($assessment['id'], $material['id']));
        $this->assertEquals(0, $this->snapshotCount());
        $this->assertAssessmentTotals($this->getAssessmentService()->showAssessment($assessment['id']), 1, 3, 6);
    }

    public function testDeletingUnselectedSubquestionDoesNotChangeExistingPaper()
    {
        $material = $this->createItem();
        $selected = $material;
        $selected['questions'] = [$material['questions'][0]];
        $assessment = $this->createAssessment([[$selected]]);
        $before = $this->getSectionItem($assessment['id'], $material['id']);

        array_splice($material['questions'], 1, 1);
        $this->getItemService()->updateItem($material['id'], $material);

        $this->assertEquals($before, $this->getSectionItem($assessment['id'], $material['id']));
        $this->assertEquals(0, $this->snapshotCount());
        $this->assertAssessmentTotals($this->getAssessmentService()->showAssessment($assessment['id']), 1, 1, 2);
    }

    public function testDeletingOrdinaryItemStillRemovesItsPaperReference()
    {
        $normal = $this->createItem('single_choice', 1);
        $material = $this->createItem();
        $assessment = $this->createAssessment([[$normal], [$material]]);

        $this->getItemService()->deleteItem($normal['id']);

        $updated = $this->getAssessmentService()->showAssessment($assessment['id']);
        $this->assertAssessmentTotals($updated, 1, 3, 6);
        $this->assertCount(1, $updated['sections']);
        $this->assertEquals($material['id'], $updated['sections'][0]['items'][0]['id']);
        $this->assertEquals([1, 2, 3], array_column($updated['sections'][0]['items'][0]['questions'], 'seq'));
    }

    public function testUpdatingOrdinaryItemKeepsItsExistingPaperAndAnswerRecord()
    {
        $this->biz['dispatcher']->addSubscriber(new HomeworkEventSubscriber($this->biz));
        $normal = $this->createItem('single_choice', 1);
        $paperItem = $normal;
        $paperItem['questions'][0]['score'] = 7;
        $assessment = $this->createAssessment([[$paperItem]]);
        $originalAssessment = $this->getAssessmentService()->getAssessment($assessment['id']);
        $originalSectionItem = $this->getSectionItem($assessment['id'], $normal['id']);
        $attempt = $this->startAnswer($this->createAnswerScene(), $assessment);

        $normal['questions'][0]['stem'] = '<p>普通题目更新</p>';
        $normal['questions'][0]['answer'] = ['B'];
        $normal['questions'][0]['score'] = 9;
        $this->getItemService()->updateItem($normal['id'], $normal);

        $this->assertEquals($originalAssessment, $this->getAssessmentService()->getAssessment($assessment['id']));
        $this->assertEquals($originalSectionItem, $this->getSectionItem($assessment['id'], $normal['id']));
        $this->assertEquals($attempt, $this->getAnswerRecord($attempt['id']));
        $this->assertEquals(0, $this->snapshotCount());
        $updated = $this->getAssessmentService()->showAssessment($assessment['id']);
        $question = $updated['sections'][0]['items'][0]['questions'][0];
        $this->assertEquals($normal['questions'][0]['stem'], $question['stem']);
        $this->assertEquals(['B'], $question['answer']);
        $this->assertEquals(7, $question['score']);
    }

    public function testHomeworkUpdatesBeforeEditingOrStartingAnotherAttempt()
    {
        $this->biz['autoload.aliases']['Activity'] = 'Biz\\Activity';
        $this->biz['dispatcher']->addSubscriber(new HomeworkEventSubscriber($this->biz));
        $material = $this->createItem();
        $homework = $this->createAssessment([[$material]], 'open', ['displayable' => 0]);
        $unrelated = $this->createAssessment([[$material]], 'open', ['displayable' => 0]);
        $this->biz->dao('Activity:HomeworkActivityDao')->create([
            'assessmentBankId' => $this->bank['id'],
            'assessmentId' => $homework['id'],
        ]);
        $scene = $this->createAnswerScene();
        $previousAttempt = $this->startAnswer($scene, $homework);

        array_splice($material['questions'], 1, 1);
        $material['questions'][0]['stem'] = '<p>更新后的作业子题</p>';
        $this->getItemService()->updateItem($material['id'], $material);

        $updated = $this->getAssessmentService()->showAssessment($homework['id']);
        $this->assertAssessmentTotals($updated, 1, 2, 4);
        $this->assertEquals(array_column($material['questions'], 'id'), array_column($updated['sections'][0]['items'][0]['questions'], 'id'));
        $this->assertEquals($material['questions'][0]['stem'], $updated['sections'][0]['items'][0]['questions'][0]['stem']);
        $this->assertEquals(3, $this->getSectionItem($unrelated['id'], $material['id'])['question_count']);
        $snapshotId = $this->getAnswerRecord($previousAttempt['id'])['assessment_id'];
        $this->assertNotEquals($homework['id'], $snapshotId);
        $this->assertAssessmentTotals($this->getAssessmentService()->showAssessment($snapshotId), 1, 3, 6);
        $retake = $this->startAnswer($scene, $homework);
        $this->assertEquals($homework['id'], $retake['assessment_id']);
        $this->assertEquals(1, $this->snapshotCount());
    }

    public function testMaterialDeletionLeavesUnrelatedHiddenAssessmentsAndExistingSnapshotsUnchanged()
    {
        $material = $this->createItem();
        $assessment = $this->createAssessment([[$material]]);
        $hidden = $this->createAssessment([[$material]], 'open', ['displayable' => 0]);
        $snapshots = $this->getAssessmentService()->createAssessmentSnapshotsIncludeSectionsAndItems([$assessment['id']]);
        $snapshotId = $snapshots[0]['snapshot_assessment_id'];
        $originalHidden = $this->getAssessmentService()->getAssessment($hidden['id']);
        $originalHiddenItem = $this->getSectionItem($hidden['id'], $material['id']);
        $originalSnapshot = $this->getAssessmentService()->getAssessment($snapshotId);
        $originalSnapshotItem = $this->getSectionItem($snapshotId, $material['id']);
        $attempt = $this->startAnswer($this->createAnswerScene(), $hidden);

        array_splice($material['questions'], 1, 1);
        $this->getItemService()->updateItem($material['id'], $material);

        $this->assertAssessmentTotals($this->getAssessmentService()->getAssessment($assessment['id']), 1, 2, 4);
        $this->assertEquals($originalHidden, $this->getAssessmentService()->getAssessment($hidden['id']));
        $this->assertEquals($originalHiddenItem, $this->getSectionItem($hidden['id'], $material['id']));
        $this->assertEquals($originalSnapshot, $this->getAssessmentService()->getAssessment($snapshotId));
        $this->assertEquals($originalSnapshotItem, $this->getSectionItem($snapshotId, $material['id']));
        $this->assertEquals($attempt, $this->getAnswerRecord($attempt['id']));
        $this->assertEquals(2, $this->snapshotCount());
    }

    private function createItem($type = 'material', $questionCount = 3)
    {
        $questions = [];
        for ($index = 0; $index < $questionCount; ++$index) {
            $questions[] = $this->questionFields('子题 '.($index + 1));
        }
        $item = $this->getItemService()->createItem([
            'bank_id' => $this->bank['id'],
            'category_id' => 0,
            'type' => $type,
            'difficulty' => 'normal',
            'material' => 'material' == $type ? '<p>材料正文</p>' : '',
            'analysis' => '',
            'attachments' => [],
            'questions' => $questions,
        ]);

        return $this->getItemService()->getItemWithQuestions($item['id'], true);
    }

    private function questionFields($stem)
    {
        return [
            'stem' => '<p>'.$stem.'</p>',
            'score' => 2,
            'answer_mode' => 'single_choice',
            'answer' => ['A'],
            'analysis' => '<p>原解析</p>',
            'attachments' => [],
            'response_points' => [
                ['radio' => ['val' => 'A', 'text' => '选项 A']],
                ['radio' => ['val' => 'B', 'text' => '选项 B']],
            ],
        ];
    }

    private function createAssessment($itemsBySection, $status = 'open', $fields = [])
    {
        $sections = [];
        foreach ($itemsBySection as $items) {
            $sections[] = ['name' => '试卷分节', 'items' => $items];
        }

        return $this->getAssessmentService()->createAssessment(array_merge([
            'bank_id' => $this->bank['id'],
            'name' => '同步测试试卷',
            'displayable' => 1,
            'status' => $status,
            'sections' => $sections,
        ], $fields));
    }

    private function createAnswerScene()
    {
        return $this->biz->service('ItemBank:Answer:AnswerSceneService')->create(['name' => '重新做题']);
    }

    private function startAnswer($scene, $assessment)
    {
        return $this->biz->service('ItemBank:Answer:AnswerService')->startAnswer($scene['id'], $assessment['id'], 1);
    }

    private function getAnswerRecord($id)
    {
        return $this->biz->service('ItemBank:Answer:AnswerRecordService')->get($id);
    }

    private function assertAssessmentTotals($assessment, $itemCount, $questionCount, $totalScore)
    {
        $this->assertEquals($itemCount, $assessment['item_count']);
        $this->assertEquals($questionCount, $assessment['question_count']);
        $this->assertEquals($totalScore, $assessment['total_score']);
    }

    private function snapshotCount()
    {
        return $this->biz->dao('ItemBank:Assessment:AssessmentSnapshotDao')->count([]);
    }

    private function getSectionItem($assessmentId, $itemId)
    {
        return $this->biz->service('ItemBank:Assessment:AssessmentSectionItemService')->getItemByAssessmentIdAndItemId($assessmentId, $itemId);
    }

    private function getItemService()
    {
        return $this->biz->service('ItemBank:Item:ItemService');
    }

    private function getAssessmentService()
    {
        return $this->biz->service('ItemBank:Assessment:AssessmentService');
    }
}
