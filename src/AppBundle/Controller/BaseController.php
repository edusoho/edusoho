<?php

namespace AppBundle\Controller;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Common\Exception\AbstractException;
use AppBundle\Common\Exception\ResourceNotFoundException;
use AppBundle\Common\JWTAuth;
use Biz\Common\CommonException;
use Biz\QiQiuYun\Service\QiQiuYunSdkProxyService;
use Biz\System\Service\SettingService;
use Biz\User\CurrentUser;
use Biz\User\Support\PasswordValidator;
use Biz\User\Support\RoleHelper;
use Codeages\Biz\Framework\Service\Exception\AccessDeniedException;
use Firebase\JWT\JWT;
use Symfony\Bundle\FrameworkBundle\Controller\Controller;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;
use Symfony\Component\Security\Http\SecurityEvents;

class BaseController extends Controller
{
    /**
     * @return CurrentUser
     */
    protected function getCurrentUser()
    {
        return $this->getUser();
    }

    protected function getBiz()
    {
        return $this->get('biz');
    }

    /**
     * @return CurrentUser
     */
    public function getUser()
    {
        $biz = $this->getBiz();

        return $biz['user'];
    }

    /**
     * switch current user.
     *
     * @return CurrentUser
     */
    protected function switchUser(Request $request, CurrentUser $user)
    {
        $user['currentIp'] = $request->getClientIp();

        $token = new UsernamePasswordToken($user, null, 'main', $user['roles']);
        $this->container->get('security.token_storage')->setToken($token);

        $biz = $this->getBiz();
        $biz['user'] = $user;

        $this->get('event_dispatcher')->dispatch(SecurityEvents::INTERACTIVE_LOGIN, new InteractiveLoginEvent($request, $token));

        // $this->getLogService()->info('user', 'user_switch_success', '用户切换登录成功');

        return $user;
    }

    protected function prepareLimitedTime($limitedTime = 0)
    {
        $limitedTime = ltrim($limitedTime, 0);
        if (empty($limitedTime)) {
            return 0;
        }

        return $limitedTime;
    }

    /**
     * 设置用户登录
     *
     * @param array $user
     * @return CurrentUser
     */
    protected function authenticateUser(array $user): CurrentUser
    {
        $user['currentIp'] = $this->container->get('request_stack')->getCurrentRequest()->getClientIp();
        $currentUser = new CurrentUser();
        $currentUser->fromArray($user);

        $currentUser = $this->switchUser($this->get('request_stack')->getCurrentRequest(), $currentUser);

        $this->checkLoginPasswordUpgraded($currentUser, $this->get('request_stack')->getCurrentRequest());

        return $currentUser;
    }

    protected function checkLoginPasswordUpgraded(CurrentUser $currentUser, Request $request)
    {
        if (!$currentUser->isLogin()) {
            return;
        }

        if (RoleHelper::isStudent($currentUser['roles'])) {
            $loginBindSetting = $this->getBiz()->service('System:SettingService')->get('login_bind');
            if (!($loginBindSetting['student_weak_password_check'] ?? 0)) {
                return;
            }
            if (PasswordValidator::isValidLevel($currentUser['passwordUpgraded'])) {
                return ;
            }
        } else {
            if (PasswordValidator::isStrongLevel($currentUser['passwordUpgraded'])) {
                return ;
            }
        }
        $request->getSession()->set('needUpgradePassword', 1);
    }

    protected function authByToken(Request $request)
    {
        $authorization = $request->headers->get('Authorization');
        if (!empty($authorization) && (false !== strpos($authorization, 'Bearer '))) {
            $token = str_replace('Bearer ', '', $authorization);
        } else {
            $token = $request->query->get('token');
        }
        if (empty($token)) {
            return;
        }
        $storage = $this->setting('storage', []);
        try {
            $payload = JWT::decode($token, [$storage['cloud_access_key'] => $storage['cloud_secret_key']], ['HS256']);
        } catch (\RuntimeException $e) {
            return;
        }
        $user = $this->getUserService()->getUser($payload->sub);
        if (empty($user)) {
            return;
        }
        $currentUser = new CurrentUser();
        $currentUser->fromArray($user);
        $biz = $this->getBiz();
        $biz['user'] = $currentUser;
    }

    protected function fillUserStatus($conditions)
    {
        if (isset($conditions['userStatus'])) {
            if ('locked' == $conditions['userStatus']) {
                $conditions['locked'] = '1';
            }

            if ('unlock' == $conditions['userStatus']) {
                $conditions['locked'] = '0';
            }
            unset($conditions['userStatus']);

            return $conditions;
        }

        return $conditions;
    }

    protected function fillOrgCode($conditions)
    {
        if ($this->setting('magic.enable_org')) {
            if (!isset($conditions['orgCode'])) {
                $conditions['likeOrgCode'] = $this->getCurrentUser()->getSelectOrgCode();
            } else {
                $conditions['likeOrgCode'] = $conditions['orgCode'];
                unset($conditions['orgCode']);
            }
        } else {
            if (isset($conditions['orgCode'])) {
                unset($conditions['orgCode']);
            }
        }

        return $conditions;
    }

    /**
     * 判断是否微信内置浏览器访问.
     *
     * @return bool
     */
    protected function isWxClient()
    {
        return $this->isMobileClient() && false !== strpos($_SERVER['HTTP_USER_AGENT'], 'MicroMessenger');
    }

    /**
     * 是否移动端访问访问.
     *
     * @return bool
     */
    protected function isMobileClient()
    {
        // 如果有HTTP_X_WAP_PROFILE则一定是移动设备
        if (isset($_SERVER['HTTP_X_WAP_PROFILE'])) {
            return true;
        }

        //如果via信息含有wap则一定是移动设备,部分服务商会屏蔽该信息
        if (isset($_SERVER['HTTP_VIA'])) {
            //找不到为flase,否则为true
            if (stristr($_SERVER['HTTP_VIA'], 'wap')) {
                return true;
            };
        }

        //判断手机发送的客户端标志,兼容性有待提高
        if (isset($_SERVER['HTTP_USER_AGENT'])) {
            $clientkeywords = [
                'nokia', 'sony', 'ericsson', 'mot', 'samsung', 'htc', 'sgh', 'lg', 'sharp',
                'sie-', 'philips', 'panasonic', 'alcatel', 'lenovo', 'iphone', 'ipod', 'blackberry', 'meizu',
                'android', 'netfront', 'symbian', 'ucweb', 'windowsce', 'palm', 'operamini', 'operamobi',
                'openwave', 'nexusone', 'cldc', 'midp', 'wap', 'mobile',
            ];

            // 从HTTP_USER_AGENT中查找手机浏览器的关键字
            if (preg_match('/('.implode('|', $clientkeywords).')/i', strtolower($_SERVER['HTTP_USER_AGENT']))) {
                return true;
            }
        }

        //协议法，因为有可能不准确，放到最后判断
        if (isset($_SERVER['HTTP_ACCEPT'])) {
            // 如果只支持wml并且不支持html那一定是移动设备
            // 如果支持wml和html但是wml在html之前则是移动设备
            if ((false !== strpos($_SERVER['HTTP_ACCEPT'], 'vnd.wap.wml'))
                && (false === strpos($_SERVER['HTTP_ACCEPT'], 'text/html')
                    || (strpos($_SERVER['HTTP_ACCEPT'], 'vnd.wap.wml') < strpos($_SERVER['HTTP_ACCEPT'], 'text/html'))
                )) {
                return true;
            }
        }

        return false;
    }

    protected function purifyHtml($html, $trusted = false)
    {
        $biz = $this->getBiz();
        $htmlHelper = $biz['html_helper'];

        return $htmlHelper->purify($html, $trusted);
    }

    protected function trans($id, array $parameters = [], $domain = null, $locale = null)
    {
        return $this->container->get('translator')->trans($id, $parameters, $domain, $locale);
    }

    protected function isPluginInstalled($pluginName)
    {
        return $this->get('kernel')->getPluginConfigurationManager()->isPluginInstalled($pluginName);
    }

    public function getPluginVersion($pluginName)
    {
        $plugins = $this->get('kernel')->getPluginConfigurationManager()->getInstalledPlugins();

        foreach ($plugins as $plugin) {
            if (strtolower($plugin['code']) == strtolower($pluginName)) {
                return $plugin['version'];
            }
        }

        return null;
    }

    protected function getTargetPath(Request $request)
    {
        if ($request->query->get('goto')) {
            $targetPath = $request->query->get('goto');
        } elseif ($request->getSession()->has('_target_path')) {
            $targetPath = $request->getSession()->get('_target_path');
        } else {
            $targetPath = $request->headers->get('Referer');
        }

        if (false !== strpos($targetPath, '/register')) {
            return $this->generateUrl('homepage');
        }

        if ($targetPath == $this->generateUrl('login', [], UrlGeneratorInterface::ABSOLUTE_URL)) {
            return $this->generateUrl('homepage');
        }

        $url = explode('?', $targetPath);

        if ($url[0] == $this->generateUrl('password_reset_update', [], UrlGeneratorInterface::ABSOLUTE_URL)) {
            $targetPath = $this->generateUrl('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        if (strpos($url[0], $request->getPathInfo()) > -1) {
            $targetPath = $this->generateUrl('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        if (false !== strpos($url[0], 'callback')
            || false !== strpos($url[0], '/login/bind')
            || false !== strpos($url[0], 'crontab')
        ) {
            $targetPath = $this->generateUrl('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        if (empty($targetPath)) {
            $targetPath = $this->generateUrl('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return $this->filterRedirectUrl($targetPath);
    }

    protected function setFlashMessage($level, $message)
    {
        $this->get('session')->getFlashBag()->add($level, $message);
    }

    protected function setFlashException(HttpExceptionInterface $exception)
    {
        $this->setFlashMessage(
            'currentThrowedException',
            [
                'code' => $exception->getCode(),
                'message' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'statusCode' => $exception->getStatusCode(),
            ]
        );
    }

    protected function agentInWhiteList($userAgent)
    {
        // com.tencent.mm.app.Application 是安卓端小程序在播放视频时的UA，无法找到为什么UA是这样的具体原因，为了容错
        $whiteList = ['iPhone', 'iPad', 'Android', 'HTC', 'com.tencent.mm.app.Application'];

        return ArrayToolkit::some($whiteList, function ($agent) use ($userAgent) {
            return strpos($userAgent, $agent) > -1;
        });
    }

    protected function createNamedFormBuilder($name, $data = null, array $options = [])
    {
        return $this->container->get('form.factory')->createNamedBuilder($name, FormType::class, $data, $options);
    }

    protected function createJsonResponse($data = null, $status = 200, $headers = [])
    {
        return new JsonResponse($data, $status, $headers);
    }

    protected function createJsonpResponse($data = null, $callback = 'callback', $status = 200, $headers = [])
    {
        $response = $this->createJsonResponse($data, $status, $headers);

        return $response->setCallback($callback);
    }

    //@todo 此方法是为了和旧的调用兼容，考虑清理掉
    protected function createErrorResponse($request, $name, $message)
    {
        $error = ['error' => ['name' => $name, 'message' => $message]];

        return new JsonResponse($error, '200');
    }

    /**
     * JSONM
     * https://github.com/lifesinger/lifesinger.github.com/issues/118.
     */
    protected function createJsonmResponse($data)
    {
        $response = new JsonResponse($data);
        $response->setCallback('define');

        return $response;
    }

    /**
     * 创建消息提示响应.
     *
     * @param string $type     消息类型：info, warning, error
     * @param string $message  消息内容
     * @param string $title    消息抬头
     * @param int    $duration 消息显示持续的时间
     * @param string $goto     消息跳转的页面
     *
     * @return Response
     */
    protected function createMessageResponse($type, $message, $title = '', $duration = 0, $goto = null)
    {
        if (!in_array($type, ['info', 'warning', 'error'])) {
            $this->createNewException(CommonException::ERROR_PARAMETER());
        }

        return $this->render('default/message.html.twig', [
            'type' => $type,
            'message' => $message,
            'title' => $title,
            'duration' => $duration,
            'goto' => $this->filterRedirectUrl($goto),
        ]);
    }

    protected function createResourceNotFoundException($resourceType, $resourceId, $message = '')
    {
        return new ResourceNotFoundException($resourceType, $resourceId, $message);
    }

    public function createAccessDeniedException($message = 'Access Denied', ?\Exception $previous = null)
    {
        return new AccessDeniedException($message, 403, $previous);
    }

    protected function createNewException($e)
    {
        if ($e instanceof AbstractException) {
            throw $e;
        }

        throw new \Exception();
    }

    /**
     * 安全的重定向.
     *
     * 如果url不属于非本站域名下的，则重定向到本周首页。
     *
     * @param $url string 重定向url
     * @param $status int 重定向时的HTTP状态码
     *
     * @return \Symfony\Component\HttpFoundation\RedirectResponse
     */
    public function redirectSafely($url, $status = 302)
    {
        $url = $this->filterRedirectUrl($url);

        return $this->redirect($url, $status);
    }

    public function render($view, array $parameters = [], ?Response $response = null)
    {
        $biz = $this->getBiz();
        foreach ($biz['render_view_resolvers'] as $resolver) {
            $view = $resolver->generateRenderView($view, $parameters);
        }

        return parent::render($view, $parameters, $response);
    }

    public function renderView($view, array $parameters = [])
    {
        $biz = $this->getBiz();
        foreach ($biz['render_view_resolvers'] as $resolver) {
            $view = $resolver->generateRenderView($view, $parameters);
        }

        return parent::renderView($view, $parameters);
    }

    /**
     * 过滤URL.
     *
     * 如果url不属于非本站域名下的，则返回本站首页地址。
     *
     * @param $url string 待过滤的$url
     *
     * @return string
     */
    public function filterRedirectUrl($url)
    {
        if (!is_string($url) || '' === $url || trim($url) !== $url || preg_match('/[\\\\<>\x00-\x1f\x7f]/', $url)) {
            return $this->generateUrl('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        $parsedUrl = parse_url($url);
        if (!empty($parsedUrl['host'])) {
            $host = $this->get('request_stack')->getCurrentRequest()->getHost();
            if (0 === strcasecmp($host, $parsedUrl['host']) && (!isset($parsedUrl['scheme']) || in_array(strtolower($parsedUrl['scheme']), ['http', 'https'], true))) {
                return $this->unParseUrl($parsedUrl);
            }
        } elseif (!empty($parsedUrl['path']) && '/' === $url[0]) {
            $path = rawurldecode($parsedUrl['path']);
            if (0 !== strpos($path, '//') && !preg_match('/[\\\\\x00-\x1f\x7f]/', $path)) {
                return $url;
            }
        }

        return $this->generateUrl('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    protected function unParseUrl($parsedUrl)
    {
        $scheme = isset($parsedUrl['scheme']) ? $parsedUrl['scheme'].'://' : '//';
        $host = $parsedUrl['host'] ?? '';
        $port = isset($parsedUrl['port']) ? ':'.$parsedUrl['port'] : '';
        $path = $parsedUrl['path'] ?? '';
        $query = isset($parsedUrl['query']) ? '?'.$parsedUrl['query'] : '';
        $fragment = isset($parsedUrl['fragment']) ? '#'.$parsedUrl['fragment'] : '';

        return "$scheme$host$port$path$query$fragment";
    }

    /**
     * 验证验证码token
     *
     * @return [type] [description]
     */
    protected function checkDragCaptchaToken(Request $request, $token)
    {
        $enableAntiBrushCaptcha = $this->getBiz()->service('System:SettingService')->node('ugc_content_audit.enable_anti_brush_captcha');
        if (empty($enableAntiBrushCaptcha)) {
            return true;
        }
        $session = $request->getSession();
        $dragTokens = empty($session->get('dragTokens')) ? [] : $session->get('dragTokens');
        if (in_array($token, $dragTokens)) {
            array_splice($dragTokens, array_search($token, $dragTokens), 1);
            $session->set('dragTokens', $dragTokens);

            return true;
        }

        return false;
    }

    protected function createSuccessJsonResponse($data = [])
    {
        $data = array_merge(['success' => 1], $data);

        return $this->createJsonResponse($data);
    }

    protected function createFailJsonResponse($data = [])
    {
        $data = array_merge(['success' => 0], $data);

        return $this->createJsonResponse($data);
    }

    protected function getWebExtension()
    {
        return $this->get('web.twig.extension');
    }

    protected function createService($alias)
    {
        $biz = $this->getBiz();

        return $biz->service($alias);
    }

    protected function setting($name, $default = null)
    {
        return $this->get('web.twig.extension')->getSetting($name, $default);
    }

    /**
     * @return \Biz\User\Service\UserService
     */
    protected function getUserService()
    {
        return $this->getBiz()->service('User:UserService');
    }

    /**
     * @return \Biz\System\Service\LogService
     */
    protected function getLogService()
    {
        return $this->getBiz()->service('System:LogService');
    }

    /**
     * @return QiQiuYunSdkProxyService
     */
    protected function getQiQiuYunSdkProxyService()
    {
        return $this->createService('QiQiuYun:QiQiuYunSdkProxyService');
    }

    protected function pushEventTracking($action, $data = null)
    {
        return $this->getQiQiuYunSdkProxyService()->pushEventTracking($action, $data);
    }

    protected function getJWTAuth()
    {
        $setting = $this->setting('storage', []);
        $accessKey = !empty($setting['cloud_access_key']) ? $setting['cloud_access_key'] : '';
        $secretKey = !empty($setting['cloud_secret_key']) ? $setting['cloud_secret_key'] : '';
        $key = md5($accessKey.$secretKey);

        return new JWTAuth($key);
    }

    protected function getHttpHost()
    {
        return $this->getSchema()."://{$_SERVER['HTTP_HOST']}";
    }

    protected function getSchema()
    {
        $https = empty($_SERVER['HTTPS']) ? '' : $_SERVER['HTTPS'];
        if (!empty($https) && 'off' !== strtolower($https)) {
            return 'https';
        }

        return 'http';
    }

    /**
     * 获取用户语言设置
     *
     * @param Request|null $request 可选，如果不提供则从request_stack获取
     * @return string
     */
    protected function getUserLocale(Request $request = null)
    {
        if (null === $request) {
            $request = $this->container->get('request_stack')->getCurrentRequest();
        }

        // 优先从请求中获取语言设置
        if ($request) {
            $locale = $request->getLocale();
            if ($locale) {
                return $locale;
            }
        }

        // 如果无法从请求获取，尝试从当前用户获取
        $currentUser = $this->getCurrentUser();
        if ($currentUser && $currentUser->isLogin() && !empty($currentUser['locale'])) {
            return $currentUser['locale'];
        }

        // 默认返回配置文件中的语言设置
        return $this->getDefaultLocale();
    }

    /**
     * 获取配置文件中的默认语言
     *
     * @return string
     */
    protected function getDefaultLocale()
    {
        $parametersFile = $this->container->getParameter('kernel.root_dir') . '/config/parameters.yml';
        if (file_exists($parametersFile)) {
            $parameters = \Symfony\Component\Yaml\Yaml::parse(file_get_contents($parametersFile));
            if (isset($parameters['parameters']['locale'])) {
                return $parameters['parameters']['locale'];
            }
        }

        // 最后默认返回中文
        return 'zh_CN';
    }
}
