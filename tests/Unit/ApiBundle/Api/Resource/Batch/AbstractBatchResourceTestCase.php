<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Batch;

use ApiBundle\Api\ApiRequest;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatorInterface;

abstract class AbstractBatchResourceTestCase extends TestCase
{
    protected function createBiz(array $roles = ['ROLE_USER', 'ROLE_SUPER_ADMIN'])
    {
        $biz = new Biz();
        $biz['logger'] = new NullLogger();

        $currentUser = new CurrentUser();
        $currentUser->fromArray([
            'id' => 1,
            'nickname' => 'admin',
            'roles' => $roles,
            'org' => ['id' => 1, 'orgCode' => '1.'],
        ]);
        $biz['user'] = $currentUser;

        return $biz;
    }

    protected function createContainer($translator = null)
    {
        $container = new Container();
        if (null === $translator) {
            $translator = $this->createTranslator();
        }
        $container->set('translator', $translator);

        return $container;
    }

    protected function createTranslator(array $messages = [])
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(function ($message) use ($messages) {
            return isset($messages[$message]) ? $messages[$message] : $message;
        });

        return $translator;
    }

    protected function createApiRequest(
        $path,
        $content,
        $contentType = 'application/json',
        $method = 'POST',
        array $server = []
    ) {
        $server = array_merge([
            'REMOTE_ADDR' => '127.0.0.1',
        ], $server);
        if (null !== $contentType) {
            $server['CONTENT_TYPE'] = $contentType;
        }

        $httpRequest = Request::create($path, $method, [], [], [], $server, $content);

        return new ApiRequest($path, $method, [], [], $httpRequest->headers, $httpRequest);
    }
}
