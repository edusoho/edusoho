<?php

namespace ApiBundle\Api\Resource;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Util\ObjectCombinationUtil;
use AppBundle\Util\CdnUrl;
use Biz\Common\CommonException;
use Biz\System\Service\SettingService;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\Framework\Event\Event;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Topxia\Service\Common\ServiceKernel;

/**
 * @OA\Info(title="EduSoho接口", version="default", description="EduSoho接口，随版本动态变化")
 */
abstract class AbstractResource
{
    /**
     * @var Biz
     */
    protected $biz;

    protected $container;

    const METHOD_SEARCH = 'search';
    const METHOD_GET = 'get';
    const METHOD_ADD = 'add';
    const METHOD_REMOVE = 'remove';
    const METHOD_UPDATE = 'update';

    const DEFAULT_PAGING_LIMIT = 10;
    const DEFAULT_PAGING_OFFSET = 0;
    const MAX_PAGING_LIMIT = 100;

    const PREFIX_SORT_DESC = '-';

    public function __construct(ContainerInterface $container, Biz $biz)
    {
        $this->container = $container;
        $this->biz = $biz;
    }

    public function generateUrl($route, $parameters = [], $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH)
    {
        return $this->container->get('router')->generate($route, $parameters, $referenceType);
    }

    public function getWebExtension()
    {
        return $this->container->get('web.twig.extension');
    }

    public function renderView($view, array $parameters = [])
    {
        //不推荐在API中使用renderView，不要继续使用
        @trigger_error("renderView in Api is not recommended, dont't use in the future，will removed soon", E_USER_DEPRECATED);

        return $this->container->get('templating')->render($view, $parameters);
    }

    protected function createStreamedResponse(callable $callback)
    {
        return new StreamedResponse(
            $callback,
            200,
            [
                'Content-Type' => 'text/event-stream',
                'Cache-Control' => 'no-cache',
                'Connection' => 'keep-alive',
                'X-Accel-Buffering' => 'no',
            ]
        );
    }

    /**
     * @return Biz
     */
    final public function getBiz()
    {
        return $this->biz;
    }

    final protected function service($service)
    {
        return $this->getBiz()->service($service);
    }

    /**
     * 检查每个API必需参数的完整性
     */
    protected function checkRequiredFields($requiredFields, $requestData)
    {
        $requestFields = array_keys($requestData);
        foreach ($requiredFields as $field) {
            if (!in_array($field, $requestFields)) {
                throw CommonException::ERROR_PARAMETER_MISSING();
            }
        }

        return $requestData;
    }

    protected function filterUtf8mb4($str)
    {
        $str = preg_replace_callback(
            '/./u',
            function (array $match) {
                return strlen($match[0]) >= 4 ? '' : $match[0];
            },
            $str);

        return $str;
    }

    protected function getOffsetAndLimit(ApiRequest $request)
    {
        $offset = (int) $request->query->get('offset', static::DEFAULT_PAGING_OFFSET);
        $limit = (int) $request->query->get('limit', static::DEFAULT_PAGING_LIMIT);

        $offset = max(static::DEFAULT_PAGING_OFFSET, $offset);
        if ($limit <= 0) {
            $limit = static::DEFAULT_PAGING_LIMIT;
        }

        return [$offset, min(self::MAX_PAGING_LIMIT, $limit)];
    }

    protected function getSort(ApiRequest $request)
    {
        return $this->getSortByStr($request->query->get('sort'));
    }

    protected function getSortByStr($sortStr)
    {
        if ($sortStr) {
            $explodeSort = explode(',', $sortStr);

            $sort = [];
            foreach ($explodeSort as $part) {
                $prefix = substr($part, 0, 1);
                $field = str_replace(self::PREFIX_SORT_DESC, '', $part);
                if (self::PREFIX_SORT_DESC == $prefix) {
                    $sort[$field] = 'DESC';
                } else {
                    $sort[$field] = 'ASC';
                }
            }

            return $sort;
        }

        return [];
    }

    protected function dispatchEvent($eventName, Event $event)
    {
        $this->biz['dispatcher']->dispatch($eventName, $event);
    }

    public function supportMethods()
    {
        return [
            static::METHOD_ADD,
            static::METHOD_GET,
            static::METHOD_SEARCH,
            static::METHOD_UPDATE,
            static::METHOD_REMOVE,
        ];
    }

    /**
     * @return ObjectCombinationUtil
     */
    public function getOCUtil()
    {
        return $this->container->get('api.util.oc');
    }

    public function isPluginInstalled($code)
    {
        return $this->container->get('api.plugin.config.manager')->isPluginInstalled($code);
    }

    public function getClientIp()
    {
        return $this->container->get('request_stack')->getMasterRequest()->getClientIp();
    }

    public function invokeResource(ApiRequest $apiRequest)
    {
        return $this->container->get('api_resource_kernel')->handleApiRequest($apiRequest);
    }

    /**
     * 验证验证码token
     *
     * @return [type] [description]
     */
    protected function checkDragCaptchaToken(Request $request, $token)
    {
        $enableAntiBrushCaptcha = $this->getSettingService()->node('ugc_content_audit.enable_anti_brush_captcha');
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

    protected function trans($message, $arguments = [], $domain = null, $locale = null)
    {
        return ServiceKernel::instance()->trans($message, $arguments, $domain, $locale);
    }

    protected function makePagingObject($objects, $total, $offset, $limit)
    {
        return [
            'data' => $objects,
            'paging' => [
                'total' => $total,
                'offset' => $offset,
                'limit' => $limit,
            ],
        ];
    }

    /**
     * @return CurrentUser
     */
    protected function getCurrentUser()
    {
        $biz = $this->getBiz();

        return $biz['user'];
    }

    /**
     * @return \Biz\S2B2C\Service\S2B2CFacadeService
     */
    protected function getS2B2CFacadeService()
    {
        return $this->getBiz()->service('S2B2C:S2B2CFacadeService');
    }

    /**
     * @return SettingService
     */
    protected function getSettingService()
    {
        return $this->getBiz()->service('System:SettingService');
    }

    /**
     * @param $path
     * @param string $defaultKey
     * @param string $cdnType, 默认为 'default'
     * @param string|bool $useCdn 'auto'|'yes'|'no'|true|false，默认为'auto'，根据系统配置决定是否使用CDN
     *
     * @return mixed|string
     */
    public function getFileUrl($path, $defaultKey = '', $cdnType = 'default', $useCdn = 'auto')
    {
        if (empty($path)) {
            if (empty($defaultKey)) {
                return '';
            }

            $defaultSetting = $this->getSettingService()->get('default', []);
            if (('course.png' == $defaultKey && !empty($defaultSetting['defaultCoursePicture'])) || 'avatar.png' == $defaultKey && !empty($defaultSetting['defaultAvatar']) && empty($defaultSetting[$defaultKey])) {
                $path = $defaultSetting[$defaultKey];
            } else {
                return $this->getBaseUrl($cdnType, $useCdn).'/assets/img/default/'.$defaultKey;
            }
        }

        if (false !== strpos($path, $this->getHttpHost().'://')) {
            return $path;
        }
        if (false !== strpos($path, 'http://') || false !== strpos($path, 'https://')) {
            return $path;
        }

        $path = str_replace('public://', '', $path);
        $path = str_replace('files/', '', $path);
        $files = 0 == strpos($path, '/') ? '/files' : '/files/';
        $path = $this->getBaseUrl($cdnType, $useCdn).$files."{$path}";

        return $path;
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

    protected function getCdn($type = 'default')
    {
        $cdn = new CdnUrl();

        return $cdn->get($type);
    }

    protected function getBaseUrl($type = 'default', $useCdn = 'auto')
    {
        // 处理 $useCdn 参数：支持字符串和布尔值
        $shouldUseCdn = null;
        if (is_bool($useCdn)) {
            $shouldUseCdn = $useCdn;
        } elseif (is_string($useCdn)) {
            $useCdn = strtolower($useCdn);
            if ('yes' === $useCdn || 'true' === $useCdn) {
                $shouldUseCdn = true;
            } elseif ('no' === $useCdn || 'false' === $useCdn) {
                $shouldUseCdn = false;
            } elseif ('auto' === $useCdn) {
                $shouldUseCdn = null; // null 表示根据系统配置决定
            }
        }

        // 如果明确指定不使用CDN，直接返回本地URL
        if (false === $shouldUseCdn) {
            return $this->getHttpHost();
        }

        // 尝试获取CDN配置
        $cdnUrl = $this->getCdn($type);
        
        // 如果系统配置了CDN
        if (!empty($cdnUrl)) {
            // 如果明确指定使用CDN，或者为auto（根据系统配置），则使用CDN
            if (true === $shouldUseCdn || null === $shouldUseCdn) {
                return $this->getSchema().':'.$cdnUrl;
            }
        }

        // 如果系统没有配置CDN，或者明确指定不使用CDN，返回本地URL
        return $this->getHttpHost();
    }
}
