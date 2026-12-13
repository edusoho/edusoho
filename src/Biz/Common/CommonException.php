<?php

namespace Biz\Common;

use AppBundle\Common\Exception\AbstractException;

class CommonException extends AbstractException
{
    const EXCEPTION_MODULE = 03;

    const FORBIDDEN_DRAG_CAPTCHA_ERROR = 4030301;

    const FORBIDDEN_DRAG_CAPTCHA_EXPIRED = 4030302;

    const FORBIDDEN_DRAG_CAPTCHA_REQUIRED = 4030303;

    const FORBIDDEN_FREQUENT_OPERATION = 4030304;

    const ERROR_PARAMETER_MISSING = 4000305;

    const ERROR_PARAMETER = 5000306;

    const FORBIDDEN_DRAG_CAPTCHA_FREQUENT = 5000307;

    const NOTFOUND_METHOD = 4040308;

    const PLUGIN_IS_NOT_INSTALL = 4040309;

    const NOTFOUND_SERVICE_PROVIDER = 4040310;

    const NOT_ALLOWED_METHOD = 4030311;

    const EXPIRED_UPLOAD_TOKEN = 5000312;

    const NOTFOUND_API = 4040313;

    const UPGRADE_V2_ERROR = 4030314;

    const SWITCH_OLD_VERSION_PERMISSION_ERROR = 4030315;

    const SWITCH_OLD_VERSION_ERROR = 4030316;

    const FIELDS_FORMAT_ERROR = 500317;

    const UPGRADE_APP_VERSION = 4050301;

    //未登录或已踢下线
    const UNAUTHORIZED_OR_KICKED_OFFLINE = 4030318;

    const APP_VERSION_TOO_LOW = 4030319;

    public $messages = [
        4030301 => 'exception.common_drag_captcha_error',
        4030302 => 'exception.common_drag_captcha_expired',
        4030303 => 'exception.common_drag_captcha_required',
        4030304 => 'exception.common_frequent_operation',
        4000305 => 'exception.common_parameter_missing',
        5000306 => 'exception.common_parameter_error',
        5000307 => 'exception.common_drag_captcha_frequent',
        4040308 => 'exception.common_method_not_found',
        4040309 => 'exception.common_plugin_is_not_install',
        4040310 => 'exception.common_service_provider_not_found',
        4030311 => 'exception.common_not_allowed_method',
        5000312 => 'exception.common_expired_upload_token',
        4040313 => 'exception.common_not_found_api',
        4030314 => 'exception.common_upgrade_v2_error',
        4030315 => 'exception.switch_old_version.permission_error',
        4030316 => 'exception.switch_old_version.error',
        500317 => 'exception.fields_format_error',
        4050301 => 'exception.common_upgrade_app_version',
        4030318 => 'exception.unauthorized_or_kicked_offline',
        4030319 => 'exception.common_app_version_too_low',
    ];
}
