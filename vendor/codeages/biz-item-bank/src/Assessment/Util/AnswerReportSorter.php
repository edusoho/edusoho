<?php

namespace Codeages\Biz\ItemBank\Assessment\Util;

/**
 * 按试卷当前结构重排答卷报告。
 *
 * 答卷报告原来按答题记录行的分组顺序输出，该顺序在学员提交时就固定了；
 * 之后试卷调整分区/题目顺序后，报告顺序与试卷结构不一致，
 * 前端按数组下标取 section_reports / item_reports / question_reports 时就会错位甚至报错。
 */
class AnswerReportSorter
{
    /**
     * @param array $sectionReports         分区报告（section_id 为键，或以任意顺序排列）
     * @param array $assessmentSections     试卷分区，按展示顺序排列
     * @param array $assessmentSectionItems 试卷题目，按展示顺序排列
     *
     * @return array
     */
    public static function sortByAssessment($sectionReports, $assessmentSections, $assessmentSectionItems)
    {
        $sectionReports = self::indexBy($sectionReports, 'section_id');
        $itemOrders = self::buildItemOrders($assessmentSectionItems);
        $sorted = [];

        foreach ((array) $assessmentSections as $section) {
            $sectionId = empty($section['id']) ? '' : (string) $section['id'];
            if ('' === $sectionId || !isset($sectionReports[$sectionId])) {
                continue;
            }

            $sectionReport = $sectionReports[$sectionId];
            unset($sectionReports[$sectionId]);

            $itemOrder = empty($itemOrders[$sectionId]) ? [] : $itemOrders[$sectionId];
            $sectionReport['item_reports'] = self::sortItems(
                empty($sectionReport['item_reports']) ? [] : $sectionReport['item_reports'],
                $itemOrder
            );

            $sorted[] = $sectionReport;
        }

        // 试卷中已不存在的历史分区保持原有顺序，附在末尾
        foreach ($sectionReports as $sectionReport) {
            $sorted[] = $sectionReport;
        }

        return $sorted;
    }

    /**
     * @param array $assessmentSectionItems 试卷题目，按展示顺序排列
     *
     * @return array [section_id => [[item_id, question_ids], ...]]
     */
    protected static function buildItemOrders($assessmentSectionItems)
    {
        $orders = [];
        foreach ((array) $assessmentSectionItems as $sectionItem) {
            $sectionId = empty($sectionItem['section_id']) ? '' : (string) $sectionItem['section_id'];
            if ('' === $sectionId || empty($sectionItem['item_id'])) {
                continue;
            }

            $orders[$sectionId][] = [
                'item_id' => (string) $sectionItem['item_id'],
                'question_ids' => self::getQuestionIds($sectionItem),
            ];
        }

        return $orders;
    }

    protected static function getQuestionIds($sectionItem)
    {
        $questionIds = [];
        if (empty($sectionItem['score_rule']) || !is_array($sectionItem['score_rule'])) {
            return $questionIds;
        }

        foreach ($sectionItem['score_rule'] as $scoreRule) {
            if (!empty($scoreRule['question_id'])) {
                $questionIds[] = (string) $scoreRule['question_id'];
            }
        }

        return $questionIds;
    }

    protected static function sortItems($itemReports, $itemOrder)
    {
        $indexed = self::indexBy($itemReports, 'item_id');
        $sorted = [];

        foreach ($itemOrder as $order) {
            $itemId = $order['item_id'];
            if (!isset($indexed[$itemId])) {
                continue;
            }

            $itemReport = $indexed[$itemId];
            unset($indexed[$itemId]);

            $itemReport['question_reports'] = self::sortQuestions(
                empty($itemReport['question_reports']) ? [] : $itemReport['question_reports'],
                $order['question_ids']
            );

            $sorted[] = $itemReport;
        }

        // 试卷中已删除的题目保持原有顺序，附在末尾
        foreach ($indexed as $itemReport) {
            $sorted[] = $itemReport;
        }

        return $sorted;
    }

    protected static function sortQuestions($questionReports, $questionOrder)
    {
        $indexed = self::indexBy($questionReports, 'question_id');
        $sorted = [];

        foreach ($questionOrder as $questionId) {
            if (!isset($indexed[$questionId])) {
                continue;
            }

            $sorted[] = $indexed[$questionId];
            unset($indexed[$questionId]);
        }

        foreach ($indexed as $questionReport) {
            $sorted[] = $questionReport;
        }

        return $sorted;
    }

    protected static function indexBy($list, $column)
    {
        $indexed = [];
        foreach ((array) $list as $item) {
            if (empty($item[$column])) {
                continue;
            }
            $indexed[(string) $item[$column]] = $item;
        }

        return $indexed;
    }
}
