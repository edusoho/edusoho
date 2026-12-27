<?php

namespace Biz\User\Service\Impl;

use AppBundle\Common\SimpleValidator;
use Biz\BaseService;
use Biz\Common\BatchTransaction;
use Biz\Common\CommonException;
use Biz\Org\OrgException;
use Biz\User\Service\UserBatchService;
use Biz\User\Support\PasswordValidator;
use Biz\User\UserException;

class UserBatchServiceImpl extends BaseService implements UserBatchService
{
    public function createUser(array $item, $createdIp = '')
    {
        $createdIp = is_string($createdIp) ? $createdIp : '';

        return (new BatchTransaction($this->biz))->run(function () use ($item, $createdIp) {
            if (!array_key_exists('nickname', $item) || null === $item['nickname']
                || !array_key_exists('initialPassword', $item) || null === $item['initialPassword']) {
                $this->createNewException(CommonException::ERROR_PARAMETER_MISSING());
            }

            $nickname = (string) $item['nickname'];
            $initialPassword = (string) $item['initialPassword'];
            $email = isset($item['email']) ? (string) $item['email'] : '';
            $verifiedMobile = isset($item['verifiedMobile']) ? (string) $item['verifiedMobile'] : '';
            $truename = isset($item['truename']) ? trim((string) $item['truename']) : '';
            $orgCode = isset($item['orgCode']) ? (string) $item['orgCode'] : '';

            if ('' === $email && '' === $verifiedMobile) {
                $this->createNewException(UserException::MOBILE_OR_EMAIL_INVALID());
            }

            if (!SimpleValidator::nickname($nickname)) {
                $this->createNewException(UserException::NICKNAME_INVALID());
            }

            $userService = $this->createService('User:UserService');

            if (!$userService->isNicknameAvaliable($nickname)) {
                $this->createNewException(UserException::NICKNAME_EXISTED());
            }

            if ('' !== $email) {
                if (!SimpleValidator::email($email)) {
                    $this->createNewException(UserException::EMAIL_INVALID());
                }

                if (!$userService->isEmailAvaliable($email)) {
                    $this->createNewException(UserException::EMAIL_EXISTED());
                }
            }

            if ('' !== $verifiedMobile) {
                if (!SimpleValidator::mobile($verifiedMobile)) {
                    $this->createNewException(UserException::MOBILE_INVALID());
                }

                if (!$userService->isMobileAvaliable($verifiedMobile)) {
                    $this->createNewException(UserException::MOBILE_EXISTED());
                }
            }

            if (!PasswordValidator::validate($initialPassword)) {
                $this->createNewException(UserException::PASSWORD_INVALID());
            }

            if ('' !== $truename && !SimpleValidator::truename($truename)) {
                $this->createNewException(UserException::TRUENAME_INVALID());
            }

            $org = $this->resolveOrg($orgCode);
            $registerTypes = [];
            if ('' !== $email) {
                $registerTypes[] = 'email';
            }

            if ('' !== $verifiedMobile) {
                $registerTypes[] = 'mobile';
            }

            $user = $userService->register([
                'nickname' => $nickname,
                'email' => $email,
                'verifiedMobile' => $verifiedMobile,
                'mobile' => $verifiedMobile,
                'password' => $initialPassword,
                'truename' => $truename,
                'createdIp' => $createdIp,
                'type' => 'import',
                'providerType' => 'default',
                'passwordInit' => 1,
                'emailVerified' => '' === $email ? 0 : 1,
                'orgId' => $org['id'],
                'orgCode' => $org['orgCode'],
            ], $registerTypes);

            $profile = $userService->getUserProfile($user['id']);

            return [
                'id' => (int) $user['id'],
                'uuid' => (string) $user['uuid'],
                'nickname' => (string) $user['nickname'],
                'email' => '' === $email ? '' : (string) $user['email'],
                'verifiedMobile' => '' === $verifiedMobile ? '' : (string) $user['verifiedMobile'],
                'truename' => empty($profile['truename']) ? '' : (string) $profile['truename'],
                'orgCode' => (string) $org['orgCode'],
                'createdTime' => date('c', $user['createdTime']),
                'updatedTime' => date('c', $user['updatedTime']),
            ];
        });
    }

    private function resolveOrg($orgCode)
    {
        if ('' !== $orgCode) {
            $org = $this->createService('Org:OrgService')->getOrgByOrgCode($orgCode);
            if (empty($org)) {
                $this->createNewException(OrgException::NOTFOUND_ORG());
            }

            return ['id' => $org['id'], 'orgCode' => $org['orgCode']];
        }

        try {
            $org = $this->getCurrentUser()->getSelectOrg();
        } catch (\Throwable $e) {
            $org = [];
        }

        if (!empty($org['id']) && !empty($org['orgCode'])) {
            return ['id' => $org['id'], 'orgCode' => $org['orgCode']];
        }

        return ['id' => 1, 'orgCode' => '1.'];
    }
}
