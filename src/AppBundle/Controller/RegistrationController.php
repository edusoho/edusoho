<?php

namespace AppBundle\Controller;

use AppBundle\Common\Paginator;
use Biz\Content\Service\FileService;
use Biz\Registration\Form\FormSchemaValidator;
use Biz\Registration\LangText;
use Biz\Registration\RegistrationSettings;
use Biz\Registration\Service\RegistrationRecordService;
use Biz\Registration\Service\RegistrationService;
use Biz\Registration\Service\RegistrationTypeConfigService;
use Symfony\Component\HttpFoundation\Request;

class RegistrationController extends BaseController
{
    public function indexAction()
    {
        return $this->redirect($this->generateUrl('homepage'));
    }

    public function typeAction(Request $request, $typeCode)
    {
        $this->assertModuleEnabled();
        $type = $this->getEnabledType($typeCode, $request->getLocale());
        $conditions = ['typeCode' => $typeCode, 'status' => 'published'];
        $paginator = new Paginator(
            $request,
            $this->getRegistrationService()->countRegistrations($conditions, false),
            20
        );
        $projects = $this->getRegistrationService()->searchRegistrations(
            $conditions,
            ['publishedTime' => 'DESC', 'id' => 'DESC'],
            $paginator->getOffsetCount(),
            $paginator->getPerPageCount(),
            false
        );

        return $this->render('registration/type.html.twig', [
            'type' => $type,
            'types' => $this->decorateTypes($this->getTypeConfigService()->findTypes(true), $request->getLocale()),
            'projects' => $this->decorateProjects($projects, $request->getLocale()),
            'paginator' => $paginator,
        ]);
    }

    public function showAction(Request $request, $typeCode, $slug)
    {
        $this->assertModuleEnabled();
        $type = $this->getEnabledType($typeCode, $request->getLocale());
        $registration = $this->getRegistrationService()->getPublishedRegistrationBySlug($typeCode, $slug);
        if (!$registration) {
            throw $this->createNotFoundException();
        }

        $user = $this->getCurrentUser();
        $userId = $user->isLogin() ? $user->getId() : 0;
        $applyStatus = $this->getRegistrationService()->getApplyStatus($registration['id'], $userId);
        $prefill = [];
        $record = null;
        if ($userId && 'open' === $applyStatus) {
            $prefill = $this->getRegistrationRecordService()->getPrefillData($registration['id'], $userId);
        } elseif ($userId && 'already_registered' === $applyStatus) {
            $record = $this->getRegistrationRecordService()->getRecordByRegistrationIdAndUserId($registration['id'], $userId);
        }

        $registration = $this->decorateProjects([$registration], $request->getLocale())[0];
        $registration['formFields'] = $this->decorateFormFields(
            $registration['formSchema']['fields'],
            $request->getLocale()
        );
        $registration['formFieldGroups'] = $this->groupFormFields($registration['formFields']);

        return $this->render('registration/show.html.twig', [
            'type' => $type,
            'registration' => $registration,
            'applyStatus' => $applyStatus,
            'prefill' => $prefill,
            'record' => $record,
        ]);
    }

    private function assertModuleEnabled()
    {
        if (!$this->getTypeConfigService()->isModuleEnabled()) {
            throw $this->createNotFoundException();
        }
    }

    private function getEnabledType($typeCode, $locale)
    {
        foreach ($this->getTypeConfigService()->findTypes(true) as $type) {
            if ($typeCode === $type['typeCode']) {
                return $this->decorateTypes([$type], $locale)[0];
            }
        }

        throw $this->createNotFoundException();
    }

    private function decorateTypes(array $types, $locale)
    {
        foreach ($types as &$type) {
            $type['displayName'] = LangText::get($type['name'], $locale);
            $type['displayDescription'] = LangText::get($type['description'], $locale);
        }

        return $types;
    }

    private function decorateProjects(array $projects, $locale)
    {
        $coverIds = array_values(array_unique(array_filter(array_column($projects, 'coverFileId'))));
        $covers = $coverIds ? $this->getFileService()->getFilesByIds($coverIds) : [];

        foreach ($projects as &$project) {
            foreach (['title', 'subtitle', 'summary', 'content', 'location'] as $field) {
                if (isset($project[$field])) {
                    $project['display'.ucfirst($field)] = LangText::get($project[$field], $locale);
                }
            }
            $project['cover'] = isset($covers[$project['coverFileId']]) ? $covers[$project['coverFileId']] : null;
            $project['applyStatus'] = $this->getCardApplyStatus($project);
        }

        return $projects;
    }

    private function decorateFormFields(array $fields, $locale)
    {
        $settings = $this->getBiz()->service('System:SettingService')->get('registration', []);
        $settings = RegistrationSettings::fillDefaults(is_array($settings) ? $settings : []);
        $magic = $this->getBiz()->service('System:SettingService')->get('magic', []);
        $magic = is_array($magic) ? $magic : [];
        $siteUploadLimitMb = isset($magic['file_single_size_limit']) ? (int) $magic['file_single_size_limit'] : 0;
        foreach ($fields as &$field) {
            $field['displayLabel'] = LangText::get($field['label'], $locale);
            if (isset($field['config']['options'])) {
                foreach ($field['config']['options'] as &$option) {
                    $option['displayLabel'] = LangText::get($option['label'], $locale);
                }
                unset($option);
            }
            if ('file' === $field['type']) {
                $acceptedExtensions = isset($field['config']['accept']) ? $field['config']['accept'] : [];
                $field['displayExtensions'] = array_values(array_intersect(FormSchemaValidator::FILE_EXTENSIONS, $acceptedExtensions));
                $documentLimitMb = isset($field['config']['maxSizeMb']) ? $field['config']['maxSizeMb'] : 0;
                $videoLimitMb = isset($field['config']['maxVideoSizeMb'])
                    ? min($field['config']['maxVideoSizeMb'], $settings['max_video_size_mb'])
                    : 0;
                if ($siteUploadLimitMb > 0) {
                    $documentLimitMb = $documentLimitMb ? min($documentLimitMb, $siteUploadLimitMb) : 0;
                    $videoLimitMb = $videoLimitMb ? min($videoLimitMb, $siteUploadLimitMb) : 0;
                }
                $field['documentLimitMb'] = $documentLimitMb;
                $field['videoLimitMb'] = $videoLimitMb;
                $field['uploadMaxBytes'] = max($documentLimitMb, $videoLimitMb) * 1024 * 1024;
            }
        }

        return array_values(array_filter($fields, function ($field) {
            return !empty($field['enabled']);
        }));
    }

    private function groupFormFields(array $fields)
    {
        $groups = ['base' => [], 'custom' => [], 'files' => []];
        foreach ($fields as $field) {
            $section = isset($field['section'])
                ? $field['section']
                : ('base' === $field['scope'] ? 'base' : ('file' === $field['type'] ? 'files' : 'registration'));
            if ('base' === $section) {
                $groups['base'][] = $field;
            } elseif ('files' === $section) {
                $groups['files'][] = $field;
            } else {
                $groups['custom'][] = $field;
            }
        }

        return $groups;
    }

    private function getCardApplyStatus(array $project)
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
        return $this->getBiz()->service('Registration:RegistrationTypeConfigService');
    }

    /**
     * @return RegistrationService
     */
    private function getRegistrationService()
    {
        return $this->getBiz()->service('Registration:RegistrationService');
    }

    /**
     * @return RegistrationRecordService
     */
    private function getRegistrationRecordService()
    {
        return $this->getBiz()->service('Registration:RegistrationRecordService');
    }

    /**
     * @return FileService
     */
    private function getFileService()
    {
        return $this->getBiz()->service('Content:FileService');
    }
}
