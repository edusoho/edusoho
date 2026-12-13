<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Page;

use ApiBundle\Api\Resource\Page\PageDiscoveryFilter;
use PHPUnit\Framework\TestCase;

class PageDiscoveryFilterTest extends TestCase
{
    public function testConvertGraphicNavigationImageUri()
    {
        $data = [
            'type' => 'graphic_navigation',
            'moduleType' => 'graphic_navigation-1',
            'data' => [
                [
                    'image' => [
                        'uri' => '/files/system/navigation.png',
                        'url' => '/assets/img/default/hot_course.png',
                    ],
                    'link' => ['type' => 'course'],
                ],
            ],
        ];

        $filter = new TestablePageDiscoveryFilter();
        $filter->filter($data);

        $this->assertSame('converted:/files/system/navigation.png', $data['data'][0]['image']['uri']);
        $this->assertSame('converted:/assets/img/default/hot_course.png', $data['data'][0]['image']['url']);
    }
}

class TestablePageDiscoveryFilter extends PageDiscoveryFilter
{
    protected function convertFilePath($filePath)
    {
        return 'converted:'.$filePath;
    }
}
