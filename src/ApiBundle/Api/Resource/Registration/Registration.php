<?php

namespace ApiBundle\Api\Resource\Registration;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RegistrationApiResource;
use Biz\Content\Service\FileService;
use Biz\Registration\RegistrationException;
use Biz\Registration\Service\RegistrationService;

class Registration extends RegistrationApiResource
{
    /**
     * @Access(permissions="admin_v2_registration,admin_v2_registration_record")
     */
    public function search(ApiRequest $request)
    {
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        $conditions = array_intersect_key($request->query->all(), array_flip([
            'typeCode', 'status', 'keyword', 'applyEnabled',
        ]));
        $registrations = $this->getRegistrationService()->searchRegistrations(
            $conditions,
            ['updatedTime' => 'DESC', 'id' => 'DESC'],
            $offset,
            $limit
        );

        return $this->makePagingObject(
            $this->wrapRegistrations($registrations),
            $this->getRegistrationService()->countRegistrations($conditions),
            $offset,
            $limit
        );
    }

    /**
     * @Access(permissions="admin_v2_registration_manage")
     */
    public function add(ApiRequest $request)
    {
        $this->assertCsrfToken($request);

        return $this->wrapRegistration($this->getRegistrationService()->createRegistration($request->request->all()));
    }

    /**
     * @Access(permissions="admin_v2_registration")
     */
    public function get(ApiRequest $request, $id)
    {
        $registration = $this->getRegistrationService()->getRegistration($id);
        if (!$registration) {
            throw RegistrationException::REGISTRATION_NOT_FOUND();
        }

        return $this->wrapRegistration($registration);
    }

    /**
     * @Access(permissions="admin_v2_registration_manage")
     */
    public function update(ApiRequest $request, $id)
    {
        $this->assertCsrfToken($request);

        $fields = $request->request->all();
        if (array_key_exists('formSchema', $fields)) {
            if (array_diff(array_keys($fields), ['formSchema', 'schemaHash'])
                || !is_array($fields['formSchema'])
                || !isset($fields['schemaHash'])
                || !is_string($fields['schemaHash'])) {
                throw RegistrationException::REGISTRATION_CONFIG_INVALID();
            }

            return $this->wrapRegistration($this->getRegistrationService()->saveFormSchema(
                $id,
                $fields['formSchema'],
                $fields['schemaHash']
            ));
        }

        return $this->wrapRegistration($this->getRegistrationService()->updateRegistration($id, $fields));
    }

    /**
     * @Access(permissions="admin_v2_registration_manage")
     */
    public function remove(ApiRequest $request, $id)
    {
        $this->assertCsrfToken($request);

        $this->getRegistrationService()->deleteRegistration($id);

        return ['ok' => true];
    }

    private function wrapRegistrations(array $registrations)
    {
        $fileIds = array_values(array_unique(array_filter(array_column($registrations, 'coverFileId'))));
        $files = $fileIds ? $this->getFileService()->getFilesByIds($fileIds) : [];
        foreach ($registrations as &$registration) {
            $registration = $this->addDisplayFields($registration, $files);
        }

        return $registrations;
    }

    private function wrapRegistration(array $registration)
    {
        $files = $registration['coverFileId'] ? $this->getFileService()->getFilesByIds([$registration['coverFileId']]) : [];

        return $this->addDisplayFields($registration, $files);
    }

    private function addDisplayFields(array $registration, array $files)
    {
        $file = isset($files[$registration['coverFileId']]) ? $files[$registration['coverFileId']] : null;
        $registration['coverUrl'] = $file ? $this->getFileUrl($file['uri']) : '';
        $registration['applyEnabled'] = (bool) $registration['applyEnabled'];
        $registration['formLocked'] = (int) $registration['registeredCount'] > 0;

        return $registration;
    }

    /**
     * @return RegistrationService
     */
    private function getRegistrationService()
    {
        return $this->service('Registration:RegistrationService');
    }

    /**
     * @return FileService
     */
    private function getFileService()
    {
        return $this->service('Content:FileService');
    }
}
