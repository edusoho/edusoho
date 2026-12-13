<?php

namespace AppBundle\Controller\AdminV2\System;

use AppBundle\Common\Paginator;
use AppBundle\Controller\AdminV2\BaseController;
use Biz\SmsDefence\Service\SmsDefenceService;
use Biz\System\Service\SettingService;
use Biz\System\SettingNames;
use Symfony\Component\HttpFoundation\Request;

class SmsDefenceController extends BaseController
{
    public function smsBlackListAction(Request $request)
    {
        $conditions = $request->query->all();
        $paginator = new Paginator(
            $request,
            $this->getSmsDefenceService()->countSmsBlackIpList($conditions),
            30
        );
        $smsBlackIpList = $this->getSmsDefenceService()->searchSmsBlackIpList(
            $conditions,
            'created',
            $paginator->getOffsetCount(),
            $paginator->getPerPageCount()
        );

        return $this->render("admin-v2/system/sms-defence/sms-black-ip/sms-black-ip-show.html.twig", ['smsBlackIpList' => $smsBlackIpList, 'paginator' => $paginator]);
    }

    public function smsRequestLogListAction(Request $request)
    {
        $conditions = $request->query->all();
        $paginator = new Paginator(
            $request,
            $this->getSmsDefenceService()->countSmsRequestLog($conditions),
            30
        );
        $smsRequestLogs = $this->getSmsDefenceService()->searchSmsRequestLog(
            $conditions,
            'created',
            $paginator->getOffsetCount(),
            $paginator->getPerPageCount()
        );

        return $this->render("admin-v2/system/sms-defence/sms-request-log/sms-request-log-show.html.twig", ['smsRequestLogs' => $smsRequestLogs, 'paginator' => $paginator]);
    }

    public function settingsAction(Request $request)
    {
        $default = [
            'enabled' => '1',
            'enabled_ip_blacklist' => '1',
            'enabled_behavior' => '1',
            'device_60min_limit' => '10',
            'ip_5min_limit' => '20',
            'ip_60min_limit' => '100',
        ];

        $settings = array_merge($default, $this->getSettingService()->get(SettingNames::SMS_DEFENCE, []));

        if ('POST' === $request->getMethod()) {
            $settings = array_merge($settings, $request->request->all());
            $this->getSettingService()->set(SettingNames::SMS_DEFENCE, $settings);
            return $this->createJsonResponse(true);
        }

        return $this->render("admin-v2/system/sms-defence/settings.html.twig", ['settings' => $settings]);
    }

    public function unlockAction(Request $request, $id)
    {
        $this->getSmsDefenceService()->unLockBlackIp($id);

        return $this->createJsonResponse(true);
    }

    /**
     * @return SmsDefenceService
     */
    protected function getSmsDefenceService()
    {
        return $this->createService('SmsDefence:SmsDefenceService');
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->getBiz()->service('System:SettingService');
    }
}