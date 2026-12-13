<?php

namespace ApiBundle\Api\Resource\Registration;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RegistrationApiResource;
use Biz\Registration\Service\RegistrationRecordService;

class RegistrationRecord extends RegistrationApiResource
{
    /**
     * @Access(roles="ROLE_USER")
     */
    public function add(ApiRequest $request, $id)
    {
        $this->assertCsrfToken($request);

        $record = $this->getRegistrationRecordService()->createRecord(
            $id,
            $this->getCurrentUser()->getId(),
            $request->request->all()
        );

        return [
            'id' => $record['id'],
            'recordNo' => $record['recordNo'],
            'createdTime' => $record['createdTime'],
        ];
    }

    /**
     * @return RegistrationRecordService
     */
    private function getRegistrationRecordService()
    {
        return $this->service('Registration:RegistrationRecordService');
    }
}
