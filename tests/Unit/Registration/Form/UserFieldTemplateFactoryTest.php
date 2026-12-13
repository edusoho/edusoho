<?php

namespace Tests\Unit\Registration\Form;

use Biz\Registration\Form\UserFieldTemplateFactory;
use PHPUnit\Framework\TestCase;

class UserFieldTemplateFactoryTest extends TestCase
{
    public function testCreatesDefaultAndEnabledCustomFieldTemplates()
    {
        $templates = (new UserFieldTemplateFactory())->create([
            ['fieldName' => 'varcharField1', 'title' => '部门', 'detail' => []],
            ['fieldName' => 'intField1', 'title' => '工作年限', 'detail' => []],
            ['fieldName' => 'selectField1', 'title' => '所在区域', 'detail' => "华东\n华南"],
        ]);

        $this->assertCount(10, $templates['default']);
        $this->assertSame('mobile', $templates['default'][2]['profileSource']);
        $this->assertSame(1024, $templates['custom'][0]['field']['config']['maxLength']);
        $this->assertTrue($templates['custom'][1]['field']['config']['integerOnly']);
        $this->assertSame('option_1', $templates['custom'][2]['field']['config']['options'][0]['value']);
        $this->assertSame('华东', $templates['custom'][2]['field']['config']['options'][0]['label']['zh']);
    }

    public function testLinksMatchingCustomFieldsToDefaultRegistrationFields()
    {
        $templates = (new UserFieldTemplateFactory())->create([
            ['fieldName' => 'varcharField1', 'title' => '国籍', 'detail' => []],
            ['fieldName' => 'varcharField2', 'title' => '学校', 'detail' => []],
        ]);

        $this->assertSame(['nationality'], $templates['custom'][0]['profileSourceAliases']);
        $this->assertSame(['school'], $templates['custom'][1]['profileSourceAliases']);

        $templates = (new UserFieldTemplateFactory())->create([
            ['fieldName' => 'varcharField1', 'title' => '国籍', 'detail' => []],
            ['fieldName' => 'varcharField3', 'title' => '其他名称', 'detail' => []],
        ], ['nationality' => 'varcharField3']);

        $this->assertArrayNotHasKey('profileSourceAliases', $templates['custom'][0]);
        $this->assertSame(['nationality'], $templates['custom'][1]['profileSourceAliases']);
    }
}
