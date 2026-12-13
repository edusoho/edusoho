<?php

namespace Tests\Unit\Api\Resource;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\RealNameAgreement\RealNameAgreement;
use Biz\System\Service\SettingService;
use Codeages\Biz\Framework\Context\Biz;
use Doctrine\Common\Annotations\AnnotationReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class RealNameAgreementTest extends TestCase
{
    public function testDefaultAndWritePermission()
    {
        $settings = $this->createMock(SettingService::class);
        $settings->method('get')->with('real_name_agreement', [])->willReturn([]);
        $resource = $this->resource($settings);
        $this->assertSame(['enabled' => 0, 'title' => '实名认证协议', 'content' => ''], $resource->search(new ApiRequest('', 'GET')));
        $annotation = (new AnnotationReader())->getMethodAnnotation(new \ReflectionMethod(RealNameAgreement::class, 'add'), Access::class);
        $this->assertNotNull($annotation);
        foreach (['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_USER'] as $role) {
            $user = new \Biz\User\CurrentUser();
            $user->fromArray(['id' => 6, 'roles' => [$role]]);
            $this->assertSame('ROLE_USER' !== $role, $annotation->canAccess($user));
        }
    }

    public function testPurifiesContentAndOnlyWritesIndependentSettingFields()
    {
        $settings = $this->createMock(SettingService::class);
        $settings->expects($this->once())->method('set')->with('real_name_agreement', [
            'enabled' => 1, 'title' => '实名认证协议', 'content' => '<p>Safe</p>',
        ]);
        $resource = $this->resource($settings);
        $this->assertTrue($resource->add(new ApiRequest('', 'POST', [], [
            'enabled' => '1', 'title' => '  ', 'content' => '<script>alert(1)</script><p>Safe</p>', 'type' => 'eject',
        ])));
    }

    /** @dataProvider emptyContents */
    public function testRejectsEmptyContentAfterPurification($content)
    {
        $settings = $this->createMock(SettingService::class);
        $settings->expects($this->never())->method('set');
        $resource = $this->resource($settings);
        $this->expectException(BadRequestHttpException::class);
        $resource->add(new ApiRequest('', 'POST', [], ['enabled' => 1, 'content' => $content]));
    }

    public function emptyContents()
    {
        return [[''], ['<p><br></p>'], ['<p>&nbsp; </p>'], ['<script>alert(1)</script>']];
    }

    public function testDisabledAgreementCanSaveEmptyContent()
    {
        $settings = $this->createMock(SettingService::class);
        $settings->expects($this->once())->method('set')->with('real_name_agreement', [
            'enabled' => 0, 'title' => 'Custom', 'content' => '',
        ]);
        $this->resource($settings)->add(new ApiRequest('', 'POST', [], ['enabled' => 0, 'title' => 'Custom', 'content' => '']));
    }

    private function resource($settings)
    {
        $biz = $this->getMockBuilder(Biz::class)->setMethods(['service'])->getMock();
        $cache = $this->createMock(\Biz\System\Service\CacheService::class);
        $cache->method('get')->willReturn([]);
        $siteSettings = $this->createMock(SettingService::class);
        $siteSettings->method('get')->willReturn([]);
        $biz->method('service')->willReturnCallback(function ($alias) use ($cache, $siteSettings) {
            return 'System:CacheService' === $alias ? $cache : $siteSettings;
        });
        $biz['cache_directory'] = sys_get_temp_dir().'/edusoho-agreement-tests';
        $biz['kernel.root_dir'] = dirname(__DIR__, 4).'/app';
        $biz['html_helper'] = new \Biz\Common\HTMLHelper($biz);

        return new AgreementResource(new ContainerBuilder(), $biz, $settings);
    }
}

class AgreementResource extends RealNameAgreement
{
    private $settings;

    public function __construct($container, $biz, $settings)
    {
        parent::__construct($container, $biz);
        $this->settings = $settings;
    }

    protected function getSettingService()
    {
        return $this->settings;
    }
}
