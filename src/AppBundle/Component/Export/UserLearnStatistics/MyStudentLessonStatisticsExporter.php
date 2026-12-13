<?php

namespace AppBundle\Component\Export\UserLearnStatistics;

class MyStudentLessonStatisticsExporter extends UserLessonStatisticsExporter
{
    use MyStudentStatisticsScopeTrait;

    public function buildCondition($conditions)
    {
        return $this->applyMyStudentScope(parent::buildCondition($conditions));
    }
}
