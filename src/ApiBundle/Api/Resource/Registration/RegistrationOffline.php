<?php

namespace ApiBundle\Api\Resource\Registration;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RegistrationApiResource;
use Biz\Registration\Service\RegistrationService;

class RegistrationOffline extends RegistrationApiResource
{
    /**
     * @Access(permissions="admin_v2_registration_manage")
     */
    public function add(ApiRequest $request, $id)
    {
        $this->assertCsrfToken($request);

        return $this->getRegistrationService()->offlineRegistration($id);
    }

    /**
     * @return RegistrationService
     */
    private function getRegistrationService()
    {
        return $this->service('Registration:RegistrationService');
    }
}
