<?php

namespace AppBundle\Listener;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\Event\GetResponseEvent;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Exception;

class AdminRequestInterceptListener
{
    /**
     * @var ContainerInterface
     */
    private $container;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    public function onKernelRequest(GetResponseEvent $event)
    {
        $request = $event->getRequest();
        if (HttpKernelInterface::MASTER_REQUEST != $event->getRequestType()) {
            return;
        }
        $path = $request->getPathInfo();

        if (!$this->isAdminPath($path)) {
            return true;
        }

        // 海外IP检查
        if ($this->isForbidForeignIpLoginEnabled()) {
            $ip = $request->getClientIp();
            if ($this->isForeignIp($ip)) {
                $this->handleForeignIpRequest($event);
                return;
            }
        }

        if (!$this->isPathMatchSetting($path)) {
            $routing = $this->isAdminV2Setting() ? 'admin_v2' : 'admin';
            $url = $this->container->get('router')->generate($routing);
            $response = new RedirectResponse($url, '302');
            $event->setResponse($response);
        }

        return true;
    }

    protected function isPathMatchSetting($path)
    {
        return $this->isAdminV2Path($path) === $this->isAdminV2Setting();
    }

    protected function isAdminV2Setting()
    {
        $adminVersionSetting = $this->getSettingService()->get('backstage', array('is_v2' => 0));

        return !empty($adminVersionSetting['is_v2']);
    }

    protected function isAdminV2Path($path)
    {
        return 0 === strpos($path, '/admin/v2/');
    }

    protected function isAdminPath($path)
    {
        return 0 === strpos($path, '/admin/');
    }

    protected function getBiz()
    {
        return $this->container->get('biz');
    }

    protected function getSettingService()
    {
        return $this->getBiz()->service('System:SettingService');
    }

    /**
     * 检查是否启用了禁止海外IP登录功能 (未设置算则开启）
     * @return bool
     */
    protected function isForbidForeignIpLoginEnabled()
    {
        $loginConnect = $this->getSettingService()->get('login_bind', []);
        // 明确：只有显式等于 0 才返回 false，其余情况返回 true
        return !isset($loginConnect['forbid_foreign_ip_login'])
            || (int)$loginConnect['forbid_foreign_ip_login'] !== 0;

    }

    /**
     * 检查IP是否为海外IP
     * @param string $ip
     * @return bool
     */
    protected function isForeignIp($ip)
    {
        try {
            return $this->getBiz()->service('System:IpService')->isForeignIp($ip);
        } catch (Exception $e) {
            // 服务调用失败时，默认不拦截
            return false;
        }
    }

    /**
     * 处理海外IP请求
     * @param GetResponseEvent $event
     */
    protected function handleForeignIpRequest(GetResponseEvent $event)
    {
        $request = $event->getRequest();
        // 获取翻译服务
        $translator = $this->container->get('translator');
        $errorMessage = $translator->trans('admin.login_connect.forbid_foreign_ip_login.error');

        // 如果是AJAX请求，返回JSON错误信息
        if ($request->isXmlHttpRequest()) {
            $response = new JsonResponse([
                'success' => false,
                'message' => $errorMessage,
            ], 403);
            $event->setResponse($response);
            return;
        }

        // 非AJAX请求，返回错误页面
        $response = new Response(
            '<html><body><h1>' . $errorMessage . '</h1></body></html>',
            403
        );
        $event->setResponse($response);
    }
}
