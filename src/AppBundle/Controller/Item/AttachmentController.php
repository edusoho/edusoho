<?php

namespace AppBundle\Controller\Item;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Component\File\AttachmentSessionSigner;
use AppBundle\Component\File\CloudAttachmentResponse;
use AppBundle\Component\File\CourseAttachmentPreview;
use AppBundle\Controller\BaseController;
use Biz\CloudFile\Service\CloudFileService;
use Biz\CloudPlatform\Service\ResourceFacadeService;
use Biz\File\Service\UploadFileService;
use Biz\MaterialLib\Service\MaterialLibService;
use Biz\QuestionBank\Service\ItemAttachmentAccessService;
use Biz\QuestionBank\Service\QuestionBankService;
use Biz\System\Service\SettingService;
use Codeages\Biz\ItemBank\Item\Service\AttachmentService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class AttachmentController extends BaseController
{
    const DOWNLOAD_TOKEN = 'item_attachment_download';

    public function initUploadAction(Request $request)
    {
        $token = $request->query->get('uploaderToken');
        $params = $this->parseToken($token);

        if (!$params) {
            return $this->createJsonResponse(['error' => '上传授权码不正确，请重试！']);
        }

        $params = array_merge($request->query->all(), $params);

        $result = $this->getUploadFileService()->initUploadAttachment($params);
        $result['uploadProxyUrl'] = $this->generateUrl('uploader_entry', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $result['authUrl'] = $this->generateUrl('uploader_auth', [], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->createJsonpResponse($result, $request->query->get('callback'));
    }

    public function finishUploadAction(Request $request)
    {
        $token = $request->query->get('uploaderToken');
        $params = $this->parseToken($token);

        if (!$params) {
            return $this->createJsonResponse(['error' => '上传授权码不正确，请重试！']);
        }

        $params = array_merge($request->query->all(), $params);

        try {
            $file = $this->getUploadFileService()->finishUploadAttachment($params);
        } catch (\Exception $e) {
            return $this->createJsonpResponse(['error' => $e->getMessage()], $request->query->get('callback'), method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500);
        }

        return $this->createJsonpResponse($file, $request->query->get('callback'));
    }

    public function deleteAction(Request $request)
    {
        $id = $request->request->get('id', 0);
        if (!$this->getCurrentUser()->isLogin()) {
            return $this->denied('delete', $id, 401);
        }
        $context = ArrayToolkit::parts($request->request->all(), ['answerRecordId', 'bankId', 'itemBankId']);
        if (!$this->getItemAttachmentAccessService()->canDelete($id, $context)) {
            return $this->denied('delete', $id);
        }

        $result = $this->getUploadFileService()->deleteAttachment($id);
        if ($result) {
            return $this->createJsonResponse(['result' => true, 'msg' => '附件删除成功']);
        }

        return $this->createJsonResponse(['result' => false, 'msg' => '附件删除失败']);
    }

    public function previewAction(Request $request)
    {
        return $this->readAttachment($request, 'preview');
    }

    public function downloadAction(Request $request)
    {
        return $this->readAttachment($request, 'download');
    }

    public function streamAction(Request $request)
    {
        return $this->readAttachment($request, 'stream');
    }

    private function readAttachment(Request $request, $action)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin()) {
            return $this->denied($action, 0, 401);
        }
        $limiter = $this->getAttachmentRateLimiter($action);
        if (0 === $limiter->check($user->getId())) {
            return $this->denied($action, 0, 429);
        }

        if ('stream' === $action) {
            $token = $request->hasSession() ? AttachmentSessionSigner::verify(
                $request->getSession(), self::DOWNLOAD_TOKEN, $user->getId(), $request->query->get('token')
            ) : null;
            if (empty($token['id'])) {
                return $this->denied($action, 0);
            }
            $id = $token['id'];
            $context = $token['context'];
        } else {
            $id = $request->request->get('id');
            $context = ArrayToolkit::parts($request->request->all(), ['answerRecordId', 'answerSceneId', 'bankId', 'itemBankId']);
            if ($request->request->has('previewToken')) {
                $preview = $request->hasSession() ? AttachmentSessionSigner::verify(
                    $request->getSession(), CourseAttachmentPreview::PURPOSE, $user->getId(), $request->request->get('previewToken')
                ) : null;
                if (!$preview || isset($context['answerRecordId']) || isset($context['answerSceneId'])) {
                    return $this->denied($action, $id);
                }
                $context = ['coursePreview' => $preview];
            }
        }
        $attachment = $this->getItemAttachmentAccessService()->getForRead($id, $context, 'preview' !== $action);
        if (!$attachment) {
            return $this->denied($action, $id);
        }

        if ('download' === $action) {
            if (!$request->hasSession()) {
                return $this->denied($action, $id);
            }
            $token = AttachmentSessionSigner::sign($request->getSession(), self::DOWNLOAD_TOKEN, $user->getId(), [
                'id' => $attachment['id'], 'context' => $context, 'binding' => $this->attachmentBinding($attachment),
            ]);
            $url = $this->generateUrl('item_attachment_stream', ['token' => $token]);

            return $this->createJsonResponse(['result' => true, 'msg' => '', 'url' => $url], 200, ['Cache-Control' => 'private, no-store']);
        }
        if ('stream' === $action) {
            if ($this->attachmentBinding($attachment) !== $token['binding']) {
                return $this->denied($action, $id);
            }
            $file = $this->getUploadFileService()->downloadAttachment($attachment['id'], true);
            if (empty($file['url'])) {
                return $this->createJsonResponse(['result' => false, 'msg' => '获取文件失败', 'url' => ''], 502);
            }

            return $this->getCloudAttachmentResponse()->create($request, $file['url'], $attachment['file_name']);
        }

        $file = $this->getCloudFileService()->getByGlobalId($attachment['global_id']);
        if (empty($file)) {
            return $this->createJsonResponse(['result' => false, 'msg' => '文件不存在', 'data' => []]);
        }

        $ssl = $request->isSecure() ? true : false;
        if (in_array($file['type'], ['video', 'ppt', 'document', 'audio'])) {
            return $this->globalPlayer($file, $ssl);
        }

        return $this->createJsonResponse(['result' => false, 'msg' => '无法预览该类文件', 'data' => []]);
    }

    private function attachmentBinding(array $attachment)
    {
        return hash('sha256', json_encode([
            $attachment['global_id'], $attachment['target_type'], (int) $attachment['target_id'], $attachment['module'],
        ]));
    }

    protected function getCloudAttachmentResponse()
    {
        return new CloudAttachmentResponse();
    }

    protected function globalPlayer($file, $ssl)
    {
        $user = $this->getCurrentUser();
        $player = $this->getResourceFacadeService()->getPlayerContext($file);

        return $this->createJsonResponse(['result' => true, 'msg' => '', 'data' => [
            'token' => $player['token'],
            'resNo' => $file['globalId'],
            'user' => ['id' => $user['id'], 'name' => $user['nickname']],
            'type' => $file['type'],
        ]], 200, ['Cache-Control' => 'private, no-store']);
    }

    private function denied($action, $id, $status = 403)
    {
        $this->getBiz()['logger']->warning('item_attachment.denied', [
            'userId' => $this->getCurrentUser()->getId(), 'attachmentId' => is_scalar($id) ? (int) $id : 0,
            'action' => $action, 'status' => $status,
        ]);
        $messages = [401 => '用户未登录', 403 => '您无权访问该附件', 429 => '操作过于频繁，请稍后再试'];

        return $this->createJsonResponse(['result' => false, 'msg' => $messages[$status], 'data' => [], 'url' => ''], $status);
    }

    protected function parseToken($token)
    {
        $setting = $this->getSettingService()->get('storage', []);
        $accessKey = empty($setting['cloud_access_key']) ? '' : $setting['cloud_access_key'];
        $secretKey = empty($setting['cloud_secret_key']) ? '' : $setting['cloud_secret_key'];

        return $this->getAttachmentService()->parseToken($token, $accessKey, $secretKey);
    }

    /**
     * @return AttachmentService
     */
    protected function getAttachmentService()
    {
        return $this->getBiz()->service('ItemBank:Item:AttachmentService');
    }

    /**
     * @return SettingService
     */
    private function getSettingService()
    {
        return $this->getBiz()->service('System:SettingService');
    }

    /**
     * @return UploadFileService
     */
    protected function getUploadFileService()
    {
        return $this->getBiz()->service('File:UploadFileService');
    }

    /**
     * @return QuestionBankService
     */
    protected function getQuestionBankService()
    {
        return $this->getBiz()->service('QuestionBank:QuestionBankService');
    }

    /**
     * @return CloudFileService
     */
    protected function getCloudFileService()
    {
        return $this->createService('CloudFile:CloudFileService');
    }

    /**
     * @return MaterialLibService
     */
    protected function getMaterialLibService()
    {
        return $this->createService('MaterialLib:MaterialLibService');
    }

    /**
     * @return ResourceFacadeService
     */
    protected function getResourceFacadeService()
    {
        return $this->createService('CloudPlatform:ResourceFacadeService');
    }

    protected function getAttachmentRateLimiter($action)
    {
        $factory = $this->getBiz()['ratelimiter.factory'];

        return $factory('item_attachment.'.$action, 120, 60);
    }

    /**
     * @return ItemAttachmentAccessService
     */
    protected function getItemAttachmentAccessService()
    {
        return $this->createService('QuestionBank:ItemAttachmentAccessService');
    }
}
