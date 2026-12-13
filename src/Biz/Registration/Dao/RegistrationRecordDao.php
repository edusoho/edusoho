<?php

namespace Biz\Registration\Dao;

use Codeages\Biz\Framework\Dao\GeneralDaoInterface;

interface RegistrationRecordDao extends GeneralDaoInterface
{
    public function getByRecordNo($recordNo);

    public function getByRegistrationIdAndUserId($registrationId, $userId);

    public function findByIds(array $ids);

    public function findByRecordNos(array $recordNos);
}
