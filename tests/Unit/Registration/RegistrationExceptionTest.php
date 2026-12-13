<?php

namespace Tests\Unit\Registration;

use Biz\Registration\RegistrationException;
use PHPUnit\Framework\TestCase;

class RegistrationExceptionTest extends TestCase
{
    /**
     * @dataProvider exceptionProvider
     */
    public function testException($factory, $statusCode, $message)
    {
        $exception = call_user_func([RegistrationException::class, $factory]);

        $this->assertEquals($statusCode, $exception->getStatusCode());
        $this->assertSame($message, $exception->getMessage());
    }

    public function exceptionProvider()
    {
        return [
            ['REGISTRATION_TYPE_NOT_FOUND', 404, 'exception.registration.type_not_found'],
            ['REGISTRATION_TYPE_DISABLED', 403, 'exception.registration.type_disabled'],
            ['FORM_VALIDATION_FAILED', 400, 'exception.registration.form_validation_failed'],
            ['RECORD_ACCESS_DENIED', 403, 'exception.registration.record_access_denied'],
            ['EXPORT_ATTACHMENT_UNAVAILABLE', 404, 'exception.registration.export_attachment_unavailable'],
            ['REGISTRATION_CONFIG_INVALID', 400, 'exception.registration.config_invalid'],
        ];
    }
}
