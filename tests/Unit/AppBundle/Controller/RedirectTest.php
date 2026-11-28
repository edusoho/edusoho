<?php

namespace Tests\Unit\AppBundle\Controller;

use AppBundle\Controller\DefaultController;
use Biz\User\CurrentUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class RedirectTest extends TestCase
{
    /**
     * @dataProvider targets
     */
    public function testLanguageSwitch($language, $target, $expectedLocale, $expectedUrl)
    {
        $request = Request::create('https://school.example/switch/language', 'GET', ['language' => $language, '_target_path' => $target]);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);

        $controller = $this->getMockBuilder(DefaultController::class)
            ->setMethods(['get', 'getParameter', 'generateUrl', 'getCurrentUser'])
            ->getMock();
        $controller->method('get')->with('request_stack')->willReturn($stack);
        $controller->method('getParameter')->willReturnMap([['app.locales', 'en|zh_CN'], ['locale', 'zh_CN']]);
        $controller->method('generateUrl')->willReturn('https://school.example/');
        $controller->method('getCurrentUser')->willReturn(new CurrentUser());

        $response = $controller->translateAction($request);
        $this->assertSame($expectedLocale, $request->getSession()->get('_locale'));
        $this->assertSame($expectedUrl, $response->getTargetUrl());
    }

    public function targets()
    {
        return [
            ['en', '/course/1?search=A%26B+C#intro', 'en', '/course/1?search=A%26B+C#intro'],
            ['zh_CN', 'https://school.example/course/1', 'zh_CN', 'https://school.example/course/1'],
            ['en', 'https://other.example/', 'en', 'https://school.example/'],
            ['unknown', '', 'zh_CN', 'https://school.example/'],
        ];
    }
}
