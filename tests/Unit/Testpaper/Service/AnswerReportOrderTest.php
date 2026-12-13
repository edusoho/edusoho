<?php

namespace Tests\Unit\Testpaper\Service;

use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\ItemBank\Answer\Dao\AnswerReportDao;
use Codeages\Biz\ItemBank\Answer\Service\AnswerQuestionReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRandomSeqService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\Impl\AnswerReportServiceImpl;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentSectionItemService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentSectionService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Codeages\Biz\ItemBank\Item\Service\AttachmentService;
use Codeages\Biz\ItemBank\Item\Service\ItemService;
use Codeages\Biz\ItemBank\ItemBankServiceProvider;
use PHPUnit\Framework\TestCase;

class AnswerReportOrderTest extends TestCase
{
    private $biz;

    protected function setUp()
    {
        $this->biz = new Biz();
        $this->biz->register(new ItemBankServiceProvider());
    }

    /**
     * 线上问题 #119516：题目 seq 是跨分区交错的（问答1、填空2、材料3、单选6），
     * 答卷报告原来按题目 seq 分组，分区顺序与试卷结构不一致，前端按下标取值即报错。
     */
    public function testSectionReportsFollowAssessmentSectionOrder()
    {
        $this->mockAnswerReport(['id' => 89211, 'answer_record_id' => 94393, 'assessment_id' => 196, 'validation' => []]);
        $this->mockAnswerRecord(['id' => 94393, 'assessment_id' => 196, 'status' => 'reviewing']);

        $assessmentQuestions = [
            '9073' => $this->assessmentQuestion(8201, 9073, 9073, 1, 4),
            '8575' => $this->assessmentQuestion(8213, 8575, 8575, 2, 2),
            '9146' => $this->assessmentQuestion(8223, 9145, 9146, 3, 2),
            '9147' => $this->assessmentQuestion(8223, 9145, 9147, 4, 2),
            '9148' => $this->assessmentQuestion(8223, 9145, 9148, 5, 2),
            '8193' => $this->assessmentQuestion(8191, 8193, 8193, 6, 2),
        ];
        $assessment = $this->mockService('ItemBank:Assessment:AssessmentService', AssessmentService::class);
        $assessment->method('findAssessmentQuestions')->willReturn($assessmentQuestions);

        $questions = [];
        foreach ($assessmentQuestions as $questionId => $assessmentQuestion) {
            $questions[$questionId] = ['id' => $questionId, 'answer_mode' => 'text'];
        }
        $items = $this->mockService('ItemBank:Item:ItemService', ItemService::class);
        $items->method('findQuestionsByQuestionIdsIncludeDeleted')->willReturn($questions);

        $sections = $this->mockService('ItemBank:Assessment:AssessmentSectionService', AssessmentSectionService::class);
        $sections->method('findSectionsByAssessmentId')->willReturn([
            ['id' => 8191, 'name' => '单选题'],
            ['id' => 8201, 'name' => '问答题'],
            ['id' => 8213, 'name' => '填空题'],
            ['id' => 8223, 'name' => '材料题'],
        ]);

        $sectionItems = $this->mockService('ItemBank:Assessment:AssessmentSectionItemService', AssessmentSectionItemService::class);
        $sectionItems->method('findSectionItemsByAssessmentId')->willReturn([
            ['section_id' => 8201, 'item_id' => 9073, 'score_rule' => [['question_id' => 9073]]],
            ['section_id' => 8213, 'item_id' => 8575, 'score_rule' => [['question_id' => 8575]]],
            ['section_id' => 8223, 'item_id' => 9145, 'score_rule' => [
                ['question_id' => 9146],
                ['question_id' => 9147],
                ['question_id' => 9148],
            ]],
            ['section_id' => 8191, 'item_id' => 8193, 'score_rule' => [['question_id' => 8193]]],
        ]);

        $questionReports = $this->mockService('ItemBank:Answer:AnswerQuestionReportService', AnswerQuestionReportService::class);
        $questionReports->method('findByAnswerRecordId')->willReturn([
            $this->questionReportRow(1, 8201, 9073, 9073, 'reviewing'),
            $this->questionReportRow(2, 8213, 8575, 8575, 'right'),
            $this->questionReportRow(3, 8223, 9145, 9146, 'right'),
            $this->questionReportRow(4, 8223, 9145, 9147, 'wrong'),
            $this->questionReportRow(5, 8223, 9145, 9148, 'right'),
            $this->questionReportRow(6, 8191, 8193, 8193, 'right'),
        ]);

        $attachments = $this->mockService('ItemBank:Item:AttachmentService', AttachmentService::class);
        $attachments->method('findAttachmentsByTargetIdsAndTargetType')->willReturn([]);

        $randomSeq = $this->mockService('ItemBank:Answer:AnswerRandomSeqService', AnswerRandomSeqService::class);
        $randomSeq->method('shuffleQuestionReportsAndConvertOptionsIfNecessary')->willReturnCallback(function ($reports) {
            return $reports;
        });

        $service = new AnswerReportServiceImpl($this->biz);
        $answerReport = $service->get(89211);

        $this->assertSame([8191, 8201, 8213, 8223], array_column($answerReport['section_reports'], 'section_id'));
        $this->assertSame('单选题', $answerReport['section_reports'][0]['section_name']);
        $this->assertSame([9073], array_column($answerReport['section_reports'][1]['item_reports'], 'item_id'));
        $this->assertSame([9146, 9147, 9148], array_column($answerReport['section_reports'][3]['item_reports'][0]['question_reports'], 'question_id'));
        $questionCount = 0;
        foreach ($answerReport['section_reports'] as $sectionReport) {
            foreach ($sectionReport['item_reports'] as $itemReport) {
                $questionCount += count($itemReport['question_reports']);
            }
        }
        $this->assertSame(6, $questionCount);
    }

    private function assessmentQuestion($sectionId, $itemId, $questionId, $seq, $score)
    {
        return [
            'section_id' => $sectionId,
            'item_id' => $itemId,
            'question_id' => $questionId,
            'seq' => $seq,
            'score' => $score,
        ];
    }

    private function questionReportRow($id, $sectionId, $itemId, $questionId, $status)
    {
        return [
            'id' => $id,
            'identify' => '94393_'.$questionId,
            'answer_record_id' => 94393,
            'assessment_id' => 196,
            'section_id' => $sectionId,
            'item_id' => $itemId,
            'question_id' => $questionId,
            'score' => 'right' === $status ? 2 : 0,
            'total_score' => 2,
            'status' => $status,
            'response' => ['answer'],
            'comment' => '',
            'created_time' => 0,
            'updated_time' => 0,
            'revise' => [],
        ];
    }

    private function mockAnswerReport($answerReport)
    {
        $dao = $this->mockService('ItemBank:Answer:AnswerReportDao', AnswerReportDao::class);
        $dao->method('get')->willReturn($answerReport);
    }

    private function mockAnswerRecord($answerRecord)
    {
        $records = $this->mockService('ItemBank:Answer:AnswerRecordService', AnswerRecordService::class);
        $records->method('get')->willReturn($answerRecord);
    }

    private function mockService($alias, $interface)
    {
        $mock = $this->getMockBuilder($interface)->getMock();
        $this->biz['@'.$alias] = $mock;

        return $mock;
    }
}
