<?php

namespace AppBundle\Extensions\DataTag;

class CategoriesByIdsDataTag extends CourseBaseDataTag implements DataTag
{
    /**
     * 获取所有分类.
     *
     * 可传入的参数：
     *
     *   group      分类组CODE
     *   parentId   分类的父Id
     *
     * @param array $arguments 参数
     *
     * @return array 分类
     */
    public function getData(array $arguments)
    {
        if (empty($arguments['ids'])) {
            return [];
        }

        $categories = $this->getCategoryService()->findCategoriesByIds($arguments['ids']);
        $categories = array_values($categories);

        // 按传入 ids 顺序排序
        $idsPos = array_flip($arguments['ids']);
        usort($categories, function ($a, $b) use ($idsPos) {
            return $idsPos[$a['id']] <=> $idsPos[$b['id']];
        });

        return $categories;
    }
}
