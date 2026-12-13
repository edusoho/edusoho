<?php

namespace Biz\Registration\Service;

interface RegistrationTypeConfigService
{
    public function isModuleEnabled();

    public function setModuleEnabled($enabled);

    public function getType($typeCode);

    public function findTypes($onlyEnabled = false);

    public function findTypesWithProjectCounts();

    public function createType(array $fields);

    public function updateType($typeCode, array $fields);

    public function sortTypes(array $typeCodes);

    public function deleteType($typeCode);
}
