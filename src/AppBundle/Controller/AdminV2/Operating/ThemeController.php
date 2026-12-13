<?php

namespace AppBundle\Controller\AdminV2\Operating;

use AppBundle\Controller\AdminV2\BaseController;
use Biz\Registration\LangText;
use Biz\Registration\Service\RegistrationTypeConfigService;
use Biz\System\Service\SettingService;
use Biz\Theme\Service\ThemeService;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class ThemeController extends BaseController
{
    public function indexAction(Request $request)
    {
        $currentTheme = $this->setting('theme', ['uri' => 'default']);

        $themes = $this->getThemes();

        return $this->render(
            'admin-v2/operating/theme/index.html.twig',
            [
                'themes' => $themes,
                'currentTheme' => $currentTheme,
            ]
        );
    }

    public function changeAction(Request $request)
    {
        $themeUri = $request->query->get('uri');
        $theme = $this->getTheme($themeUri);
        $result = $this->getThemeService()->changeTheme($theme);

        return $this->createJsonResponse($result);
    }

    public function saveConfigAction(Request $request)
    {
        $config = $request->request->get('config');
        $this->getThemeService()->saveCurrentThemeConfig($config);

        return $this->createJsonResponse(true);
    }

    public function confirmConfigAction(Request $request, $uri)
    {
        $this->getThemeService()->saveConfirmConfig();

        return $this->redirect($this->generateUrl('admin_v2_setting_theme', [], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    public function manageIndexAction(Request $request, $uri)
    {
        if (!$this->getThemeService()->isAllowedConfig()) {
            return $this->redirect($this->generateUrl('admin_v2_setting_theme'));
        }
        $this->getThemeService()->resetCurrentConfig();
        $themeConfig = $this->getThemeService()->getCurrentThemeConfig();
        $themeConfig = $this->prepareRegistrationBlocks($themeConfig, $uri, $request->getLocale());

        return $this->render(
            'admin-v2/operating/theme/edit.html.twig',
            [
                'themeConfig' => $themeConfig['config'],
                'allConfig' => $themeConfig['allConfig'],
                'themeUri' => $uri,
            ]
        );
    }

    public function resetConfigAction(Request $request, $uri)
    {
        if (!$this->getThemeService()->isAllowedConfig()) {
            return $this->redirect($this->generateUrl('admin_v2_setting_theme'));
        }

        $this->getThemeService()->resetConfig();
        $themeConfig = $this->getThemeService()->getCurrentThemeConfig();
        $themeConfig = $this->prepareRegistrationBlocks($themeConfig, $uri, $request->getLocale());

        return $this->render(
            'admin-v2/operating/theme/edit.html.twig',
            [
                'themeConfig' => $themeConfig['config'],
                'allConfig' => $themeConfig['allConfig'],
                'themeUri' => $uri,
            ]
        );
    }

    public function showAction(Request $request)
    {
        $request->request->set('themeEditing', 1);

        return $this->forward('AppBundle:Default:index', [
            'request' => $request,
        ]);
    }

    public function themeConfigEditAction(Request $request)
    {
        $config = $request->query->get('config');

        return $this->edit($config['code'], $config);
    }

    protected function fiterCode($code)
    {
        $codes = explode('-', $code);
        $code = '';

        foreach ($codes as $value) {
            $code .= ucfirst($value);
        }

        return $code;
    }

    protected function getTheme($uri)
    {
        if (empty($uri)) {
            return;
        }

        $dir = $this->container->getParameter('kernel.root_dir').'/../web/themes';

        $metaPath = $dir.'/'.$uri.'/theme.json';

        if (!is_link($metaPath) && !is_file($metaPath)) {
            return;
        }

        $theme = json_decode(file_get_contents($metaPath), true);

        if (empty($theme)) {
            return;
        }

        $theme['uri'] = $uri;

        return $theme;
    }

    protected function getThemes()
    {
        $themes = [];

        $dir = $this->container->getParameter('kernel.root_dir').'/../web/themes';
        $finder = new Finder();

        foreach ($finder->directories()->in($dir)->depth('== 0') as $directory) {
            $theme = $this->getTheme($directory->getBasename());

            if ($theme) {
                $themes[] = $theme;
            }
        }

        return $themes;
    }

    private function edit($code, $config)
    {
        if (!empty($config['isPlugin']) && $this->getWebExtension()->isPluginInstalled($config[
            'pluginName'])) {
            $template = $config['edit'];
        } elseif (empty($config['isPlugin'])) {
            $template = 'admin-v2/operating/theme/edit-modal/edit-'.$code.'-modal.html.twig';
        }

        return $this->render(
            $template,
            [
                'config' => $config,
                'code' => $code,
            ]
        );
    }

    private function prepareRegistrationBlocks(array $themeConfig, $uri, $locale)
    {
        if ('jianmo' !== $uri) {
            return $themeConfig;
        }

        $availableBlocks = [];
        if ($this->getRegistrationTypeConfigService()->isModuleEnabled()) {
            foreach ($this->getRegistrationTypeConfigService()->findTypes(true) as $type) {
                $id = 'registration-type-'.$type['typeCode'];
                $availableBlocks[$id] = [
                    'id' => $id,
                    'code' => 'registration-type',
                    'typeCode' => $type['typeCode'],
                    'defaultTitle' => LangText::get($type['name'], $locale),
                ];
            }
        }

        // Replace selected blocks in place so type renames do not reset the homepage order.
        $selectedBlocks = [];
        foreach ($themeConfig['config']['blocks']['left'] ?? [] as $block) {
            if ('registration-type' !== ($block['code'] ?? '')) {
                $selectedBlocks[] = $block;
                continue;
            }

            if (isset($availableBlocks[$block['id'] ?? ''])
                && $availableBlocks[$block['id']]['typeCode'] === ($block['typeCode'] ?? '')) {
                $selectedBlocks[] = $availableBlocks[$block['id']];
            }
        }
        $themeConfig['config']['blocks']['left'] = $selectedBlocks;

        $allBlocks = array_values(array_filter($themeConfig['allConfig']['blocks']['left'] ?? [], function ($block) {
            return 'registration-type' !== ($block['code'] ?? '');
        }));
        $themeConfig['allConfig']['blocks']['left'] = array_merge($allBlocks, array_values($availableBlocks));

        return $themeConfig;
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    /**
     * @return ThemeService
     */
    protected function getThemeService()
    {
        return $this->createService('Theme:ThemeService');
    }

    /**
     * @return RegistrationTypeConfigService
     */
    private function getRegistrationTypeConfigService()
    {
        return $this->createService('Registration:RegistrationTypeConfigService');
    }
}
