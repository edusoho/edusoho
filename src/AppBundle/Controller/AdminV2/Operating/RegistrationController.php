<?php

namespace AppBundle\Controller\AdminV2\Operating;

use AppBundle\Controller\AdminV2\BaseController;
use Biz\Registration\Service\RegistrationExportService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class RegistrationController extends BaseController
{
    public function indexAction()
    {
        return $this->render('admin-v2/operating/registration/index.html.twig', [
            'menuCode' => 'admin_v2_registration_manage',
            'view' => 'projects',
        ]);
    }

    public function recordsAction()
    {
        $user = $this->getCurrentUser();

        return $this->render('admin-v2/operating/registration/index.html.twig', [
            'menuCode' => 'admin_v2_registration_record',
            'view' => 'records',
            'recordPermissions' => [
                'detail' => $user->hasPermission('admin_v2_registration_record_detail'),
                'download' => $user->hasPermission('admin_v2_registration_record_download'),
                'export' => $user->hasPermission('admin_v2_registration_record_export')
                    && $user->hasPermission('admin_v2_registration_record_download')
                    && $user->hasPermission('custom_export_permission'),
                'configureTypes' => $user->hasPermission('admin_v2_setting_alias_developer_registration'),
            ],
        ]);
    }

    public function recordExportDownloadAction($token)
    {
        $file = $this->getRegistrationExportService()->getExportDownload($token);
        $response = BinaryFileResponse::create($file['path'], 200, [], false);
        $response->headers->set('Content-Type', 'application/zip');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file['fileName']);

        $this->getRegistrationExportService()->recordExportDownload($token);

        return $response;
    }

    /**
     * @return RegistrationExportService
     */
    private function getRegistrationExportService()
    {
        return $this->createService('Registration:RegistrationExportService');
    }
}
