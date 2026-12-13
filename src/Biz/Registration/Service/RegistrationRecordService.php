<?php

namespace Biz\Registration\Service;

interface RegistrationRecordService
{
    public function getPrefillData($registrationId, $userId);

    public function finishFileUpload($registrationId, $userId, array $params);

    public function createRecord($registrationId, $userId, array $submission);

    public function getRecordByNo($recordNo);

    public function getRecordByRegistrationIdAndUserId($registrationId, $userId);

    public function searchRecords(array $conditions, array $orderBys, $start, $limit);

    public function countRecords(array $conditions);

    public function findRecordsByIds(array $ids);

    public function findRecordsByNos(array $recordNos);

    public function getRecordAttachment($recordNo, $fieldKey);
}
