<?php

namespace Tests\Unit\User\Service;

use AppBundle\Common\Exception\AbstractException;
use Biz\BaseTestCase;
use Biz\Common\CommonException;
use Biz\Org\OrgException;
use Biz\User\UserException;

class UserBatchServiceTest extends BaseTestCase
{
    public function testCreateUserByEmailReturnsWhitelistedFields()
    {
        $result = $this->getBatchService()->createUser([
            'nickname' => 'batch_email_user',
            'email' => 'batch_email_user@example.com',
            'verifiedMobile' => '13800000001',
            'initialPassword' => 'Password123!',
            'truename' => '张三',
        ], '203.0.113.10');

        $this->assertSame([
            'id',
            'uuid',
            'nickname',
            'email',
            'verifiedMobile',
            'truename',
            'orgCode',
            'createdTime',
            'updatedTime',
        ], array_keys($result));
        $this->assertInternalType('integer', $result['id']);
        $this->assertNotEmpty($result['uuid']);
        $this->assertSame('batch_email_user', $result['nickname']);
        $this->assertSame('batch_email_user@example.com', $result['email']);
        $this->assertSame('13800000001', $result['verifiedMobile']);
        $this->assertSame('张三', $result['truename']);
        $this->assertSame('1.', $result['orgCode']);
        $this->assertIso8601($result['createdTime']);
        $this->assertIso8601($result['updatedTime']);
        foreach (['password', 'salt', 'roles', 'providerType', 'passwordInit'] as $internalField) {
            $this->assertArrayNotHasKey($internalField, $result);
        }

        $storedUser = $this->getUserService()->getUser($result['id']);
        $profile = $this->getUserService()->getUserProfile($result['id']);

        $this->assertSame((int) $storedUser['id'], $result['id']);
        $this->assertSame($storedUser['uuid'], $result['uuid']);
        $this->assertSame($storedUser['orgCode'], $result['orgCode']);
        $this->assertSame(date('c', $storedUser['createdTime']), $result['createdTime']);
        $this->assertSame(date('c', $storedUser['updatedTime']), $result['updatedTime']);
        $this->assertSame(['ROLE_USER'], $storedUser['roles']);
        $this->assertSame('import', $storedUser['type']);
        $this->assertSame(1, (int) $storedUser['passwordInit']);
        $this->assertSame(1, (int) $storedUser['emailVerified']);
        $this->assertSame('203.0.113.10', $storedUser['createdIp']);
        $this->assertSame('张三', $profile['truename']);
        $this->assertTrue($this->getUserService()->verifyPassword($result['id'], 'Password123!'));
        $this->assertFalse($this->getUserService()->verifyPassword($result['id'], 'WrongPassword123!'));
    }

    public function testCreateUserByMobileOnlyHidesGeneratedEmail()
    {
        $result = $this->getBatchService()->createUser([
            'nickname' => 'batch_mobile_user',
            'verifiedMobile' => '13800000002',
            'initialPassword' => 'Password123!',
            'truename' => '  李四  ',
        ]);

        $this->assertSame([
            'id',
            'uuid',
            'nickname',
            'email',
            'verifiedMobile',
            'truename',
            'orgCode',
            'createdTime',
            'updatedTime',
        ], array_keys($result));
        $this->assertSame('', $result['email']);
        $this->assertSame('13800000002', $result['verifiedMobile']);
        $this->assertSame('李四', $result['truename']);

        $storedUser = $this->getUserService()->getUser($result['id']);
        $profile = $this->getUserService()->getUserProfile($result['id']);

        $this->assertRegExp('/^user_[a-z0-9]{9}@edusoho\.net$/', $storedUser['email']);
        $this->assertSame(0, (int) $storedUser['emailVerified']);
        $this->assertSame('13800000002', $profile['mobile']);
        $this->assertTrue($this->getUserService()->verifyPassword($result['id'], 'Password123!'));
    }

    public function testCreateUserIgnoresFrontendRegistrationRestrictions()
    {
        $this->getSettingService()->set('auth', [
            'register_enabled' => 'closed',
            'register_mode' => 'email',
            'email_enabled' => 'opened',
        ]);

        $result = $this->getBatchService()->createUser([
            'nickname' => 'batch_closed_register',
            'email' => 'batch_closed_register@example.com',
            'initialPassword' => 'Password123!',
        ]);

        $storedUser = $this->getUserService()->getUser($result['id']);

        $this->assertSame('batch_closed_register@example.com', $result['email']);
        $this->assertSame('batch_closed_register@example.com', $storedUser['email']);
        $this->assertSame(1, (int) $storedUser['emailVerified']);
    }

    public function testCreateUserRejectsDuplicateIdentityFields()
    {
        $this->getBatchService()->createUser([
            'nickname' => 'batch_unique_user',
            'email' => 'batch_unique_user@example.com',
            'verifiedMobile' => '13800000003',
            'initialPassword' => 'Password123!',
        ]);
        $userCount = $this->getUserService()->countUsers([]);

        $this->assertExceptionCode(UserException::NICKNAME_EXISTED, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'batch_unique_user',
                'email' => 'batch_unique_nickname@example.com',
                'verifiedMobile' => '13800000004',
                'initialPassword' => 'Password123!',
            ]);
        });
        $this->assertExceptionCode(UserException::EMAIL_EXISTED, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'batch_unique_email',
                'email' => 'batch_unique_user@example.com',
                'verifiedMobile' => '13800000005',
                'initialPassword' => 'Password123!',
            ]);
        });
        $this->assertExceptionCode(UserException::MOBILE_EXISTED, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'batch_unique_mobile',
                'email' => 'batch_unique_mobile@example.com',
                'verifiedMobile' => '13800000003',
                'initialPassword' => 'Password123!',
            ]);
        });
        $this->assertSame($userCount, $this->getUserService()->countUsers([]));

        $result = $this->getBatchService()->createUser([
            'nickname' => 'batch_unique_next',
            'email' => 'batch_unique_next@example.com',
            'verifiedMobile' => '13800000006',
            'initialPassword' => 'Password123!',
        ]);
        $this->assertSame('batch_unique_next', $result['nickname']);
        $this->assertSame($userCount + 1, $this->getUserService()->countUsers([]));
    }

    public function testCreateUserRejectsInvalidInputAndContinuesAfterFailure()
    {
        $userCount = $this->getUserService()->countUsers([]);

        $this->assertExceptionCode(CommonException::ERROR_PARAMETER_MISSING, function () {
            $this->getBatchService()->createUser([
                'initialPassword' => 'Password123!',
                'email' => 'missing_nickname@example.com',
            ]);
        });
        $this->assertExceptionCode(CommonException::ERROR_PARAMETER_MISSING, function () {
            $this->getBatchService()->createUser([
                'nickname' => null,
                'initialPassword' => 'Password123!',
                'email' => 'null_nickname@example.com',
            ]);
        });
        $this->assertExceptionCode(CommonException::ERROR_PARAMETER_MISSING, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'missing_password',
                'email' => 'missing_password@example.com',
            ]);
        });
        $this->assertExceptionCode(CommonException::ERROR_PARAMETER_MISSING, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'null_password',
                'initialPassword' => null,
                'email' => 'null_password@example.com',
            ]);
        });
        $this->assertExceptionCode(UserException::MOBILE_OR_EMAIL_INVALID, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'no_contact',
                'email' => '',
                'verifiedMobile' => '',
                'initialPassword' => 'Password123!',
            ]);
        });
        $this->assertExceptionCode(UserException::NICKNAME_INVALID, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'ab',
                'email' => 'invalid_nickname@example.com',
                'initialPassword' => 'Password123!',
            ]);
        });
        $this->assertExceptionCode(UserException::EMAIL_INVALID, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'invalid_email',
                'email' => 'invalid-email',
                'initialPassword' => 'Password123!',
            ]);
        });
        $this->assertExceptionCode(UserException::MOBILE_INVALID, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'invalid_mobile',
                'verifiedMobile' => '12345',
                'initialPassword' => 'Password123!',
            ]);
        });
        $this->assertExceptionCode(UserException::PASSWORD_INVALID, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'invalid_password',
                'email' => 'invalid_password@example.com',
                'initialPassword' => '12345678',
            ]);
        });
        $this->assertExceptionCode(UserException::TRUENAME_INVALID, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'invalid_truename',
                'email' => 'invalid_truename@example.com',
                'initialPassword' => 'Password123!',
                'truename' => '张三!',
            ]);
        });
        $this->assertExceptionCode(OrgException::NOTFOUND_ORG, function () {
            $this->getBatchService()->createUser([
                'nickname' => 'invalid_org',
                'email' => 'invalid_org@example.com',
                'initialPassword' => 'Password123!',
                'orgCode' => 'missing-org',
            ]);
        });
        $this->assertSame($userCount, $this->getUserService()->countUsers([]));

        $result = $this->getBatchService()->createUser([
            'nickname' => 'batch_after_failure',
            'email' => 'batch_after_failure@example.com',
            'initialPassword' => 'Password123!',
        ]);
        $this->assertSame('batch_after_failure', $result['nickname']);
        $this->assertSame($userCount + 1, $this->getUserService()->countUsers([]));
    }

    public function testCreateUserHonorsExplicitOrgRegardlessOfOrgFeatureSwitch()
    {
        $org = $this->getOrgService()->createOrg([
            'name' => '批量用户测试机构',
            'code' => 'batch_user_org',
        ]);

        $this->getSettingService()->set('magic', ['enable_org' => 0]);
        $disabledResult = $this->getBatchService()->createUser([
            'nickname' => 'batch_org_disabled',
            'email' => 'batch_org_disabled@example.com',
            'initialPassword' => 'Password123!',
            'orgCode' => $org['orgCode'],
        ]);
        $disabledUser = $this->getUserService()->getUser($disabledResult['id']);

        $this->assertSame($org['orgCode'], $disabledResult['orgCode']);
        $this->assertSame((int) $org['id'], (int) $disabledUser['orgId']);
        $this->assertSame($org['orgCode'], $disabledUser['orgCode']);

        $this->getSettingService()->set('magic', ['enable_org' => 1]);
        $enabledResult = $this->getBatchService()->createUser([
            'nickname' => 'batch_org_enabled',
            'email' => 'batch_org_enabled@example.com',
            'initialPassword' => 'Password123!',
            'orgCode' => $org['orgCode'],
        ]);
        $enabledUser = $this->getUserService()->getUser($enabledResult['id']);

        $this->assertSame($org['orgCode'], $enabledResult['orgCode']);
        $this->assertSame((int) $org['id'], (int) $enabledUser['orgId']);
        $this->assertSame($org['orgCode'], $enabledUser['orgCode']);
    }

    public function testCreateUserUsesCurrentSelectOrgAndFallsBackToRootOrg()
    {
        $org = $this->getOrgService()->createOrg([
            'name' => '默认机构测试',
            'code' => 'batch_default_org',
        ]);
        $currentUser = $this->getCurrentUser();
        $currentUserData = $currentUser->toArray();
        $currentUserData['selectOrg'] = ['id' => $org['id'], 'orgCode' => $org['orgCode']];
        $currentUser->fromArray($currentUserData);

        $selectedResult = $this->getBatchService()->createUser([
            'nickname' => 'batch_selected_org',
            'email' => 'batch_selected_org@example.com',
            'initialPassword' => 'Password123!',
        ]);
        $selectedUser = $this->getUserService()->getUser($selectedResult['id']);

        $this->assertSame($org['orgCode'], $selectedResult['orgCode']);
        $this->assertSame((int) $org['id'], (int) $selectedUser['orgId']);
        $this->assertSame($org['orgCode'], $selectedUser['orgCode']);

        $currentUserData['selectOrg'] = [];
        $currentUser->fromArray($currentUserData);
        $emptyResult = $this->getBatchService()->createUser([
            'nickname' => 'batch_empty_org',
            'email' => 'batch_empty_org@example.com',
            'initialPassword' => 'Password123!',
        ]);
        $emptyUser = $this->getUserService()->getUser($emptyResult['id']);

        $this->assertSame('1.', $emptyResult['orgCode']);
        $this->assertSame(1, (int) $emptyUser['orgId']);

        unset($currentUser->selectOrg);
        unset($currentUser->org);
        $fallbackResult = $this->getBatchService()->createUser([
            'nickname' => 'batch_fallback_org',
            'email' => 'batch_fallback_org@example.com',
            'initialPassword' => 'Password123!',
        ]);
        $fallbackUser = $this->getUserService()->getUser($fallbackResult['id']);

        $this->assertSame('1.', $fallbackResult['orgCode']);
        $this->assertSame(1, (int) $fallbackUser['orgId']);
    }

    private function assertExceptionCode($expectedCode, \Closure $callback)
    {
        try {
            $callback();
            $this->fail('Expected exception code '.$expectedCode);
        } catch (AbstractException $exception) {
            $this->assertSame($expectedCode, $exception->getCode());
        }
    }

    private function assertIso8601($value)
    {
        $this->assertRegExp('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $value);
        $this->assertNotFalse(strtotime($value));
    }

    private function getBatchService()
    {
        return $this->createService('User:UserBatchService');
    }

    private function getUserService()
    {
        return $this->createService('User:UserService');
    }

    private function getOrgService()
    {
        return $this->createService('Org:OrgService');
    }

    private function getSettingService()
    {
        return $this->createService('System:SettingService');
    }
}
