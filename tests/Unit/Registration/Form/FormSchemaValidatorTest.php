<?php

namespace Tests\Unit\Registration\Form;

use Biz\Registration\Form\DefaultSchemaFactory;
use Biz\Registration\Form\FormSchemaValidator;
use Biz\Registration\RegistrationException;
use PHPUnit\Framework\TestCase;

class FormSchemaValidatorTest extends TestCase
{
    public function testDefaultSchemaIsValidForPublish()
    {
        $factory = new DefaultSchemaFactory();
        $validator = new FormSchemaValidator();

        $normalized = $validator->normalize($factory->create(), true);
        $this->assertNotEmpty($normalized['fields']);
    }

    public function testHashUsesCanonicalFieldAndConfigOrder()
    {
        $factory = new DefaultSchemaFactory();
        $validator = new FormSchemaValidator();
        $schema = $factory->create();
        $schema['fields'][] = [
            'enabled' => true,
            'required' => false,
            'label' => ['en' => 'Portfolio', 'zh' => '作品集'],
            'type' => 'file',
            'scope' => 'custom',
            'key' => 'portfolio_file',
            'config' => [
                'maxVideoSizeMb' => 200,
                'maxFiles' => 1,
                'accept' => ['mov', 'pdf'],
                'maxSizeMb' => 10,
            ],
        ];
        $reordered = $schema;
        $reordered['fields'][4]['config']['accept'] = ['pdf', 'mov'];

        $this->assertSame($validator->hash($schema), $validator->hash($reordered));
    }

    public function testFileConfigExpandsSelectedCategories()
    {
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'][] = [
            'key' => 'portfolio_file',
            'scope' => 'custom',
            'type' => 'file',
            'label' => ['zh' => '作品集', 'en' => 'Portfolio'],
            'required' => false,
            'enabled' => true,
            'config' => [
                'accept' => ['pdf', 'mov'],
                'maxFiles' => 1,
                'maxSizeMb' => 10,
                'maxVideoSizeMb' => 200,
            ],
        ];

        $config = (new FormSchemaValidator())->normalize($schema)['fields'][4]['config'];
        $expected = array_merge(FormSchemaValidator::DOCUMENT_EXTENSIONS, FormSchemaValidator::VIDEO_EXTENSIONS);
        sort($expected);

        $this->assertSame($expected, $config['accept']);
    }

    public function testCompleteSaveRejectsOneLanguageLabel()
    {
        $validator = new FormSchemaValidator();
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'][] = [
            'key' => 'short_bio',
            'scope' => 'custom',
            'type' => 'textarea',
            'label' => ['zh' => '简介', 'en' => ''],
            'required' => false,
            'enabled' => true,
            'config' => ['maxLength' => 500],
        ];

        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_validation_failed');
        $validator->normalize($schema, true);
    }

    public function testCompleteSaveRejectsChoiceWithoutOptions()
    {
        $validator = new FormSchemaValidator();
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'][] = [
            'key' => 'preferred_track',
            'scope' => 'custom',
            'type' => 'select',
            'label' => ['zh' => '意向方向', 'en' => 'Preferred track'],
            'required' => false,
            'enabled' => true,
            'config' => ['options' => []],
        ];

        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_validation_failed');
        $validator->normalize($schema, true);
    }

    public function testRejectsChangedBaseField()
    {
        $validator = new FormSchemaValidator();
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'][0]['profileSource'] = 'nickname';

        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_validation_failed');
        $validator->normalize($schema);
    }

    public function testRejectsCustomFieldUsingBaseKey()
    {
        $validator = new FormSchemaValidator();
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'][0] = [
            'key' => 'name',
            'scope' => 'custom',
            'type' => 'text',
            'label' => ['zh' => '姓名', 'en' => 'Name'],
            'required' => true,
            'enabled' => true,
            'config' => ['maxLength' => 100],
        ];

        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_validation_failed');
        $validator->normalize($schema);
    }

    public function testNormalizesImportedUserFieldAndDerivesLegacySections()
    {
        $schema = (new DefaultSchemaFactory())->create();
        foreach ($schema['fields'] as &$field) {
            unset($field['section']);
        }
        unset($field);
        $schema['fields'][] = [
            'key' => 'profile_intfield1',
            'scope' => 'custom',
            'section' => 'registration',
            'profileSource' => 'intField1',
            'type' => 'number',
            'label' => ['zh' => '工作年限', 'en' => 'Experience'],
            'required' => false,
            'enabled' => true,
            'config' => ['min' => -999999999, 'max' => 999999999, 'integerOnly' => true],
        ];

        $normalized = (new FormSchemaValidator())->normalize($schema, true);

        $this->assertSame('base', $normalized['fields'][0]['section']);
        $this->assertSame('registration', $normalized['fields'][4]['section']);
        $this->assertTrue($normalized['fields'][4]['config']['integerOnly']);
    }

    public function testRejectsDuplicateProfileSource()
    {
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'][] = [
            'key' => 'profile_truename',
            'scope' => 'custom',
            'section' => 'registration',
            'profileSource' => 'truename',
            'type' => 'text',
            'label' => ['zh' => '另一姓名', 'en' => 'Another name'],
            'required' => false,
            'enabled' => true,
            'config' => ['maxLength' => 255],
        ];

        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_validation_failed');
        (new FormSchemaValidator())->normalize($schema);
    }

    public function testRejectsChangedImportedUserFieldType()
    {
        $schema = (new DefaultSchemaFactory())->create();
        $schema['fields'][] = [
            'key' => 'profile_datefield1',
            'scope' => 'custom',
            'section' => 'registration',
            'profileSource' => 'dateField1',
            'type' => 'text',
            'label' => ['zh' => '入职日期', 'en' => 'Start date'],
            'required' => false,
            'enabled' => true,
            'config' => ['maxLength' => 255],
        ];

        $this->setExpectedException(RegistrationException::class, 'exception.registration.form_validation_failed');
        (new FormSchemaValidator())->normalize($schema);
    }
}
