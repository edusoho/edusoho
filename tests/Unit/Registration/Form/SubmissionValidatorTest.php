<?php

namespace Tests\Unit\Registration\Form;

use Biz\Registration\Form\DefaultSchemaFactory;
use Biz\Registration\Form\FormSchemaValidator;
use Biz\Registration\Form\SubmissionValidator;
use Biz\Registration\RegistrationException;

class SubmissionValidatorTest extends \PHPUnit_Framework_TestCase
{
    public function testNormalizesSupportedValuesAndSkipsOptionalEmptyValues()
    {
        $schema = $this->createSchema();
        $hash = (new FormSchemaValidator())->hash($schema);
        $result = (new SubmissionValidator())->validateAndNormalize($schema, $hash, [
            'schemaHash' => $hash,
            'values' => [
                'name' => ' <b>Alice</b> ',
                'nationality' => 'China',
                'email' => 'alice@example.com',
                'school' => 'Fudan',
                'interest' => 'technology',
                'channels' => ['email', 'email', 'sms'],
                'visit_date' => '2026-08-20',
                'interview_time' => '2026-08-20T01:30:00.000Z',
                'experience' => 3,
                'note' => '',
            ],
            'files' => [],
            'consent' => true,
        ]);

        $this->assertSame('Alice', $result['values']['name']);
        $this->assertSame(['email', 'sms'], $result['values']['channels']);
        $this->assertSame(1787189400, $result['values']['interview_time']);
        $this->assertArrayNotHasKey('note', $result['values']);
    }

    public function testRejectsStaleSchemaHash()
    {
        $schema = $this->createSchema();

        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_schema_changed');
        (new SubmissionValidator())->validateAndNormalize($schema, str_repeat('a', 64), [
            'schemaHash' => str_repeat('b', 64),
            'values' => [],
            'files' => [],
            'consent' => true,
        ]);
    }

    public function testRequiresConsent()
    {
        $schema = $this->createSchema();
        $hash = (new FormSchemaValidator())->hash($schema);

        $this->setExpectedException(RegistrationException::class, 'exception.registration.consent_required');
        (new SubmissionValidator())->validateAndNormalize($schema, $hash, [
            'schemaHash' => $hash,
            'values' => [],
            'files' => [],
            'consent' => false,
        ]);
    }

    public function testRejectsUnknownFieldAndInvalidOption()
    {
        $schema = $this->createSchema();
        $hash = (new FormSchemaValidator())->hash($schema);

        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_validation_failed');
        (new SubmissionValidator())->validateAndNormalize($schema, $hash, [
            'schemaHash' => $hash,
            'values' => ['unknown' => 'value', 'interest' => 'invalid'],
            'files' => [],
            'consent' => true,
        ]);
    }

    public function testRejectsDecimalForIntegerOnlyField()
    {
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'][] = $this->field('years', 'number', false, ['min' => 0, 'max' => 100, 'integerOnly' => true]);
        $schema = (new FormSchemaValidator())->normalize($schema, true);
        $hash = (new FormSchemaValidator())->hash($schema);

        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_validation_failed');
        (new SubmissionValidator())->validateAndNormalize($schema, $hash, [
            'schemaHash' => $hash,
            'values' => ['years' => 1.5],
            'files' => [],
            'consent' => true,
        ]);
    }

    private function createSchema()
    {
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'] = array_merge($schema['fields'], [
            $this->field('interest', 'select', true, ['options' => $this->options(['technology', 'culture'])]),
            $this->field('channels', 'checkbox', false, ['options' => $this->options(['email', 'sms'])]),
            $this->field('visit_date', 'date', false),
            $this->field('interview_time', 'datetime', false),
            $this->field('experience', 'number', false, ['min' => 0, 'max' => 50]),
            $this->field('note', 'text', false, ['maxLength' => 255]),
        ]);

        return (new FormSchemaValidator())->normalize($schema, true);
    }

    private function field($key, $type, $required, array $config = [])
    {
        return [
            'key' => $key,
            'scope' => 'custom',
            'type' => $type,
            'label' => ['zh' => $key.'中文', 'en' => $key],
            'required' => $required,
            'enabled' => true,
            'config' => $config,
        ];
    }

    private function options(array $values)
    {
        return array_map(function ($value) {
            return ['value' => $value, 'label' => ['zh' => $value.'中文', 'en' => $value]];
        }, $values);
    }
}
