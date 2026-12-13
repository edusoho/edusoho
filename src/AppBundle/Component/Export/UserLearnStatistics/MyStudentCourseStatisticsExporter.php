<?php

namespace AppBundle\Component\Export\UserLearnStatistics;

class MyStudentCourseStatisticsExporter extends UserCourseStatisticsExporter
{
    use MyStudentStatisticsScopeTrait;

    public function buildCondition($conditions)
    {
        return $this->applyMyStudentScope(parent::buildCondition($conditions));
    }
}
