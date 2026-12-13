<?php

namespace AppBundle\Extensions\DataTag;

use AppBundle\Common\ArrayToolkit;

class CourseSetsByIdsDataTag extends CourseBaseDataTag implements DataTag
{
    public function getData(array $arguments)
    {
        if (empty($arguments['ids'])) {
            return [];
        }

        $courseSets = $this->getCourseSetService()->findCourseSetsByIds($arguments['ids']);
        $courseSets = array_values($courseSets);
        $courseSets = array_values(array_filter($courseSets, function ($courseSet) {
            return isset($courseSet['status']) && $courseSet['status'] === 'published';
        }));

        if ($this->isPluginInstalled('Discount') && method_exists("DiscountPlugin\Biz\Discount\Service\DiscountService", 'getDiscountsByIds')) {
            $discountIds = ArrayToolkit::column($courseSets, 'discountId');
            $discountIds = array_values(array_filter($discountIds));
            if (!empty($discountIds)) {
                $discounts = $this->getDiscountService()->getDiscountsByIds($discountIds);
                $discounts = ArrayToolkit::index($discounts, 'id');
                foreach ($courseSets as &$courseSet) {
                    if (!empty($courseSet['discountId']) && $courseSet['discountId'] > 0) {
                        $courseSet['discountEndtime'] = $discounts[$courseSet['discountId']]['endTime'];
                    }
                }
                unset($courseSet);
            }
        }

        $limit = empty($arguments['limit']) ? count($arguments['ids']) : $arguments['limit'];

        // 按传入 ids 顺序排序
        $idsPos = array_flip($arguments['ids']);
        usort($courseSets, function ($a, $b) use ($idsPos) {
            return $idsPos[$a['id']] <=> $idsPos[$b['id']];
        });

        $courseSets = array_slice($courseSets, 0, $limit);

        return $this->fillCourseSetTeachersAndCategoriesAttribute($courseSets);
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

    protected function getDiscountService()
    {
        return $this->createService('DiscountPlugin:Discount:DiscountService');
    }
}