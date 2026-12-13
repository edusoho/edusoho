<?php

namespace Biz\Registration\Dao\Impl;

use Biz\Registration\Dao\RegistrationDao;
use Codeages\Biz\Framework\Dao\AdvancedDaoImpl;

class RegistrationDaoImpl extends AdvancedDaoImpl implements RegistrationDao
{
    protected $table = 'registration';

    public function getByTypeCodeAndSlug($typeCode, $slug)
    {
        return $this->getByFields(['typeCode' => $typeCode, 'slug' => $slug]);
    }

    public function getForUpdate($id)
    {
        return $this->get($id, ['lock' => true]);
    }

    public function waveRegisteredCount($id, $diff)
    {
        return $this->wave([$id], ['registeredCount' => $diff]);
    }

    public function declares()
    {
        return [
            'timestamps' => ['createdTime', 'updatedTime'],
            'serializes' => [
                'title' => 'json',
                'subtitle' => 'json',
                'summary' => 'json',
                'content' => 'json',
                'location' => 'json',
                'formSchema' => 'json',
            ],
            'orderbys' => ['id', 'deadline', 'publishedTime', 'createdTime', 'updatedTime'],
            'conditions' => [
                'id IN (:ids)',
                'typeCode = :typeCode',
                'typeCode IN (:typeCodes)',
                'status = :status',
                'status IN (:statuses)',
                'applyEnabled = :applyEnabled',
                'deletedTime = :deletedTime',
                'orgId = :orgId',
                'orgCode = :orgCode',
                'orgCode PRE_LIKE :likeOrgCode',
                'title LIKE :titleLike',
            ],
        ];
    }
}
