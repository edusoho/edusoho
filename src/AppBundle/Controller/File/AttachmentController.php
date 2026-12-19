<?php

namespace AppBundle\Controller\File;

use AppBundle\Component\File\AttachmentSessionSigner;
use AppBundle\Component\File\CloudAttachmentResponse;
use AppBundle\Controller\BaseController;
use AppBundle\Util\UploaderToken;
use Biz\File\Service\AttachmentAccessService;
use Biz\File\Service\UploadFileService;
use Biz\File\UploadFileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Topxia\Service\Common\ServiceKernel;

class AttachmentController extends BaseController
{
    public function uploadAction(Request $request)
    {
        $query = $request->query->all();
        $useSeajs = $request->query->get('useSeajs', false);
        $module = $request->query->get('module', '');
        $parser = new UploaderToken();
        $params = $parser->parse($query['token']);

        if (!$params) {
            return $this->createJsonResponse(['error' => '上传授权码不正确，请重试！']);
        }

        $template = 'attachment/upload-modal.html.twig';
        if ($useSeajs) {
            $template = 'attachment/seajs-upload-modal.html.twig';
        }

        $attachmentSetting = $this->setting('cloud_attachment', []);

        return $this->render($template, [
            'token' => $query['token'],
            'idsClass' => $query['idsClass'],
            'listClass' => $query['listClass'],
            'module' => $module,
            'targetType' => $params['targetType'],
            'targetId' => $params['targetId'],
            'fileSize' => empty($attachmentSetting['fileSize']) ? 0 : $attachmentSetting['fileSize'],
        ]);
    }

    public function formFieldsAction(Request $request, $targetType, $targetId)
    {
        $targets = explode('.', $targetType);
        $type = 'attachment';
        $attachments = $this->getUploadFileService()->findUseFilesByTargetTypeAndTargetIdAndType($targetType, $targetId, $type);

        return $this->render('attachment/form-fields.html.twig', [
            'target' => array_shift($targets),
            'targetType' => $targetType,
            'fileType' => array_pop($targets),
            'type' => 'attachment',
            'useType' => $request->query->get('useType', false),
            'showLabel' => $request->query->get('showLabel', true),
            'useSeajs' => $request->query->get('useSeajs', false),
            'attachments' => $attachments,
            'currentTarget' => $request->query->get('currentTarget', ''),
        ]);
    }

    public function listAction(Request $request, $targetType, $targetId)
    {
        $type = 'attachment';

        return $this->render('attachment/list.html.twig', [
            'attachments' => $this->getUploadFileService()->findUseFilesByTargetTypeAndTargetIdAndType($targetType, $targetId, $type),
        ]);
    }

    public function previewAction(Request $request, $id)
    {
        if (!$this->getCurrentUser()->isLogin()) {
            return new Response('', 401);
        }
        if (!$this->getAttachmentAccessService()->getFileForPreview($id)) {
            return new Response('', 403);
        }

        return $this->render('attachment/preview.html.twig', [
            'id' => $id,
        ]);
    }

    public function directVideoPreviewAction(Request $request, $id)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin()) {
            return new Response('', 401);
        }
        if (!$this->allowPreview('preview', $user['id'])) {
            return $this->denyVideo($id, 'preview_limit', 429);
        }

        $admin = 'attachment_admin_direct_video_preview' === $request->attributes->get('_route');
        $use = $this->getAttachmentAccessService()->getVideoForPreview($id, $request->query->get('useId'), $admin);
        if (!$use) {
            return $this->denyVideo($id, 'preview_denied');
        }

        if (!$request->hasSession()) {
            return $this->denyVideo($id, 'invalid_preview');
        }
        $token = AttachmentSessionSigner::sign($request->getSession(), 'attachment_video', $user['id'], [
            'fileId' => $use['fileId'], 'useId' => $use['id'], 'admin' => $admin,
        ]);
        $response = $this->render('attachment/direct-video-preview.html.twig', [
            'url' => $this->generateUrl('attachment_video_stream', ['id' => $use['fileId'], 'token' => $token]),
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function videoStreamAction(Request $request, $id)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin()) {
            return new Response('', 401);
        }
        if (!$this->allowPreview('stream', $user['id'])) {
            return $this->denyVideo($id, 'stream_limit', 429);
        }

        // Keep a stable player URL. Renew the cloud URL only after checking the current reference.
        $context = $request->hasSession() ? AttachmentSessionSigner::verify(
            $request->getSession(), 'attachment_video', $user['id'], $request->query->get('token')
        ) : null;
        if (!$context || (string) $context['fileId'] !== (string) $id) {
            return $this->denyVideo($id, 'invalid_preview');
        }

        $use = $this->getAttachmentAccessService()->getVideoForPreview($id, $context['useId'], $context['admin']);
        if (!$use) {
            return $this->denyVideo($id, 'stream_denied');
        }
        $file = $this->getUploadFileService()->getDownloadMetas($use['fileId'], true);
        if (empty($file['url'])) {
            return new Response('', 502);
        }

        return $this->getCloudAttachmentResponse()->create($request, $file['url']);
    }

    protected function getCloudAttachmentResponse()
    {
        return new CloudAttachmentResponse();
    }

    protected function allowPreview($action, $userId)
    {
        // Browsers request several ranges for one video, especially while seeking.
        $limiter = $this->getPreviewRateLimiter($action);

        return $limiter->check($userId) > 0;
    }

    private function denyVideo($id, $reason, $status = 403)
    {
        $this->getLogService()->warning('upload_file', $reason, '拒绝视频预览', [
            'fileId' => (int) $id, 'userId' => $this->getCurrentUser()['id'],
        ]);

        return new Response('', $status);
    }

    public function playerAction(Request $request, $id)
    {
        if (!$this->getCurrentUser()->isLogin()) {
            return new Response('', 401);
        }
        $file = $this->getAttachmentAccessService()->getFileForPreview($id);
        if (!$file) {
            return new Response('', 403);
        }

        return $this->forward('AppBundle:MaterialLib/GlobalFilePlayer:player', [
            'request' => $request,
            'globalId' => $file['globalId'],
        ]);
    }

    public function downloadAction(Request $request, $id)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin()) {
            return new Response('', 401);
        }

        $attachment = $this->getAttachmentAccessService()->getAttachmentForDownload($id);
        if (!$attachment) {
            $this->getLogService()->warning('upload_file', 'attachment_download_denied', '拒绝附件下载', [
                'useId' => (int) $id, 'userId' => $user['id'],
            ]);

            return new Response('', 403);
        }

        // Keep course material restrictions (including VIP and activity rules).
        if ('courseMaterial' === $attachment['targetType']) {
            return $this->forward('AppBundle:Course/Material:download', [
                'courseId' => $attachment['courseId'], 'materialId' => $attachment['targetId'],
            ]);
        }

        return $this->forward('AppBundle:UploadFile:download', [
            'request' => $request,
            'fileId' => $attachment['fileId'],
        ]);
    }

    public function fileShowAction(Request $request, $fileId)
    {
        $module = $request->query->get('module', '');
        if (!$this->getCurrentUser()->isLogin()) {
            return new Response('', 401);
        }
        $file = $this->getAttachmentAccessService()->getFileForDisplay($fileId);
        if (!$file) {
            return new Response('', 403);
        }
        $attachment = ['file' => $file];

        $template = 'attachment/file-item.html.twig';
        if ('simple' == $module) {
            $template = 'testpaper/subject/file-simple-item.html.twig';
        }

        return $this->render($template, [
            'attachment' => $attachment,
        ]);
    }

    public function deleteAction(Request $request, $id)
    {
        $previewType = $request->query->get('type', 'attachment');
        if ('attachment' == $previewType) {
            $this->getUploadFileService()->deleteUseFile($id);
        } else {
            if ($this->getUploadFileService()->canManageFile($id)) {
                $this->getUploadFileService()->deleteFile($id);
            } else {
                $this->createNewException(UploadFileException::FORBIDDEN_MANAGE_FILE());
            }
        }

        return $this->createJsonResponse(['msg' => 'ok']);
    }

    /**
     * @return UploadFileService
     */
    protected function getUploadFileService()
    {
        return $this->createService('File:UploadFileService');
    }

    protected function getServiceKernel()
    {
        return ServiceKernel::instance();
    }

    protected function getPreviewRateLimiter($action)
    {
        $factory = $this->getBiz()['ratelimiter.factory'];

        return $factory('attachment_video_'.$action, 'stream' === $action ? 180 : 30, 60);
    }

    /**
     * @return AttachmentAccessService
     */
    protected function getAttachmentAccessService()
    {
        return $this->createService('File:AttachmentAccessService');
    }
}
