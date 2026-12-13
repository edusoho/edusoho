<?php

namespace Biz\Certificate\Strategy;

use AppBundle\Util\CdnUrl;
use Biz\Certificate\Certificate;
use Biz\Certificate\ImgBuilder\ImgBuilder;
use Biz\Certificate\Service\CertificateService;
use Biz\Certificate\Service\RecordService;
use Biz\Certificate\Service\TemplateService;
use Biz\Content\Service\FileService;
use Biz\User\Service\UserService;
use Codeages\Biz\Framework\Context\Biz;

abstract class BaseStrategy
{
    const ISSUE_LIMIT = 50;

    /**
     * @var Biz
     */
    protected $biz;

    public function __construct($biz)
    {
        $this->biz = $biz;
    }

    abstract public function getTargetModal();

    abstract public function count($conditions);

    abstract public function search($conditions, $orderBys, $start, $limit);

    abstract public function getTarget($targetId);

    abstract public function findTargetsByIds($targetIds);

    abstract public function findTargetsByTargetTitle($targetTitle);

    abstract public function issueCertificate($certificate);

    /**
     * @param $targetId
     * @param $status
     *
     * @return mixed
     *               标记源资源状态，这样可以在搜索时过滤掉未发布资源关联的证书
     */
    abstract public function updateCertificateTargetStatus($targetId, $status);

    abstract protected function getTargetContentVariables($record, $content);

    public function getCertificateImg($record, $showUnissuedCompany = false)
    {
        $certificate = $this->getCertificateService()->get($record['certificateId']);
        if (empty($certificate)) {
            return '';
        }

        $template = $this->getTemplateService()->get($certificate['templateId']);
        if ($certificate['targetType'] != $template['targetType']) {
            return '';
        }

        $user = $this->getUserService()->getUserAndProfile($record['userId']);
        $recipientVariables = [
            '$name$' => $user['truename'] ?? '',
            '$username$' => $user['nickname'] ?? '',
            '$idcard$' => $user['idcard'] ?? '',
        ];
        $certificateContent = implode('', explode("\r\n", trim($template['certificateContent'])));
        $canShowCompany = $showUnissuedCompany || in_array($record['status'] ?? '', ['valid', 'expired'], true);
        $contentVariables = $recipientVariables + [
            // 公司来自学员资料，正文的排版标签由模板提供。
            '$company$' => $canShowCompany ? ImgBuilder::stripContentFormatting($user['company'] ?? '') : '',
        ] + $this->getTargetContentVariables($record, $certificateContent);

        $certificate = new Certificate();
        $certificate->setCertificateParams([
            'certificateTitle' => $template['certificateName'],
            'certificateQrCodeUrl' => empty($template['qrCodeSet']) ? '' : $this->generateUrl('certificate_record', ['recordId' => $record['id'], 'code' => $record['certificateCode']], 0),
            'certificateRecipient' => strtr($template['recipientContent'], $recipientVariables),
            'certificateContent' => $certificateContent,
            'certificateCode' => $record['certificateCode'],
            'certificateExpiryTime' => empty($record['expiryTime']) ? '长期有效' : date('Y-m-d', $record['expiryTime']),
            'certificateIssueTime' => date('Y-m-d', $record['issueTime']),
            'certificateStamp' => empty($template['stamp']) ? '' : $this->getFileService()->parseFileUri($template['stamp'])['fullpath'],
            'certificateBasemap' => empty($template['basemap']) ? "../web/static-dist/app/img/admin-v2/{$template['styleType']}_basemap.jpg" : $this->getFileService()->parseFileUri($template['basemap'])['fullpath'],
        ], $contentVariables);

        return $this->getImgBuilder($template['styleType'])->getCertificateImgByBase64($certificate, 0.5);
    }

    protected function generateUrl($name, $parameters, $referenceType)
    {
        global $kernel;

        return $kernel->getContainer()->get('router')->generate($name, $parameters, $referenceType);
    }

    protected function getWebExtension()
    {
        global $kernel;

        return $kernel->getContainer()->get('web.twig.extension');
    }

    protected function getAssetUrl($path)
    {
        if (empty($path)) {
            return '';
        }
        $path = $this->getBaseUrl()."/{$path}";

        return $path;
    }

    protected function getHttpHost()
    {
        return $this->getSchema()."://{$_SERVER['HTTP_HOST']}";
    }

    protected function getSchema()
    {
        $https = empty($_SERVER['HTTPS']) ? '' : $_SERVER['HTTPS'];
        if (!empty($https) && 'off' !== strtolower($https)) {
            return 'https';
        }

        return 'http';
    }

    protected function getCdn($type = 'default')
    {
        $cdn = new CdnUrl();

        return $cdn->get($type);
    }

    protected function getBaseUrl($type = 'default')
    {
        $cdnUrl = $this->getCdn($type);
        if (!empty($cdnUrl)) {
            return $this->getSchema().':'.$cdnUrl;
        }

        return $this->getHttpHost();
    }

    protected function getImgBuilder($type)
    {
        return $this->biz['certificate.img_builder.'.$type];
    }

    /**
     * @return RecordService
     */
    protected function getRecordService()
    {
        return $this->biz->service('Certificate:RecordService');
    }

    /**
     * @return CertificateService
     */
    protected function getCertificateService()
    {
        return $this->biz->service('Certificate:CertificateService');
    }

    /**
     * @return TemplateService
     */
    protected function getTemplateService()
    {
        return $this->biz->service('Certificate:TemplateService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->biz->service('User:UserService');
    }

    /**
     * @return FileService
     */
    protected function getFileService()
    {
        return $this->biz->service('Content:FileService');
    }
}
