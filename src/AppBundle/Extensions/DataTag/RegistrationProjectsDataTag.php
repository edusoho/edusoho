<?php

namespace AppBundle\Extensions\DataTag;

use Biz\Content\Service\FileService;
use Biz\Registration\LangText;
use Biz\Registration\Service\RegistrationService;
use Biz\Registration\Service\RegistrationTypeConfigService;

class RegistrationProjectsDataTag extends BaseDataTag implements DataTag
{
    public function getData(array $arguments)
    {
        // Theme config may outlive a type setting; stale blocks must not break the homepage.
        if (empty($arguments['typeCode']) || !is_string($arguments['typeCode'])) {
            return [];
        }
        if (!$this->getTypeConfigService()->isModuleEnabled()) {
            return [];
        }

        $type = $this->findEnabledType($arguments['typeCode']);
        if (!$type) {
            return [];
        }

        $projects = $this->getRegistrationService()->searchRegistrations(
            ['typeCode' => $type['typeCode'], 'status' => 'published'],
            ['publishedTime' => 'DESC', 'id' => 'DESC'],
            0,
            2,
            false
        );

        $locale = isset($arguments['locale']) && is_string($arguments['locale']) ? $arguments['locale'] : 'zh_CN';
        $coverIds = array_values(array_unique(array_filter(array_column($projects, 'coverFileId'))));
        $covers = $coverIds ? $this->getFileService()->getFilesByIds($coverIds) : [];
        foreach ($projects as &$project) {
            foreach (['title', 'subtitle', 'summary', 'location'] as $field) {
                $project['display'.ucfirst($field)] = LangText::get($project[$field], $locale);
            }
            $project['cover'] = isset($covers[$project['coverFileId']]) ? $covers[$project['coverFileId']] : null;
            $project['applyStatus'] = $this->getApplyStatus($project);
        }

        return [
            'type' => [
                'typeCode' => $type['typeCode'],
                'displayName' => LangText::get($type['name'], $locale),
                'displayDescription' => LangText::get($type['description'], $locale),
            ],
            'projects' => $projects,
        ];
    }

    private function findEnabledType($typeCode)
    {
        foreach ($this->getTypeConfigService()->findTypes(true) as $type) {
            if ($typeCode === $type['typeCode']) {
                return $type;
            }
        }

        return null;
    }

    private function getApplyStatus(array $project)
    {
        if (empty($project['applyEnabled'])) {
            return 'disabled';
        }
        if ((int) $project['deadline'] <= time()) {
            return 'deadline_reached';
        }
        if ((int) $project['quota'] > 0 && (int) $project['registeredCount'] >= (int) $project['quota']) {
            return 'full';
        }

        return 'open';
    }

    /**
     * @return RegistrationTypeConfigService
     */
    private function getTypeConfigService()
    {
        return $this->createService('Registration:RegistrationTypeConfigService');
    }

    /**
     * @return RegistrationService
     */
    private function getRegistrationService()
    {
        return $this->createService('Registration:RegistrationService');
    }

    /**
     * @return FileService
     */
    private function getFileService()
    {
        return $this->createService('Content:FileService');
    }
}
