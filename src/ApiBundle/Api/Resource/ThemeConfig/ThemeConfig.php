<?php

namespace ApiBundle\Api\Resource\ThemeConfig;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\Common\CommonException;
use Biz\System\Service\SettingService;
use Biz\Theme\Service\ThemeService;
use Biz\Theme\ThemeConst;
use Topxia\Service\Common\ServiceKernel;

class ThemeConfig extends AbstractResource
{
    private $themeMap = [
        'marketing' => ThemeConst::MARKETING_NAME,
    ];

    /**
     * @Access(permissions="admin_v2_setting_theme")
     */
    public function get(ApiRequest $request, $key)
    {
        if (!array_key_exists($key, $this->themeMap)) {
            throw CommonException::ERROR_PARAMETER();
        }
        $themeName = $this->themeMap[$key];

        $setting = $this->getThemeService()->getConfirmConfigDirect($themeName);
        if (empty($setting)) {
            $setting = ServiceKernel::instance()->getParameter("theme_{$key}_default");
            foreach ($setting['content'] as &$item) {
                if ($item['type'] == 'globalNavigation') {
                    $siteSettings = $this->getSettingService()->get('site',[]);
                    $item['data'] = [
                        'logo' => empty($siteSettings['logo']) ? '' : $siteSettings['logo'],
                        'slogan' => empty($siteSettings['slogan']) ? '' : $siteSettings['slogan'],
                    ];
                }
            }
        }

        foreach ($setting['content'] as &$content) {
            if ($content['type'] == 'globalNavigation' && !empty($content['data']['logo'])) {
                $content['data']['logo'] = $this->getUrl($content['data']['logo']);
            }
            if ($content['type'] == 'banner') {
                foreach ($content['data']['content'] as &$banner) {
                    $banner['uri'] = $this->getUrl($banner['uri']);
                }
            }
            // todo 如果是班级、课程、题库练习 需要过滤状态不对的数据
        }
        $setting['goods'] = $this->getGoods();
        $setting['vipEnabled'] = $this->container->get('kernel')->getPluginConfigurationManager()->isPluginInstalled('Vip') && $this->getSettingService()->node('vip.enabled', false);

        return $setting;
    }

    protected function getGoods()
    {
        $goodsSetting = $this->getSettingService()->get('goods_setting', []);

        return [
            'show_number_data' => empty($goodsSetting['show_number_data']) ? 'join' : $goodsSetting['show_number_data'],
            'show_review' => !isset($goodsSetting['show_review']) ? '1' : $goodsSetting['show_review'],
            'recommend_rule' => empty($goodsSetting['recommend_rule']) ? 'hot' : $goodsSetting['recommend_rule'],
        ];
    }

    /**
     * @Access(permissions="admin_v2_setting_theme")
     */
    public function update(ApiRequest $request, $key)
    {
        if (!array_key_exists($key, $this->themeMap)) {
            throw CommonException::ERROR_PARAMETER();
        }
        $themeName = $this->themeMap[$key];
        $preview = $request->query->get('preview', false);

        $data = $request->request->all();
        unset($data['goods']);
        unset($data['vipEnabled']);

        if ($preview) {
            $this->getThemeService()->saveConfigDirect($themeName, $data);
        } else {
            $this->getThemeService()->saveConfirmConfigDirect($themeName, $data);
        }

        if (!empty($data['content'][0]['data']['logo']) || !empty($data['content'][0]['data']['slogan'])) {
            $site = $this->getSettingService()->get('site', []);
            if (!empty($data['content'][0]['data']['logo'])) {
                $site['logo'] = preg_replace('#^https?://[^/]+/#', '', $data['content'][0]['data']['logo']);
            }
            if (!empty($data['content'][0]['data']['slogan'])) {
                $site['slogan'] = $data['content'][0]['data']['slogan'];
            }
            $this->getSettingService()->set('site', $site);
        }

        return true;
    }

    protected function getUrl($url)
    {
        return $this->container->get('templating.helper.assets')->getUrl($url);
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->service('System:SettingService');
    }

    /**
     * @return ThemeService
     */
    protected function getThemeService()
    {
        return $this->service('Theme:ThemeService');
    }
}
