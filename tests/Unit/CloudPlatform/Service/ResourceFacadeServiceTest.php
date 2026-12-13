<?php

namespace Tests\Unit\CloudPlatform\Service;

use Biz\BaseTestCase;

class ResourceFacadeServiceTest extends BaseTestCase
{
    public function testAgentInWhiteList()
    {
        $result = $this->getResourceFacadeService()->agentInWhiteList('iPhone');
        $this->assertTrue($result);
        $result = $this->getResourceFacadeService()->agentInWhiteList('iPad');
        $this->assertTrue($result);
        $result = $this->getResourceFacadeService()->agentInWhiteList('Android');
        $this->assertTrue($result);
        $result = $this->getResourceFacadeService()->agentInWhiteList('HTC');
        $this->assertTrue($result);
        $result = $this->getResourceFacadeService()->agentInWhiteList('HuaWei');
        $this->assertFalse($result);
    }

    public function testGetFrontPlaySDKPathByType()
    {
        $result = $this->getResourceFacadeService()->getFrontPlaySDKPathByType('player');
        $this->assertNotFalse(strstr($result, 'js-sdk/sdk-v1.js'));
        $result = $this->getResourceFacadeService()->getFrontPlaySDKPathByType('newPlayer');
        $this->assertNotFalse(strstr($result, 'js-sdk/sdk-v2.js'));
        $result = $this->getResourceFacadeService()->getFrontPlaySDKPathByType('uploader');
        $this->assertNotFalse(strstr($result, 'js-sdk-v2/uploader/sdk-2.1.0.js'));
        $result = $this->getResourceFacadeService()->getFrontPlaySDKPathByType('old_uploader');
        $this->assertNotFalse(strstr($result, 'js-sdk/uploader/sdk-v1.js'));
        $result = $this->getResourceFacadeService()->getFrontPlaySDKPathByType('old_document');
        $this->assertNotFalse(strstr($result, 'js-sdk/document-player/v7/viewer.html'));
        $result = $this->getResourceFacadeService()->getFrontPlaySDKPathByType('faq');
        $this->assertNotFalse(strstr($result, 'js-sdk/faq/sdk-v1.js'));
        $result = $this->getResourceFacadeService()->getFrontPlaySDKPathByType('resource_player');
        $this->assertNotFalse(strstr($result, 'js-sdk-v2/sdk-v1.js'));
    }

    public function testGetPlayerContext()
    {
        $mockObject = \Mockery::mock();
        $mockObject->shouldReceive('makePlayToken')->times(1)->andReturn('test token');
        $this->biz['ESCloudSdk.play'] = $mockObject;

        $file = [
            'type' => 'video',
            'globalId' => 'test',
            'storage' => 'cloud',
            'convertStatus' => 'success',
        ];
        $playContext = $this->getResourceFacadeService()->getPlayerContext($file);
        $this->assertEquals('test token', $playContext['token']);
        $this->assertEquals('test', $playContext['resNo']);

        $file = [
            'type' => 'audio',
            'globalId' => 'test',
            'storage' => 'cloud',
            'convertStatus' => 'success',
        ];
        $playContext = $this->getResourceFacadeService()->getPlayerContext($file);
        $this->assertEquals('audio-player', $playContext['jsPlayer']);

        $file = [
            'type' => 'ppt',
            'globalId' => 'test',
            'storage' => 'cloud',
            'convertStatus' => 'success',
        ];
        $playContext = $this->getResourceFacadeService()->getPlayerContext($file);
        $this->assertEquals('test token', $playContext['token']);
    }

    public function testGetPlayerContextWithBlacklistedBrowser()
    {
        $this->getSettingService()->set('storage', [
            'enable_hls_encryption_plus' => 1,
            'cloud_video_ua_blacklist_enabled' => 1,
            'cloud_video_ua_blacklist' => ['micromessenger'],
        ]);
        $playService = \Mockery::mock();
        $playService->shouldNotReceive('makePlayToken');
        $this->biz['ESCloudSdk.play'] = $playService;

        $context = $this->getResourceFacadeService()->getPlayerContext(
            $this->createCloudVideoFile(),
            'Mozilla/5.0 MicroMessenger/8.0'
        );

        $this->assertTrue($context['isCloudVideoBrowserBlacklisted']);
        $this->assertSame('', $context['token']);
    }

    public function testGetPlayerContextWithBlacklistedBrowserWithoutEncryptionPlus()
    {
        $this->getSettingService()->set('storage', [
            'enable_hls_encryption_plus' => 0,
            'cloud_video_ua_blacklist_enabled' => 1,
            'cloud_video_ua_blacklist' => ['Chrome'],
        ]);
        $playService = \Mockery::mock();
        $playService->shouldNotReceive('makePlayToken');
        $this->biz['ESCloudSdk.play'] = $playService;

        $context = $this->getResourceFacadeService()->getPlayerContext(
            $this->createCloudVideoFile(),
            'Mozilla/5.0 Chrome/120.0'
        );

        $this->assertTrue($context['isCloudVideoBrowserBlacklisted']);
        $this->assertSame('', $context['token']);
    }

    public function testGetPlayerContextWithDisabledBrowserBlacklist()
    {
        $this->getSettingService()->set('storage', [
            'enable_hls_encryption_plus' => 1,
            'cloud_video_ua_blacklist_enabled' => 0,
            'cloud_video_ua_blacklist' => ['MicroMessenger'],
        ]);
        $playService = \Mockery::mock();
        $playService->shouldReceive('makePlayToken')->once()->with('test', 600, \Mockery::on(function ($payload) {
            return 0 === $payload['encrypt'];
        }))->andReturn('test token');
        $this->biz['ESCloudSdk.play'] = $playService;

        $context = $this->getResourceFacadeService()->getPlayerContext(
            $this->createCloudVideoFile(),
            'Mozilla/5.0 MicroMessenger/8.0'
        );

        $this->assertFalse($context['isCloudVideoBrowserBlacklisted']);
        $this->assertSame('test token', $context['token']);
    }

    public function testGetPlayerContextWithEmptyBrowserBlacklist()
    {
        $this->getSettingService()->set('storage', [
            'cloud_video_ua_blacklist_enabled' => 1,
            'cloud_video_ua_blacklist' => [],
        ]);
        $playService = \Mockery::mock();
        $playService->shouldReceive('makePlayToken')->once()->andReturn('test token');
        $this->biz['ESCloudSdk.play'] = $playService;

        $context = $this->getResourceFacadeService()->getPlayerContext(
            $this->createCloudVideoFile(),
            'Mozilla/5.0 Chrome/120.0'
        );

        $this->assertFalse($context['isCloudVideoBrowserBlacklisted']);
        $this->assertSame('test token', $context['token']);
    }

    public function testGetPlayerContextWithBrowserNotInBlacklist()
    {
        $this->getSettingService()->set('storage', [
            'cloud_video_ua_blacklist_enabled' => 1,
            'cloud_video_ua_blacklist' => ['Firefox'],
        ]);
        $playService = \Mockery::mock();
        $playService->shouldReceive('makePlayToken')->once()->andReturn('test token');
        $this->biz['ESCloudSdk.play'] = $playService;

        $context = $this->getResourceFacadeService()->getPlayerContext(
            $this->createCloudVideoFile(),
            'Mozilla/5.0 Chrome/120.0'
        );

        $this->assertFalse($context['isCloudVideoBrowserBlacklisted']);
        $this->assertSame('test token', $context['token']);
    }

    public function testGetPlayerContextWithBlacklistedNativeApp()
    {
        $this->getSettingService()->set('storage', [
            'cloud_video_ua_blacklist_enabled' => 1,
            'cloud_video_ua_blacklist' => ['edusoho'],
        ]);
        $playService = \Mockery::mock();
        $playService->shouldReceive('makePlayToken')->once()->with('test', 600, \Mockery::on(function ($payload) {
            return 3 === $payload['encrypt'];
        }))->andReturn('test token');
        $this->biz['ESCloudSdk.play'] = $playService;

        $context = $this->getResourceFacadeService()->getPlayerContext(
            $this->createCloudVideoFile(),
            'EduSoho/4.15.7 (iPhone; iOS 26.5; Scale/3.00)'
        );

        $this->assertFalse($context['isCloudVideoBrowserBlacklisted']);
        $this->assertSame('test token', $context['token']);
    }

    public function testGetPlayerContextWithBlacklistedNativeAndroidApp()
    {
        $this->getSettingService()->set('storage', [
            'cloud_video_ua_blacklist_enabled' => 1,
            'cloud_video_ua_blacklist' => ['zhixiang-app'],
        ]);
        $playService = \Mockery::mock();
        $playService->shouldReceive('makePlayToken')->once()->with('test', 600, \Mockery::on(function ($payload) {
            return 3 === $payload['encrypt'];
        }))->andReturn('test token');
        $this->biz['ESCloudSdk.play'] = $playService;

        $context = $this->getResourceFacadeService()->getPlayerContext(
            $this->createCloudVideoFile(),
            'ZhiXiang-App/4.15.14 (Android 36; 23116PN5BC)'
        );

        $this->assertFalse($context['isCloudVideoBrowserBlacklisted']);
        $this->assertSame('test token', $context['token']);
    }

    public function testStartRegistrationAttachmentUploadWithoutTranscoding()
    {
        $resourceService = \Mockery::mock();
        $resourceService->shouldReceive('startUpload')->once()->with(\Mockery::on(function ($params) {
            return 'attachment' === $params['type']
                && false === $params['directives']['transcode'];
        }))->andReturn(['no' => 'test']);
        $this->biz['ESCloudSdk.resource'] = $resourceService;

        $result = $this->getResourceFacadeService()->startUpload([
            'id' => 1,
            'bucket' => 'private',
            'hashId' => 'test-hash',
            'name' => 'attachment.zip',
            'fileSize' => 1024,
            'targetType' => 'registration.record.temp',
            'type' => 'zip',
            'directives' => ['transcode' => 'false'],
        ]);

        $this->assertEquals(['no' => 'test'], $result);
    }

    public function testResumeRegistrationAttachmentUploadWithoutTranscoding()
    {
        $resourceService = \Mockery::mock();
        $resourceService->shouldReceive('startUpload')->once()->with(\Mockery::on(function ($params) {
            return 'attachment' === $params['type']
                && false === $params['directives']['transcode']
                && 'test-global-id' === $params['resumeNo'];
        }))->andReturn(['no' => 'test']);
        $this->biz['ESCloudSdk.resource'] = $resourceService;

        $result = $this->getResourceFacadeService()->resumeUpload([
            'bucket' => 'private',
            'fileSize' => 1024,
            'name' => 'attachment.zip',
        ], [
            'id' => 1,
            'globalId' => 'test-global-id',
            'targetType' => 'registration.record.temp',
        ]);

        $this->assertEquals(['no' => 'test'], $result);
    }

    protected function getResourceFacadeService()
    {
        return $this->createService('CloudPlatform:ResourceFacadeService');
    }

    protected function getSettingService()
    {
        return $this->createService('System:SettingService');
    }

    private function createCloudVideoFile()
    {
        return [
            'type' => 'video',
            'globalId' => 'test',
            'storage' => 'cloud',
            'convertStatus' => 'success',
        ];
    }
}
