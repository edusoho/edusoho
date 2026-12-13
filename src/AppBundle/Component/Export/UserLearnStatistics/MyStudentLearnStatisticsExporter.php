<?php

namespace AppBundle\Component\Export\UserLearnStatistics;

class MyStudentLearnStatisticsExporter extends UserLearnStatisticsExporter
{
    use MyStudentStatisticsScopeTrait;

    public function buildCondition($conditions)
    {
        return $this->applyMyStudentScope(parent::buildCondition($conditions));
    }
}
