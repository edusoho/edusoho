<?php

namespace AppBundle\Controller\AdminV2\User;

use Biz\User\UserException;
use Symfony\Component\HttpFoundation\Request;

class MyStudentLearnStatisticsController extends LearnStatisticsController
{
    public function detailAction(Request $request, $userId)
    {
        $this->assertCanView($userId);

        return parent::detailAction($request, $userId);
    }

    public function learnChartAction(Request $request, $userId)
    {
        $this->assertCanView($userId);

        return parent::learnChartAction($request, $userId);
    }

    protected function getRequiredUserConditions(Request $request)
    {
        $orgCode = $request->query->get('orgCode');
        if ($this->setting('magic.enable_org')) {
            $manageableOrgCode = $this->getCurrentUser()->getSelectOrgCode();
            if (null !== $orgCode && !is_string($orgCode)) {
                $this->createNewException(UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED());
            }
            if (!empty($orgCode) && 0 !== strpos($orgCode, $manageableOrgCode)) {
                $this->createNewException(UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED());
            }
            $orgCode = empty($orgCode) ? $manageableOrgCode : $orgCode;
        } else {
            $orgCode = null;
        }

        return array_filter([
            'associatedStaffId' => $this->getCurrentUser()->getId(),
            'likeOrgCode' => $orgCode,
        ], function ($value) {
            return null !== $value;
        });
    }

    private function assertCanView($userId)
    {
        $this->createService('User:StudentAssociationService')->assertCanManageAssociatedStudent(
            $userId,
            $this->getCurrentUser()->getId()
        );
    }
}
