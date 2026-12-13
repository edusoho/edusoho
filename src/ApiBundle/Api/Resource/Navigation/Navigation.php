<?php

namespace ApiBundle\Api\Resource\Navigation;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\Content\Service\NavigationService;

class Navigation extends AbstractResource
{
    public function get(ApiRequest $request, $type)
    {
        $navigations = $this->getNavigationService()->getOpenedNavigationsTreeByType($type);

        // 递归排序函数
        $sortFunc = function (&$items) use (&$sortFunc) {
            usort($items, function ($a, $b) {
                return intval($a['sequence']) <=> intval($b['sequence']);
            });
            foreach ($items as &$item) {
                if (isset($item['children']) && is_array($item['children'])) {
                    $sortFunc($item['children']);
                }
            }
        };

        // 先转为索引数组（防止是以id为key的关联数组）
        $navigations = array_values($navigations);

        // 排序
        $sortFunc($navigations);

        return $navigations;
    }

    /**
     * @return NavigationService
     */
    protected function getNavigationService()
    {
        return $this->service('Content:NavigationService');
    }
}
