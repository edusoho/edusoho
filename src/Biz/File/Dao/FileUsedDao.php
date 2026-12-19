<?php

namespace Biz\File\Dao;

use Codeages\Biz\Framework\Dao\GeneralDaoInterface;

interface FileUsedDao extends GeneralDaoInterface
{
    public function getLegacyQuestion($id);

    public function getLegacyAnswerResult($itemResultId);

    public function findLegacyQuestionResults($questionId, $userId);
}
