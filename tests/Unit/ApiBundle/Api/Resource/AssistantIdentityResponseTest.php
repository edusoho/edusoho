<?php

namespace Tests\Unit\ApiBundle\Api\Resource;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\Me\Me;
use ApiBundle\Api\Resource\Token\Token;
use Biz\AI\Constant\AICompanionAssistantConfig;
use Biz\BaseTestCase;

class AssistantIdentityResponseTest extends BaseTestCase
{
    public function testTokenAndMeReturnConfiguredAssistantIdentityWhenAgentIsEnabled()
    {
        $this->enableAgent();
        $this->getSettingService()->set(AICompanionAssistantConfig::SETTING_NAME, [
            'assistantName' => '校园助手',
            'assistantAvatar' => 'favicon.ico',
        ]);

        $tokenResult = $this->createTokenResource()->add(new ApiRequest('/api/tokens', 'POST', [], [
            'type' => 'password',
            'client' => 'h5',
        ]));
        $meResult = $this->createMeResource()->get(new ApiRequest('/api/me', 'GET'));

        $this->assertSame('校园助手', $tokenResult['user']['assistantName']);
        $this->assertStringEndsWith('/favicon.ico', $tokenResult['user']['assistantAvatar']);
        $this->assertSame('校园助手', $meResult['assistantName']);
        $this->assertStringEndsWith('/favicon.ico', $meResult['assistantAvatar']);
    }

    public function testMeReturnsDefaultAssistantIdentityWhenConfigurationIsInvalid()
    {
        $this->enableAgent();
        $this->getSettingService()->set(AICompanionAssistantConfig::SETTING_NAME, [
            'assistantName' => '   ',
            'assistantAvatar' => 'missing-assistant-avatar.png',
        ]);

        $result = $this->createMeResource()->get(new ApiRequest('/api/me', 'GET'));

        $this->assertSame(AICompanionAssistantConfig::DEFAULT_NAME, $result['assistantName']);
        $this->assertStringEndsWith('/'.AICompanionAssistantConfig::DEFAULT_AVATAR_PATH, $result['assistantAvatar']);
    }

    public function testTokenAndMeDoNotReturnAssistantIdentityWhenAgentIsDisabled()
    {
        $this->mockBiz('AI:AIService', [
            ['functionName' => 'isAgentEnable', 'returnValue' => false],
        ]);

        $tokenResult = $this->createTokenResource()->add(new ApiRequest('/api/tokens', 'POST', [], [
            'type' => 'password',
            'client' => 'h5',
        ]));
        $meResult = $this->createMeResource()->get(new ApiRequest('/api/me', 'GET'));

        $this->assertArrayNotHasKey('aiAgentToken', $tokenResult['user']);
        $this->assertArrayNotHasKey('assistantName', $tokenResult['user']);
        $this->assertArrayNotHasKey('assistantAvatar', $tokenResult['user']);
        $this->assertArrayNotHasKey('aiAgentToken', $meResult);
        $this->assertArrayNotHasKey('assistantName', $meResult);
        $this->assertArrayNotHasKey('assistantAvatar', $meResult);
    }

    private function enableAgent()
    {
        $this->mockBiz('AI:AIService', [
            ['functionName' => 'isAgentEnable', 'returnValue' => true],
        ]);
        $this->getSettingService()->set('storage', [
            'cloud_access_key' => 'test-access-key',
            'cloud_secret_key' => 'test-secret-key',
        ]);
    }

    private function createTokenResource()
    {
        return new Token(self::$appKernel->getContainer(), $this->getBiz());
    }

    private function createMeResource()
    {
        return new Me(self::$appKernel->getContainer(), $this->getBiz());
    }

    private function getSettingService()
    {
        return $this->createService('System:SettingService');
    }
}
