<?php

namespace AppBundle\Controller\AdminV2\User;

use AppBundle\Common\ArrayToolkit;
use Biz\User\UserException;
use Symfony\Component\HttpFoundation\Request;

class MyStudentController extends UserManageController
{
    public function indexAction(Request $request)
    {
        $this->assertRequestedOrgCodeManageable($request);
        $fields = ArrayToolkit::parts($request->query->all(), [
            'datePicker',
            'startDate',
            'endDate',
            'orgCode',
            'keywordUserType',
            'userStatus',
            'keywordType',
            'keyword',
            'page',
        ]);
        $conditions = [
            'role' => 'ROLE_USER',
            'keywordType' => '',
            'keyword' => '',
            'keywordUserType' => '',
            'destroyed' => 0,
            'isStudent' => true,
        ];

        return $this->index(
            $fields,
            $conditions,
            'admin-v2/user/user-manage/index.html.twig',
            ['associatedStaffId' => $this->getCurrentUser()->getId()],
            ['isMyStudent' => true]
        );
    }

    public function createAction(Request $request)
    {
        return $this->create($request, 'admin_v2_my_student');
    }

    public function editAction(Request $request, $id)
    {
        $this->assertCanManage($id);

        return $this->edit($request, $id, 'admin_v2_my_student', 'admin-v2/user/user-manage/edit-modal.html.twig', true);
    }

    public function showAction(Request $request, $id)
    {
        $user = $this->getUserService()->getUserByUUID($id);
        if (empty($user)) {
            $this->createNewException(UserException::NOTFOUND_USER());
        }
        $this->assertCanManage($user['id']);

        return parent::showAction($request, $id);
    }

    public function orgUpdateAction(Request $request, $id)
    {
        $this->assertCanManage($id);
        $this->assertRequestedOrgCodeManageable($request);

        return parent::orgUpdateAction($request, $id);
    }

    public function rolesAction(Request $request, $id)
    {
        $this->assertCanManage($id);

        return parent::rolesAction($request, $id);
    }

    public function avatarAction(Request $request, $id)
    {
        $this->assertCanManage($id);

        return parent::avatarAction($request, $id);
    }

    public function avatarCropAction(Request $request, $id)
    {
        $this->assertCanManage($id);

        return parent::avatarCropAction($request, $id);
    }

    public function lockAction($id)
    {
        $this->assertCanManage($id);

        return parent::lockAction($id);
    }

    public function unlockAction($id)
    {
        $this->assertCanManage($id);

        return parent::unlockAction($id);
    }

    public function deleteAction($id)
    {
        $this->assertCanManage($id);

        return parent::deleteAction($id);
    }

    public function sendPasswordResetEmailAction(Request $request, $id)
    {
        $this->assertCanManage($this->resolveUserId($id));

        return parent::sendPasswordResetEmailAction($request, $id);
    }

    public function sendEmailVerifyEmailAction(Request $request, $id)
    {
        $this->assertCanManage($this->resolveUserId($id));

        return parent::sendEmailVerifyEmailAction($request, $id);
    }

    public function changeNicknameAction(Request $request, $userId)
    {
        $this->assertCanManage($userId);

        return parent::changeNicknameAction($request, $userId);
    }

    public function changePasswordAction(Request $request, $userId)
    {
        $this->assertCanManage($userId);

        return parent::changePasswordAction($request, $userId);
    }

    public function updateNicknameCheckAction(Request $request, $userId)
    {
        $this->assertCanManage($userId);

        return parent::updateNicknameCheckAction($request, $userId);
    }

    public function associatedStaffMatchAction(Request $request)
    {
        $this->assertRequestedOrgCodeManageable($request);
        $pageValue = $request->query->get('page', 1);
        $limitValue = $request->query->get('page_limit', 10);
        $keywordValue = $request->query->get('q', '');
        $page = max(1, is_scalar($pageValue) ? (int) $pageValue : 1);
        $limit = min(20, max(1, is_scalar($limitValue) ? (int) $limitValue : 10));
        $keyword = is_string($keywordValue) ? trim($keywordValue) : '';
        $orgCode = $request->query->get('orgCode');
        $users = $this->getStudentAssociationService()->searchAvailableStaff($keyword, $orgCode, ($page - 1) * $limit, $limit);
        $count = $this->getStudentAssociationService()->countAvailableStaff($keyword, $orgCode);

        $results = [];
        foreach ($users as $user) {
            $results[] = ['id' => $user['id'], 'text' => $this->formatAssociatedStaffText($user)];
        }

        return $this->createJsonResponse(['results' => $results, 'more' => $page * $limit < $count]);
    }

    public function batchOrgUpdateAction(Request $request)
    {
        if ($request->isMethod('POST')) {
            $ids = array_values(array_filter(array_map('intval', explode(',', $request->request->get('ids', '')))));
            foreach ($ids as $id) {
                $this->assertCanManage($id);
            }
            $this->assertRequestedOrgCodeManageable($request);
            $this->getOrgService()->batchUpdateOrg('user', $ids, $request->request->get('orgCode'));

            return $this->createJsonResponse(true);
        }

        return $this->render('org/batch-update-org-modal.html.twig', [
            'module' => 'user',
            'dataUrl' => $this->generateUrl('admin_v2_my_student_batch_update_org'),
        ]);
    }

    private function assertCanManage($studentId)
    {
        $this->getStudentAssociationService()->assertCanManageAssociatedStudent(
            $studentId,
            $this->getCurrentUser()->getId()
        );
    }

    private function formatAssociatedStaffText($user)
    {
        $contact = '';
        if (!empty($user['verifiedMobile'])) {
            $contact = $this->createService('InfoSecurity:MobileMaskService')->maskMobile($user['verifiedMobile']);
        } elseif (!empty($user['email']) && false !== strpos($user['email'], '@')) {
            list($localPart, $domain) = explode('@', $user['email'], 2);
            $contact = substr($localPart, 0, 1).'***@'.$domain;
        }

        return empty($contact) ? $user['nickname'] : sprintf('%s (%s)', $user['nickname'], $contact);
    }

    private function resolveUserId($id)
    {
        $user = $this->getUserService()->getUser($id);
        if (empty($user)) {
            $user = $this->getUserService()->getUserByUUID($id);
        }
        if (empty($user)) {
            $this->createNewException(UserException::NOTFOUND_USER());
        }

        return $user['id'];
    }

    private function assertRequestedOrgCodeManageable(Request $request)
    {
        if (!$this->setting('magic.enable_org')) {
            return;
        }

        $orgCode = $request->get('orgCode');
        if (null !== $orgCode && !is_string($orgCode)) {
            $this->createNewException(UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED());
        }
        if (!empty($orgCode) && 0 !== strpos($orgCode, $this->getCurrentUser()->getSelectOrgCode())) {
            $this->createNewException(UserException::STUDENT_ASSOCIATION_PERMISSION_DENIED());
        }
    }
}
