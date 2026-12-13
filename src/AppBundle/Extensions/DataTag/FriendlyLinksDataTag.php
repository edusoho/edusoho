<?php

namespace AppBundle\Extensions\DataTag;

use Biz\Content\Service\NavigationService;

class FriendlyLinksDataTag extends BaseDataTag implements DataTag
{
    /**
     * 获取免费课程课程列表.
     *
     * 可传入的参数：
     *   categoryId 可选 分类ID
     *   count    必需 课程数量，取值不能超过100
     *
     * @param array $arguments 参数
     *
     * @return array 课程列表
     */
    public function getData(array $arguments)
    {
        return $this->getNavigationService()->getOpenedNavigationsTreeByType('friendlyLink');
    }

    /**
     * @return NavigationService
     */
    protected function getNavigationService()
    {
        return $this->createService('Content:NavigationService');
    }
}
