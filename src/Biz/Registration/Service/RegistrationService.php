<?php

namespace Biz\Registration\Service;

interface RegistrationService
{
    public function getRegistration($id);

    public function getPublishedRegistrationBySlug($typeCode, $slug);

    public function findRegistrationsByIdsForRecords(array $ids);

    public function createRegistration(array $fields);

    public function updateRegistration($id, array $fields);

    public function saveFormSchema($id, array $schema, $schemaHash);

    public function publishRegistration($id);

    public function offlineRegistration($id);

    public function deleteRegistration($id);

    public function getApplyStatus($id, $userId = 0);

    public function searchRegistrations(array $conditions, array $orderBys, $start, $limit, $applyOrgScope = true);

    public function countRegistrations(array $conditions, $applyOrgScope = true);

    public function recountRegisteredCounts();
}
