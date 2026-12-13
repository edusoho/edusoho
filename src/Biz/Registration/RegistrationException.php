<?php

namespace Biz\Registration;

use AppBundle\Common\Exception\AbstractException;

class RegistrationException extends AbstractException
{
    const EXCEPTION_MODULE = 94;

    const REGISTRATION_TYPE_NOT_FOUND = 4049401;
    const REGISTRATION_TYPE_DISABLED = 4039402;
    const REGISTRATION_TYPE_IN_USE = 4039403;
    const REGISTRATION_SETTING_BUSY = 4039404;
    const REGISTRATION_NOT_FOUND = 4049405;
    const REGISTRATION_NOT_PUBLISHED = 4039406;
    const REGISTRATION_DISABLED = 4039407;
    const REGISTRATION_DEADLINE_REACHED = 4039408;
    const REGISTRATION_FULL = 4039409;
    const ALREADY_REGISTERED = 4039410;
    const FORM_SCHEMA_CHANGED = 4039411;
    const FORM_SCHEMA_LOCKED = 4039412;
    const FORM_VALIDATION_FAILED = 4009413;
    const ATTACHMENT_INVALID = 4009414;
    const CONSENT_REQUIRED = 4009415;
    const RECORD_ACCESS_DENIED = 4039416;
    const EXPORT_SELECTION_INVALID = 4009417;
    const EXPORT_LIMIT_EXCEEDED = 4009418;
    const EXPORT_ATTACHMENT_UNAVAILABLE = 4049419;
    const REGISTRATION_CONFIG_INVALID = 4009420;

    public $messages = [
        self::REGISTRATION_TYPE_NOT_FOUND => 'exception.registration.type_not_found',
        self::REGISTRATION_TYPE_DISABLED => 'exception.registration.type_disabled',
        self::REGISTRATION_TYPE_IN_USE => 'exception.registration.type_in_use',
        self::REGISTRATION_SETTING_BUSY => 'exception.registration.setting_busy',
        self::REGISTRATION_NOT_FOUND => 'exception.registration.not_found',
        self::REGISTRATION_NOT_PUBLISHED => 'exception.registration.not_published',
        self::REGISTRATION_DISABLED => 'exception.registration.disabled',
        self::REGISTRATION_DEADLINE_REACHED => 'exception.registration.deadline_reached',
        self::REGISTRATION_FULL => 'exception.registration.full',
        self::ALREADY_REGISTERED => 'exception.registration.already_registered',
        self::FORM_SCHEMA_CHANGED => 'exception.registration.form_schema_changed',
        self::FORM_SCHEMA_LOCKED => 'exception.registration.form_schema_locked',
        self::FORM_VALIDATION_FAILED => 'exception.registration.form_validation_failed',
        self::ATTACHMENT_INVALID => 'exception.registration.attachment_invalid',
        self::CONSENT_REQUIRED => 'exception.registration.consent_required',
        self::RECORD_ACCESS_DENIED => 'exception.registration.record_access_denied',
        self::EXPORT_SELECTION_INVALID => 'exception.registration.export_selection_invalid',
        self::EXPORT_LIMIT_EXCEEDED => 'exception.registration.export_limit_exceeded',
        self::EXPORT_ATTACHMENT_UNAVAILABLE => 'exception.registration.export_attachment_unavailable',
        self::REGISTRATION_CONFIG_INVALID => 'exception.registration.config_invalid',
    ];
}
