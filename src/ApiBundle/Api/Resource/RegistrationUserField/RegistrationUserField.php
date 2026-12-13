<?php

namespace ApiBundle\Api\Resource\RegistrationUserField;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RegistrationApiResource;
use Biz\Registration\Form\UserFieldTemplateFactory;

class RegistrationUserField extends RegistrationApiResource
{
    /**
     * @Access(permissions="admin_v2_registration")
     */
    public function search(ApiRequest $request)
    {
        $customFields = $this->service('User:UserFieldService')->getEnabledFieldsOrderBySeq();
        $settings = $this->service('System:SettingService')->get('registration', []);
        $profileFieldMap = is_array($settings) && isset($settings['profile_field_map']) && is_array($settings['profile_field_map'])
            ? $settings['profile_field_map']
            : [];

        return (new UserFieldTemplateFactory())->create($customFields, $profileFieldMap);
    }
}
