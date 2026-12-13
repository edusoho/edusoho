<?php

namespace Biz\Registration\Dao\Impl;

use Biz\Registration\Dao\RegistrationRecordDao;
use Codeages\Biz\Framework\Dao\AdvancedDaoImpl;

class RegistrationRecordDaoImpl extends AdvancedDaoImpl implements RegistrationRecordDao
{
    protected $table = 'registration_record';

    public function getByRecordNo($recordNo)
    {
        return $this->getByFields(['recordNo' => $recordNo]);
    }

    public function getByRegistrationIdAndUserId($registrationId, $userId)
    {
        return $this->getByFields([
            'registrationId' => $registrationId,
            'userId' => $userId,
        ]);
    }

    public function findByIds(array $ids)
    {
        return $this->findInField('id', $ids);
    }

    public function findByRecordNos(array $recordNos)
    {
        return $this->findInField('recordNo', $recordNos);
    }

    public function declares()
    {
        return [
            'timestamps' => ['createdTime'],
            'serializes' => [
                'formData' => 'json',
                'attachmentMap' => 'json',
            ],
            'orderbys' => ['id', 'createdTime'],
            'conditions' => [
                'id IN (:ids)',
                'recordNo = :recordNo',
                'registrationId = :registrationId',
                'registrationId IN (:registrationIds)',
                'userId = :userId',
                'orgId = :orgId',
                'orgCode = :orgCode',
                'orgCode PRE_LIKE :likeOrgCode',
                '(recordNo LIKE :recordNoKeyword OR applicantName LIKE :applicantNameKeyword)',
                'applicantName LIKE :applicantNameOnlyKeyword',
                'createdTime >= :createdTime_GE',
                'createdTime <= :createdTime_LE',
            ],
        ];
    }
}
