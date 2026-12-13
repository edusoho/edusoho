<?php

namespace ApiBundle\EventListener;

use ApiBundle\Api\Util\ExceptionUtil;
use ApiBundle\ApiBundle;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Ramsey\Uuid\Uuid;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\GetResponseForExceptionEvent;
use Topxia\Service\Common\ServiceKernel;

class ExceptionListener
{
    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    public function onKernelException(GetResponseForExceptionEvent $event)
    {
        if ($this->isApiPath($event->getRequest())) {
            $exception = $event->getException();

            list($error, $httpCode) = ExceptionUtil::getErrorAndHttpCodeFromException($exception, $this->isDebug());

            $error['message'] = $this->container->get('translator')->trans($error['message']);
            $traceId = Uuid::uuid1()->getHex();
            $error['traceId'] = $traceId;
            $this->getLogger()->error("traceId:{$traceId}>>>".$error['message'], [$this->getRequestParameters($event->getRequest()), $exception->getMessage(), $exception->getTraceAsString()]);
            if (Response::HTTP_INTERNAL_SERVER_ERROR == $httpCode) {
                $error['message'] .= "#{$error['traceId']}";
            }
            $response = $this->container->get('api_response_viewer')->view(['error' => $error], $httpCode);
            $event->setResponse($response);
            $event->stopPropagation();
        }
    }

    private function getRequestParameters($request)
    {
        $body = $request->request->all();
        if (0 === strpos($request->getPathInfo(), ApiBundle::API_PREFIX.'/registration')) {
            $body = '[redacted]';
        }

        $query = $request->query->all();
        // 与 PathParser 一样忽略空路径段，避免重复斜杠绕过关键字脱敏。
        $path = preg_replace('#/+#', '/', $request->getPathInfo());
        if (preg_match('#^'.ApiBundle::API_PREFIX.'/certificates/[^/]+/records(?:/[^/]+)?/?$#', $path) && array_key_exists('keyword', $query)) {
            $query['keyword'] = '[redacted]';
        }

        return [
            'body' => $body,
            'query' => $query,
            'header' => $this->getSafeHeaders($request->headers->all()),
        ];
    }

    private function getSafeHeaders(array $headers)
    {
        $sensitiveHeaders = [
            'authorization',
            'cookie',
            'proxy-authorization',
            'set-cookie',
            'x-api-key',
            'x-auth-token',
            'x-csrf-token',
        ];
        foreach ($sensitiveHeaders as $name) {
            if (array_key_exists($name, $headers)) {
                $headers[$name] = ['[redacted]'];
            }
        }

        return $headers;
    }

    private function isApiPath($request)
    {
        return false !== strpos($request->getPathInfo(), ApiBundle::API_PREFIX);
    }

    private function isDebug()
    {
        $env = $this->container->get('kernel')->getEnvironment();

        return 'dev' == $env || 'test' == $env;
    }

    private function getLogger()
    {
        $logger = new Logger('APIError');
        $logger->pushHandler(new StreamHandler(ServiceKernel::instance()->getParameter('kernel.logs_dir').'/api-error.log', Logger::DEBUG));

        return $logger;
    }
}
