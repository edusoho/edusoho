<?php

namespace AppBundle\Controller\AdminV2\System;

use AppBundle\Common\FileToolkit;
use AppBundle\Controller\AdminV2\BaseController;
use Biz\AI\Constant\AICompanionAssistantConfig;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class AICompanionAssistantController extends BaseController
{
    public function indexAction()
    {
        $this->denyAccessUnlessAgentEnabled();

        return $this->render('admin-v2/system/ai-companion-assistant/index.html.twig', $this->getViewData());
    }

    public function saveAction(Request $request)
    {
        $this->denyAccessUnlessAgentEnabled();
        $name = trim($request->request->get('assistantName', ''));
        if ('' === $name || mb_strlen($name, 'UTF-8') > AICompanionAssistantConfig::MAX_NAME_LENGTH) {
            throw new BadRequestHttpException('助手名称长度需为 1-20 个字符');
        }

        $setting = $this->getSettingService()->get(AICompanionAssistantConfig::SETTING_NAME, []);
        $setting['assistantName'] = $name;
        $this->getSettingService()->set(AICompanionAssistantConfig::SETTING_NAME, $setting);

        return $this->createJsonResponse(['message' => '保存成功']);
    }

    public function uploadAvatarAction(Request $request)
    {
        $this->denyAccessUnlessAgentEnabled();
        $uploadedFile = $request->files->get('file');
        if ($uploadedFile instanceof UploadedFile) {
            $this->validateAvatarFile($uploadedFile, $uploadedFile->getClientOriginalName());
            $file = $this->getFileService()->uploadFile('system', $uploadedFile);
            $fileId = $file['id'];
        } else {
            $fileId = $request->request->get('id');
            $file = $this->getFileService()->getFile($fileId);
            if (empty($file)) {
                throw new BadRequestHttpException('请上传不超过 2MB 的 JPG 或 PNG 图片');
            }
            $objectFile = $this->getFileService()->getFileObject($fileId);
            $parsedFile = $this->getFileService()->parseFileUri($file['uri']);
            $this->validateAvatarFile($objectFile, $parsedFile['name']);
        }

        $parsed = $this->getFileService()->parseFileUri($file['uri']);
        $path = trim($this->container->getParameter('topxia.upload.public_url_path'), '/').'/'.$parsed['path'];

        $setting = $this->getSettingService()->get(AICompanionAssistantConfig::SETTING_NAME, []);
        $oldFileId = empty($setting['assistantAvatarFileId']) ? null : $setting['assistantAvatarFileId'];
        $setting['assistantAvatar'] = ltrim($path, '/');
        $setting['assistantAvatarFileId'] = $fileId;
        $this->getSettingService()->set(AICompanionAssistantConfig::SETTING_NAME, $setting);
        if ($oldFileId && $oldFileId != $fileId) {
            $this->getFileService()->deleteFile($oldFileId);
        }

        return $this->createJsonResponse($this->getAvatarData($setting));
    }

    private function validateAvatarFile($file, $filename)
    {
        if (!FileToolkit::isImageFile($file) || $file->getSize() > AICompanionAssistantConfig::MAX_AVATAR_SIZE) {
            throw new BadRequestHttpException('请上传不超过 2MB 的 JPG 或 PNG 图片');
        }

        $imageInfo = @getimagesize($file->getPathname());
        $imageType = empty($imageInfo[2]) ? null : $imageInfo[2];
        if (!in_array($imageType, [IMAGETYPE_JPEG, IMAGETYPE_PNG])) {
            throw new BadRequestHttpException('仅支持 JPG、JPEG 和 PNG 格式');
        }

        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($extension, ['jpg', 'jpeg', 'png'])) {
            throw new BadRequestHttpException('仅支持 JPG、JPEG 和 PNG 格式');
        }
    }

    public function removeAvatarAction()
    {
        $this->denyAccessUnlessAgentEnabled();
        $setting = $this->getSettingService()->get(AICompanionAssistantConfig::SETTING_NAME, []);
        $oldFileId = empty($setting['assistantAvatarFileId']) ? null : $setting['assistantAvatarFileId'];
        $setting['assistantAvatar'] = '';
        $setting['assistantAvatarFileId'] = '';
        $this->getSettingService()->set(AICompanionAssistantConfig::SETTING_NAME, $setting);
        if ($oldFileId) {
            $this->getFileService()->deleteFile($oldFileId);
        }

        return $this->createJsonResponse($this->getAvatarData($setting));
    }

    private function getViewData()
    {
        $setting = $this->getSettingService()->get(AICompanionAssistantConfig::SETTING_NAME, []);

        return array_merge([
            'assistantName' => AICompanionAssistantConfig::getName($setting),
        ], $this->getAvatarData($setting));
    }

    private function getAvatarData(array $setting)
    {
        $isDefault = empty($setting['assistantAvatar']) || !is_file($this->getWebRoot().'/'.$setting['assistantAvatar']);
        $path = $isDefault ? AICompanionAssistantConfig::DEFAULT_AVATAR_PATH : $setting['assistantAvatar'];

        return [
            'assistantAvatar' => $this->getAbsoluteAssetUrl($path),
            'defaultAvatar' => $this->getAbsoluteAssetUrl(AICompanionAssistantConfig::DEFAULT_AVATAR_PATH),
            'isDefaultAvatar' => $isDefault,
        ];
    }

    private function getAbsoluteAssetUrl($path)
    {
        $url = $this->container->get('assets.default_package_util')->getUrl($path);
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        $request = $this->container->get('request_stack')->getCurrentRequest();
        if (0 === strpos($url, '//')) {
            return $request->getScheme().':'.$url;
        }

        return $request->getSchemeAndHttpHost().'/'.ltrim($url, '/');
    }

    private function getWebRoot()
    {
        return realpath($this->getParameter('kernel.root_dir').'/../web');
    }

    private function denyAccessUnlessAgentEnabled()
    {
        if (!$this->getAIService()->isAgentEnable()) {
            throw new AccessDeniedHttpException('AI 伴学服务未开启');
        }
    }

    private function getAIService()
    {
        return $this->createService('AI:AIService');
    }

    private function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    private function getFileService()
    {
        return $this->createService('Content:FileService');
    }
}
