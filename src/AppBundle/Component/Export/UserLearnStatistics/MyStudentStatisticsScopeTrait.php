<?php

namespace AppBundle\Component\Export\UserLearnStatistics;

use Biz\User\UserException;

trait MyStudentStatisticsScopeTrait
{
    public function canExport()
    {
        return $this->getUser()->hasPermission('admin_v2_my_student_learn_statistics');
    }

    protected function applyMyStudentScope(array $conditions)
    {
        $conditions['associatedStaffId'] = $this->getUser()->getId();

        $magic = $this->getSettingService()->get('magic', []);
        if (empty($magic['enable_org'])) {
            unset($conditions['orgCode'], $conditions['likeOrgCode']);

            return $conditions;
        }

        $manageableOrgCode = $this->getUser()->getSelectOrgCode();
        $requestedOrgCode = isset($conditions['orgCode']) ? $conditions['orgCode'] : null;
        if (null !== $requestedOrgCode && !is_string($requestedOrgCode)) {
            throw UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED();
        }
        if (!empty($requestedOrgCode) && 0 !== strpos($requestedOrgCode, $manageableOrgCode)) {
            throw UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED();
        }

        $conditions['likeOrgCode'] = empty($requestedOrgCode) ? $manageableOrgCode : $requestedOrgCode;
        unset($conditions['orgCode']);

        return $conditions;
    }
}
