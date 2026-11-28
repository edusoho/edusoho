<?php

namespace Tests\Unit\ApiBundle\Api\Resource\TeacherQualification;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\TeacherQualification\TeacherQualification;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

class TeacherQualificationTest extends TestCase
{
    public function testSearchAppliesPaginationAndOnlyReturnsPublicProfileFields()
    {
        $service = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['countTeacherQualification', 'searchTeacherQualification'])
            ->getMock();
        $service->expects($this->once())
            ->method('countTeacherQualification')
            ->with(['roles' => '|ROLE_TEACHER|'])
            ->willReturn(17);
        $service->expects($this->once())
            ->method('searchTeacherQualification')
            ->with(['roles' => '|ROLE_TEACHER|'], ['updated_time' => 'DESC'], 5, 1)
            ->willReturn([[
                'id' => 1,
                'user_id' => 2,
                'avatar' => 'private://qualification.jpg',
                'code' => 'T-001',
            ]]);

        $webExtension = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getFpath'])
            ->getMock();
        $webExtension->method('getFpath')->willReturn('/files/qualification.jpg');

        $container = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $container->method('get')->willReturnCallback(function ($id) use ($webExtension) {
            if ('api.util.oc' === $id) {
                return new TeacherQualificationObjectCombinationUtil();
            }
            if ('web.twig.extension' === $id) {
                return $webExtension;
            }

            return null;
        });

        $biz = $this->getMockBuilder(Biz::class)
            ->disableOriginalConstructor()
            ->setMethods(['service'])
            ->getMock();
        $biz->method('service')->with('TeacherQualification:TeacherQualificationService')->willReturn($service);

        $resource = new TeacherQualification($container, $biz);
        $result = $resource->search(new ApiRequest('/api/teacher_qualification', 'GET', [
            'offset' => 5,
            'limit' => 1,
        ]));

        $this->assertSame(17, $result['paging']['total']);
        $this->assertSame(5, $result['paging']['offset']);
        $this->assertSame(1, $result['paging']['limit']);
        $this->assertCount(1, $result['data']);
        $this->assertSame(['truename' => 'Teacher Name'], $result['data'][0]['profile']);
        $this->assertArrayNotHasKey('idcard', $result['data'][0]['profile']);
        $this->assertArrayNotHasKey('mobile', $result['data'][0]['profile']);
        $this->assertArrayNotHasKey('qq', $result['data'][0]['profile']);
        $this->assertArrayNotHasKey('weixin', $result['data'][0]['profile']);
    }
}

class TeacherQualificationObjectCombinationUtil
{
    public function multiple(&$objects, $identifierFields, $objectType, $targetField)
    {
        foreach ($objects as &$object) {
            $object['profile'] = [
                'truename' => 'Teacher Name',
                'idcard' => '330000000000000000',
                'mobile' => '13800138000',
                'qq' => '123456',
                'weixin' => 'teacher-weixin',
                'varcharField1' => 'custom profile value',
            ];
        }
    }
}
