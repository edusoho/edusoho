<?php

namespace Tests\Unit\Testpaper\Service;

use Codeages\Biz\ItemBank\Assessment\Util\AnswerReportSorter;
use PHPUnit\Framework\TestCase;

class AnswerReportSorterTest extends TestCase
{
    /**
     * 线上问题 #119516：试卷分区顺序调整后，答卷报告仍按提交时的顺序输出，
     * 前端按数组下标取值时错位并报错。此处按试卷结构重排。
     */
    public function testSortsSectionsByAssessmentOrder()
    {
        $assessmentSections = [
            ['id' => 8191, 'name' => '单选题'],
            ['id' => 8201, 'name' => '问答题'],
            ['id' => 8203, 'name' => '判断题'],
            ['id' => 8213, 'name' => '填空题'],
            ['id' => 8223, 'name' => '材料题'],
        ];
        $assessmentSectionItems = [
            ['section_id' => 8191, 'item_id' => 8193, 'score_rule' => [['question_id' => 8193]]],
            ['section_id' => 8191, 'item_id' => 8200, 'score_rule' => [['question_id' => 8200]]],
            ['section_id' => 8201, 'item_id' => 9073, 'score_rule' => [['question_id' => 9073]]],
            ['section_id' => 8201, 'item_id' => 9078, 'score_rule' => [['question_id' => 9078]]],
            ['section_id' => 8203, 'item_id' => 8996, 'score_rule' => [['question_id' => 8996]]],
            ['section_id' => 8213, 'item_id' => 8575, 'score_rule' => [['question_id' => 8575]]],
            ['section_id' => 8223, 'item_id' => 9145, 'score_rule' => [
                ['question_id' => 9146],
                ['question_id' => 9147],
                ['question_id' => 9148],
            ]],
        ];

        // 提交时固化的顺序：问答 -> 填空 -> 材料 -> 单选 -> 判断
        $sectionReports = [
            $this->sectionReport(8201, [9073, 9078]),
            $this->sectionReport(8213, [8575]),
            $this->sectionReport(8223, [9145], [9147, 9146, 9148]),
            $this->sectionReport(8191, [8200, 8193]),
            $this->sectionReport(8203, [8996]),
        ];

        $sorted = AnswerReportSorter::sortByAssessment($sectionReports, $assessmentSections, $assessmentSectionItems);

        $this->assertSame([8191, 8201, 8203, 8213, 8223], array_column($sorted, 'section_id'));
        $this->assertSame([8193, 8200], array_column($sorted[0]['item_reports'], 'item_id'));
        $this->assertSame([9073, 9078], array_column($sorted[1]['item_reports'], 'item_id'));
        $this->assertSame([9146, 9147, 9148], array_column($sorted[4]['item_reports'][0]['question_reports'], 'question_id'));
        $this->assertCount(5, $sorted);
    }

    public function testKeepsReportsRemovedFromAssessment()
    {
        $assessmentSections = [
            ['id' => 10, 'name' => '单选题'],
        ];
        $assessmentSectionItems = [
            ['section_id' => 10, 'item_id' => 100, 'score_rule' => [['question_id' => 1000]]],
        ];
        $sectionReports = [
            $this->sectionReport(11, [110]),
            $this->sectionReport(10, [101, 100]),
        ];

        $sorted = AnswerReportSorter::sortByAssessment($sectionReports, $assessmentSections, $assessmentSectionItems);

        $this->assertSame([10, 11], array_column($sorted, 'section_id'));
        $this->assertSame([100, 101], array_column($sorted[0]['item_reports'], 'item_id'));
        $this->assertSame([110], array_column($sorted[1]['item_reports'], 'item_id'));
    }

    public function testIgnoresMissingAssessmentData()
    {
        $sectionReports = [$this->sectionReport(10, [100])];

        $this->assertSame($sectionReports, AnswerReportSorter::sortByAssessment($sectionReports, [], []));
        $this->assertSame([], AnswerReportSorter::sortByAssessment([], [], []));
    }

    protected function sectionReport($sectionId, $itemIds, $questionIds = [])
    {
        $itemReports = [];
        foreach ($itemIds as $itemId) {
            $itemReports[] = [
                'item_id' => $itemId,
                'score' => 2,
                'question_reports' => empty($questionIds) ? [
                    ['id' => $itemId * 10, 'question_id' => $itemId, 'status' => 'right', 'score' => 2],
                ] : $this->questionReports($itemId, $questionIds),
            ];
        }

        return [
            'section_id' => $sectionId,
            'section_name' => '',
            'score' => count($itemIds) * 2,
            'item_reports' => $itemReports,
        ];
    }

    protected function questionReports($itemId, $questionIds)
    {
        $questionReports = [];
        foreach ($questionIds as $questionId) {
            $questionReports[] = [
                'id' => $itemId * 10 + $questionId,
                'question_id' => $questionId,
                'status' => 'right',
                'score' => 2,
            ];
        }

        return $questionReports;
    }
}
