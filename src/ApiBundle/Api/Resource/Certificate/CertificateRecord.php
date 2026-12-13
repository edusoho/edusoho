<?php

namespace ApiBundle\Api\Resource\Certificate;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Exception\ErrorCode;
use ApiBundle\Api\Resource\AbstractResource;
use AppBundle\Common\ArrayToolkit;
use Biz\Certificate\CertificateException;
use Biz\Certificate\Service\CertificateService;
use Biz\Certificate\Service\RecordService;
use Biz\User\Service\UserService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class CertificateRecord extends AbstractResource
{
    const RECORD_STATUSES = ['valid', 'expired', 'cancelled'];

    const KEYWORD_TYPES = ['truename', 'nickname', 'verifiedMobile', 'email', 'batch', 'code'];

    /**
     * @Access(roles="ROLE_ADMIN,ROLE_SUPER_ADMIN")
     */
    public function search(ApiRequest $request, $id)
    {
        $certificate = $this->getCertificate($id);
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $conditions = $this->prepareSearchConditions($request, $certificate);
        $total = $this->getCertificateRecordService()->count($conditions);
        $records = $this->getCertificateRecordService()->search(
            $conditions,
            ['createdTime' => 'DESC', 'id' => 'DESC'],
            $offset,
            $limit
        );

        return $this->makePagingObject($this->appendRecordData($records), (int) $total, $offset, $limit);
    }

    /**
     * @Access(roles="ROLE_ADMIN,ROLE_SUPER_ADMIN")
     */
    public function get(ApiRequest $request, $id, $recordId)
    {
        $certificate = $this->getCertificate($id);
        if (!$this->isPositiveInteger($recordId)) {
            throw CertificateException::NOTFOUND_RECORD();
        }

        $record = $this->getCertificateRecordService()->get($recordId);
        // 先校验归属和状态，避免读取或渲染其他证书下的学员记录。
        if (empty($record)
            || (int) $record['certificateId'] !== (int) $certificate['id']
            || !in_array($record['status'], self::RECORD_STATUSES, true)) {
            throw CertificateException::NOTFOUND_RECORD();
        }

        $record = $this->appendRecordData([$record])[0];
        $record['certificate'] = $certificate;
        $record['image'] = [
            'mimeType' => 'image/png',
            'encoding' => 'base64',
            'data' => $this->generateCertificateImage($record),
            'fileName' => $this->getImageFileName($certificate['name']),
        ];
        // 验证页按证书编号查找记录，不能只传记录 ID。
        $recordUrl = $this->generateUrl(
            'certificate_record',
            ['recordId' => $record['id'], 'code' => $record['certificateCode']],
            UrlGeneratorInterface::ABSOLUTE_URL
        );
        $record['qrcodeUrl'] = $this->generateUrl(
            'common_qrcode',
            ['text' => $recordUrl],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        return $record;
    }

    protected function getCertificate($id)
    {
        if (!$this->isPositiveInteger($id)) {
            throw CertificateException::NOTFOUND_CERTIFICATE();
        }

        $certificate = $this->getCertificateService()->get($id);
        if (empty($certificate)) {
            throw CertificateException::NOTFOUND_CERTIFICATE();
        }

        return $certificate;
    }

    protected function getOffsetAndLimit(ApiRequest $request)
    {
        // 父类会自动修正分页值；本接口对非法参数明确返回 400。
        $offset = $request->query->get('offset', self::DEFAULT_PAGING_OFFSET);
        $limit = $request->query->get('limit', self::DEFAULT_PAGING_LIMIT);
        if (!$this->isIntegerInRange($offset, 0, PHP_INT_MAX)
            || !$this->isIntegerInRange($limit, 1, self::MAX_PAGING_LIMIT)) {
            throw new BadRequestHttpException('Invalid offset or limit.', null, ErrorCode::INVALID_ARGUMENT);
        }

        return [(int) $offset, (int) $limit];
    }

    protected function prepareSearchConditions(ApiRequest $request, array $certificate)
    {
        // 查询范围由服务端固定，客户端只能提供下面允许的筛选项。
        $conditions = [
            'certificateId' => $certificate['id'],
            'statuses' => self::RECORD_STATUSES,
        ];
        $status = $request->query->get('status', 'all');
        if ('all' !== $status) {
            if (!in_array($status, self::RECORD_STATUSES, true)) {
                throw new BadRequestHttpException('Invalid status.', null, ErrorCode::INVALID_ARGUMENT);
            }
            $conditions['status'] = $status;
        }

        $keywordType = $request->query->get('keywordType', '');
        $keyword = $request->query->get('keyword', '');
        if (!is_string($keywordType) || !is_string($keyword)) {
            throw new BadRequestHttpException('Invalid keywordType or keyword.', null, ErrorCode::INVALID_ARGUMENT);
        }
        $keyword = trim($keyword);
        // "0" 也是有效关键字，不能使用 empty() 判断。
        if (('' === $keywordType) !== ('' === $keyword)) {
            throw new BadRequestHttpException('keywordType and keyword must be provided together.', null, ErrorCode::INVALID_ARGUMENT);
        }
        if ('' === $keywordType) {
            return $conditions;
        }
        if (!in_array($keywordType, self::KEYWORD_TYPES, true)) {
            throw new BadRequestHttpException('Invalid keywordType.', null, ErrorCode::INVALID_ARGUMENT);
        }

        // 无匹配时用 [-1]，防止 DAO 忽略空 ID 数组后返回全部记录。
        if ('code' === $keywordType) {
            $conditions['certificateCode'] = $keyword;
        } elseif ('batch' === $keywordType) {
            $targets = $this->getCertificateStrategy($certificate['targetType'])->findTargetsByTargetTitle($keyword);
            $conditions['targetIds'] = empty($targets) ? [-1] : ArrayToolkit::column($targets, 'id');
        } else {
            if ('truename' === $keywordType) {
                $users = $this->getUserService()->searchUserProfiles([$keywordType => $keyword], [], 0, PHP_INT_MAX, ['id']);
            } else {
                $users = $this->getUserService()->searchUsers([$keywordType => $keyword], [], 0, PHP_INT_MAX, ['id']);
            }
            $conditions['userIds'] = empty($users) ? [-1] : ArrayToolkit::column($users, 'id');
        }

        return $conditions;
    }

    protected function appendRecordData(array $records)
    {
        if (empty($records)) {
            return [];
        }

        $userIds = array_values(array_unique(ArrayToolkit::column($records, 'userId')));
        $users = $this->getUserService()->findUsersByIds($userIds);
        $profiles = $this->getUserService()->findUserProfilesByIds($userIds);
        $targets = [];
        foreach (ArrayToolkit::group($records, 'targetType') as $type => $typeRecords) {
            $targetIds = array_values(array_unique(ArrayToolkit::column($typeRecords, 'targetId')));
            $targets[$type] = $this->getCertificateStrategy($type)->findTargetsByIds($targetIds);
        }

        foreach ($records as &$record) {
            $user = $users[$record['userId']] ?? [];
            $record['user'] = [
                'id' => (int) $record['userId'],
                'nickname' => !empty($user['destroyed']) ? '账号已注销' : ($user['nickname'] ?? ''),
                'truename' => $profiles[$record['userId']]['truename'] ?? '',
            ];
            $record['target'] = [
                'type' => $record['targetType'],
                'id' => (int) $record['targetId'],
                'title' => $targets[$record['targetType']][$record['targetId']]['title'] ?? '',
            ];
        }

        return array_values($records);
    }

    protected function generateCertificateImage(array $record)
    {
        try {
            $image = $this->getCertificateStrategy($record['targetType'])->getCertificateImg($record, true);
        } catch (\Throwable $e) {
            // Symfony 3.4 的 HttpException 只接受 Exception 作为 previous。
            $previous = $e instanceof \Exception ? $e : new \RuntimeException($e->getMessage(), 0, $e);
            throw new HttpException(500, 'Certificate image generation failed.', $previous, [], ErrorCode::INTERNAL_SERVER_ERROR);
        }

        $imageData = is_string($image) ? base64_decode($image, true) : false;
        $imageInfo = false === $imageData ? false : @getimagesizefromstring($imageData);
        if (empty($imageInfo) || IMAGETYPE_PNG !== $imageInfo[2]) {
            throw new HttpException(500, 'Certificate image generation failed.', null, [], ErrorCode::INTERNAL_SERVER_ERROR);
        }

        // 仅检查图片头无法发现损坏的数据，实际解码后再返回给调用方。
        $decodedImage = @imagecreatefromstring($imageData);
        if (false === $decodedImage) {
            throw new HttpException(500, 'Certificate image generation failed.', null, [], ErrorCode::INTERNAL_SERVER_ERROR);
        }
        imagedestroy($decodedImage);

        return base64_encode($imageData);
    }

    protected function getImageFileName($certificateName)
    {
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $certificateName);
        $name = trim(str_replace(['/', '\\', '"', "'"], '', $name), " .\t\n\r\0\x0B");

        return ('' === $name ? 'certificate' : $name).'.png';
    }

    private function isPositiveInteger($value)
    {
        return $this->isIntegerInRange($value, 1, PHP_INT_MAX);
    }

    private function isIntegerInRange($value, $min, $max)
    {
        return (is_int($value) || is_string($value))
            && false !== filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    }

    protected function getCertificateStrategy($type)
    {
        return $this->getBiz()->offsetGet('certificate.strategy_context')->createStrategy($type);
    }

    /**
     * @return CertificateService
     */
    protected function getCertificateService()
    {
        return $this->service('Certificate:CertificateService');
    }

    /**
     * @return RecordService
     */
    protected function getCertificateRecordService()
    {
        return $this->service('Certificate:RecordService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->service('User:UserService');
    }
}
