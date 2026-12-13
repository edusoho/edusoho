<?php

namespace ApiBundle\Api\Resource\RegistrationType;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RegistrationApiResource;
use Biz\Registration\Service\RegistrationTypeConfigService;

class RegistrationType extends RegistrationApiResource
{
    /**
     * @Access(permissions="admin_v2_registration,admin_v2_registration_record,admin_v2_setting_alias_developer_registration")
     */
    public function search(ApiRequest $request)
    {
        return $this->getCurrentUser()->hasPermission('admin_v2_setting_alias_developer_registration')
            ? $this->getTypeConfigService()->findTypesWithProjectCounts()
            : $this->getTypeConfigService()->findTypes();
    }

    /**
     * @Access(permissions="admin_v2_setting_alias_developer_registration")
     */
    public function add(ApiRequest $request)
    {
        $this->assertCsrfToken($request);

        return $this->getTypeConfigService()->createType($request->request->all());
    }

    /**
     * @Access(permissions="admin_v2_setting_alias_developer_registration")
     */
    public function get(ApiRequest $request, $typeCode)
    {
        return $this->getTypeConfigService()->getType($typeCode);
    }

    /**
     * @Access(permissions="admin_v2_setting_alias_developer_registration")
     */
    public function update(ApiRequest $request, $typeCode)
    {
        $this->assertCsrfToken($request);

        return $this->getTypeConfigService()->updateType($typeCode, $request->request->all());
    }

    /**
     * @Access(permissions="admin_v2_setting_alias_developer_registration")
     */
    public function remove(ApiRequest $request, $typeCode)
    {
        $this->assertCsrfToken($request);

        $this->getTypeConfigService()->deleteType($typeCode);

        return ['ok' => true];
    }

    /**
     * @return RegistrationTypeConfigService
     */
    private function getTypeConfigService()
    {
        return $this->service('Registration:RegistrationTypeConfigService');
    }
}
