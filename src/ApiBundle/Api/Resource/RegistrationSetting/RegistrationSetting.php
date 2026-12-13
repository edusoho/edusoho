<?php

namespace ApiBundle\Api\Resource\RegistrationSetting;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RegistrationApiResource;
use Biz\Registration\Service\RegistrationTypeConfigService;

class RegistrationSetting extends RegistrationApiResource
{
    /**
     * @Access(permissions="admin_v2_setting_alias_developer_registration")
     */
    public function search(ApiRequest $request)
    {
        return ['enabled' => $this->getTypeConfigService()->isModuleEnabled()];
    }

    /**
     * @Access(permissions="admin_v2_setting_alias_developer_registration")
     */
    public function add(ApiRequest $request)
    {
        $this->assertCsrfToken($request);

        $enabled = $request->request->get('enabled');

        return ['enabled' => $this->getTypeConfigService()->setModuleEnabled($enabled)];
    }

    /**
     * @return RegistrationTypeConfigService
     */
    private function getTypeConfigService()
    {
        return $this->service('Registration:RegistrationTypeConfigService');
    }
}
