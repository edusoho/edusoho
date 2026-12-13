<?php

namespace Biz\ItemBankExercise\Dao;

interface StudentLearningDataDao
{
    public function countStudents($exerciseId, array $filters);

    public function searchStudents($exerciseId, array $filters, array $orderBy, $offset, $limit);
}
