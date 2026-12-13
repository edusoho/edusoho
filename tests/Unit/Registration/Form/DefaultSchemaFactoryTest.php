<?php

namespace Tests\Unit\Registration\Form;

use Biz\Registration\Form\DefaultSchemaFactory;
use PHPUnit\Framework\TestCase;

class DefaultSchemaFactoryTest extends TestCase
{
    public function testContainsOnlyBaseFields()
    {
        $schema = (new DefaultSchemaFactory())->create();

        $this->assertSame(['name', 'nationality', 'email', 'school'], array_column($schema['fields'], 'key'));
    }
}
