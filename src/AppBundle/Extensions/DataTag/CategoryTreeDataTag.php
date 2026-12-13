<?php

namespace AppBundle\Extensions\DataTag;

use Biz\Common\CommonException;

class CategoryTreeDataTag extends BaseDataTag implements DataTag
{
    public function getData(array $arguments)
    {
        if (empty($arguments['code'])) {
            throw CommonException::ERROR_PARAMETER();
        }
        $group = $this->getCategoryService()->getGroupByCode($arguments['code']);
        if (empty($group)) {
            return [];
        }
        return $this->getCategoryService()->getCategoryStructureTree($group['id']);
    }

    protected function getCategoryService()
    {
        return $this->createService('Taxonomy:CategoryService');
    }
}