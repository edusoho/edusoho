<?php

namespace Biz\Registration\Dao;

use Codeages\Biz\Framework\Dao\GeneralDaoInterface;

interface RegistrationDao extends GeneralDaoInterface
{
    public function getByTypeCodeAndSlug($typeCode, $slug);

    public function getForUpdate($id);

    public function waveRegisteredCount($id, $diff);
}
