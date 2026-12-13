<?php

namespace ApiBundle\Api\Resource\Registration;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RegistrationApiResource;
use Biz\Registration\Service\RegistrationRecordService;

class RegistrationFileFinish extends RegistrationApiResource
{
    /**
     * @Access(roles="ROLE_USER")
     */
    public function add(ApiRequest $request, $id)
    {
        $this->assertCsrfToken($request);

        return $this->getRegistrationRecordService()->finishFileUpload(
            $id,
            $this->getCurrentUser()->getId(),
            $request->request->all()
        );
    }

    /**
     * @return RegistrationRecordService
     */
    private function getRegistrationRecordService()
    {
        return $this->service('Registration:RegistrationRecordService');
    }
}
