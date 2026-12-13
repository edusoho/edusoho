<?php

namespace Biz\AI\Constant;

final class AICompanionAssistantConfig
{
    const SETTING_NAME = 'ai_companion_assistant';
    const DEFAULT_NAME = '小知老师';
    const DEFAULT_AVATAR_PATH = 'static-dist/app/img/ai-agent/default-avatar.png';
    const MAX_NAME_LENGTH = 20;
    const MAX_AVATAR_SIZE = 2097152;

    public static function getName(array $setting)
    {
        $name = isset($setting['assistantName']) ? trim($setting['assistantName']) : '';

        return '' !== $name && mb_strlen($name, 'UTF-8') <= self::MAX_NAME_LENGTH ? $name : self::DEFAULT_NAME;
    }
}
