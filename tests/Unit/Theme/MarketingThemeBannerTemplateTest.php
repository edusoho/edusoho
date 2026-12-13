<?php

namespace Tests\Unit\Theme;

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class MarketingThemeBannerTemplateTest extends \PHPUnit_Framework_TestCase
{
    public function testBannerDoesNotRenderCategoryWidgetWhenDisplayCategoryDisabled()
    {
        $html = $this->renderBanner([
            'displayCategory' => false,
            'displayType' => 'course',
            'content' => [
                [
                    'url' => '',
                    'uri' => '/banner.jpg',
                ],
            ],
        ], function () {
            throw new \RuntimeException('Category tree should not be loaded when category widget is disabled.');
        });

        $this->assertNotContains('mt-category-container', $html);
        $this->assertNotContains('全部课程', $html);
    }

    public function testBannerRendersCategoryWidgetWhenDisplayCategoryEnabled()
    {
        $html = $this->renderBanner([
            'displayCategory' => true,
            'displayType' => 'course',
            'content' => [
                [
                    'url' => '',
                    'uri' => '/banner.jpg',
                ],
            ],
        ], function ($name, $arguments) {
            if ('CategoryTree' !== $name || 'course' !== $arguments['code']) {
                return [];
            }

            return [
                [
                    'id' => 1,
                    'code' => 'development',
                    'name' => '开发课程',
                    'children' => [],
                ],
            ];
        });

        $this->assertContains('mt-category-container', $html);
        $this->assertContains('全部课程', $html);
        $this->assertContains('开发课程', $html);
    }

    private function renderBanner(array $config, \Closure $dataCallback)
    {
        $loader = new FilesystemLoader(__DIR__.'/../../../web/themes/marketing/views');
        $twig = new Environment($loader, [
            'strict_variables' => true,
            'cache' => false,
        ]);

        $twig->addFunction(new TwigFunction('data', $dataCallback));
        $twig->addFunction(new TwigFunction('asset', function ($path) {
            return $path;
        }));
        $twig->addFunction(new TwigFunction('path', function ($route, $params) {
            return $route.'?'.http_build_query($params);
        }));

        return $twig->render('default/parts/banner.html.twig', [
            'config' => $config,
            'index' => 0,
        ]);
    }
}
