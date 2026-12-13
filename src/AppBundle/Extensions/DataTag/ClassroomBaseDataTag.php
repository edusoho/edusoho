<?php

namespace AppBundle\Extensions\DataTag;

use AppBundle\Common\ArrayToolkit;
use Biz\User\Service\UserService;
use VipPlugin\Biz\Marketing\Service\VipRightService;
use VipPlugin\Biz\Marketing\VipRightSupplier\ClassroomVipRightSupplier;

abstract class ClassroomBaseDataTag extends BaseDataTag implements DataTag
{
    public function appendVipInfo(&$classrooms) {
        // 代码逻辑参考自： src/ApiBundle/Api/Resource/Classroom/ClassroomFilter.php
        $ids = ArrayToolkit::column($classrooms, 'id');

        if ($this->isPluginInstalled('Vip')) {
            $vips = $this->getVipRightService()->findVipRightBySupplierCodeAndUniqueCodes(ClassroomVipRightSupplier::CODE, $ids);
            $vips = ArrayToolkit::index($vips, 'uniqueCode');
        } else {
            $vips = array();
        }

        foreach ($classrooms as &$classroom) {
            if (isset($vips[$classroom['id']])) {
                $classroom['vipLevelId'] = $vips[$classroom['id']]['vipLevelId'];
            } else {
                $classroom['vipLevelId'] = 0;
            }
        }
    }

    protected function checkCount(array $arguments)
    {
        if (empty($arguments['count'])) {
            throw new \InvalidArgumentException($this->getServiceKernel()->trans('count参数缺失'));
        }

        if ($arguments['count'] > 100) {
            throw new \InvalidArgumentException($this->getServiceKernel()->trans('count参数超出最大取值范围'));
        }
    }

    /**
     * @param $pluginCode
     *
     * @return bool
     */
    protected function isPluginInstalled($pluginCode)
    {
        global $kernel;

        return $kernel->getPluginConfigurationManager()->isPluginInstalled($pluginCode);
    }

    /**
     * @return VipRightService
     */
    private function getVipRightService()
    {
        return $this->createService('VipPlugin:Marketing:VipRightService');
    }

    /**
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }


    protected function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }
}
