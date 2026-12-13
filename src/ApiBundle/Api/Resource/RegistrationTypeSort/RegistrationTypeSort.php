<?php

namespace ApiBundle\Api\Resource\RegistrationTypeSort;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RegistrationApiResource;
use Biz\Registration\RegistrationException;
use Biz\Registration\Service\RegistrationTypeConfigService;

class RegistrationTypeSort extends RegistrationApiResource
{
    /**
     * @Access(permissions="admin_v2_setting_alias_developer_registration")
     */
    public function add(ApiRequest $request)
    {
        $this->assertCsrfToken($request);

        $typeCodes = $request->request->get('typeCodes', []);
        if (!is_array($typeCodes)) {
            throw RegistrationException::REGISTRATION_CONFIG_INVALID();
        }

        return $this->getTypeConfigService()->sortTypes($typeCodes);
    }

    /**
     * @return RegistrationTypeConfigService
     */
    private function getTypeConfigService()
    {
        return $this->service('Registration:RegistrationTypeConfigService');
    }
}
