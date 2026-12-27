<?php

namespace Biz\Testpaper\Service;

interface AnswerRecordAccessService
{
    public function getRecordForView($recordId);

    public function isReportForRecord(array $record, $report);

    public function canCorrectResult(array $record);

    public function canViewRecord(array $record);

    public function canViewAnswers(array $record);

    // 已校验归属的学员考试结果，按场次设置判断答案何时公布。
    public function isTestpaperAnswerPublished(array $record, array $exam);

    public function canReviewRecord(array $record, $report);
}
