<?php

namespace ApiBundle\Api\Resource\RegistrationRecordExport;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RegistrationApiResource;
use Biz\Registration\RegistrationException;
use Biz\Registration\Service\RegistrationExportService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class RegistrationRecordExport extends RegistrationApiResource
{
    /**
     * @Access(permissions="admin_v2_registration_record_export")
     */
    public function add(ApiRequest $request)
    {
        $this->assertCsrfToken($request);

        $recordNos = $request->request->get('recordNos');
        if (!is_array($recordNos) || array_diff(array_keys($request->request->all()), ['recordNos'])) {
            throw RegistrationException::EXPORT_SELECTION_INVALID();
        }

        return new JsonResponse(
            $this->getExportService()->createExportTask($recordNos),
            Response::HTTP_ACCEPTED
        );
    }

    /**
     * @Access(permissions="admin_v2_registration_record_export")
     */
    public function get(ApiRequest $request, $token)
    {
        return $this->getExportService()->getExportTask($token);
    }

    /**
     * @return RegistrationExportService
     */
    private function getExportService()
    {
        return $this->service('Registration:RegistrationExportService');
    }
}
