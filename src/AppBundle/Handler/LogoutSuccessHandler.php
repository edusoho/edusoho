<?php

namespace AppBundle\Handler;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Logout\DefaultLogoutSuccessHandler;
use Topxia\Service\Common\ServiceKernel;

class LogoutSuccessHandler extends DefaultLogoutSuccessHandler
{
    private $integrationEnabled = false;

    private $integrationSecret = '';

    public function setIntegrationOptions($enabled, $secret)
    {
        $this->integrationEnabled = $enabled;
        $this->integrationSecret = $secret;
    }

    public function onLogoutSuccess(Request $request)
    {
        $this->notifyIntegratedSystem($request->cookies->get(session_name()));
        $goto = $request->query->get('goto');

        if (!$goto) {
            if ($this->isMicroMessenger($request) && $this->isWeixinEnabled()) {
                $goto = 'homepage';
            } else {
                $goto = 'login';
            }
        }

        $this->targetUrl = $this->httpUtils->generateUri($request, $goto);

        if ($this->checkWebsite($request, $this->targetUrl)) {
            $this->targetUrl = $this->httpUtils->generateUri($request, 'homepage');
        }

        setcookie('is_skip_mobile_bind', 0, -1);

        setcookie('_last_logout_locale', $request->getSession()->get('_locale'), -1);
        // setcookie("U_LOGIN_TOKEN", '', -1);
        return parent::onLogoutSuccess($request);
    }

    private function notifyIntegratedSystem($sessionId)
    {
        if (!$this->integrationEnabled || empty($sessionId)) {
            return;
        }
        $site = $this->getSettingService()->get('site', []);
        $siteUrl = isset($site['url']) ? rtrim(trim($site['url']), '/') : '';
        $parts = parse_url($siteUrl);
        if (empty($parts['host']) || !isset($parts['scheme']) || !in_array($parts['scheme'], ['http', 'https'], true)) {
            return;
        }
        $timestamp = (string) round(microtime(true) * 1000);
        $signature = hash_hmac('sha256', $timestamp."\n".$sessionId, $this->integrationSecret);
        $url = $siteUrl
            .'/api/v1/public/integration/edusoho/session-revoked';
        $this->sendIntegrationNotification($url, $timestamp, $signature, $sessionId);
    }

    protected function sendIntegrationNotification($url, $timestamp, $signature, $sessionId)
    {
        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode(['sessionId' => $sessionId]));
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_TIMEOUT_MS, 800);
        curl_setopt($curl, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'X-Integration-Timestamp: '.$timestamp,
            'X-Integration-Signature: '.$signature,
        ]);
        curl_exec($curl);
        curl_close($curl);
    }

    protected function isWeixinEnabled()
    {
        $setting = $this->getSettingService()->get('login_bind');

        return isset($setting['enabled']) && isset($setting['weixinmob_enabled']) && $setting['enabled'] && $setting['weixinmob_enabled'];
    }

    protected function checkWebsite($request, $targetUrl)
    {
        $hostUrl = $request->getUriForPath('');
        if (0 === strpos($targetUrl, $hostUrl)) {
            return false;
        } else {
            return true;
        }
    }

    private function getAuthService()
    {
        return ServiceKernel::instance()->createService('User:AuthService');
    }

    public function isMicroMessenger($request)
    {
        return false !== strpos($request->headers->get('User-Agent'), 'MicroMessenger');
    }

    protected function getSettingService()
    {
        return ServiceKernel::instance()->createService('System:SettingService');
    }
}
