<?php

namespace ApiBundle\Api\Resource\CourseSet;

use ApiBundle\Api\Annotation\ApiConf;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\Course\Service\CourseSetService;
use Biz\Course\Service\MemberService;
use Biz\Goods\Service\GoodsService;
use Biz\Product\Service\ProductService;

class CourseSetLatestMember extends AbstractResource
{
    const PUBLIC_MEMBER_LIMIT = 10;

    /**
     * @ApiConf(isRequiredAuth=false)
     */
    public function search(ApiRequest $request, $courseSetId)
    {
        $courseSet = $this->getCourseSetService()->getCourseSet($courseSetId);
        if (!$this->isPublicCourseSet($courseSet)) {
            return [];
        }

        // 只提供最新学员卡片，不开放整份名单的翻页查询。
        list($offset, $limit) = $this->getOffsetAndLimit($request);
        if ($offset >= self::PUBLIC_MEMBER_LIMIT) {
            return [];
        }
        $limit = min($limit, self::PUBLIC_MEMBER_LIMIT - $offset);

        $members = $this->getMemberService()->findLatestStudentsByCourseSetId($courseSetId, $offset, $limit);

        $this->getOCUtil()->multiple($members, ['userId']);

        return $members;
    }

    private function isPublicCourseSet($courseSet)
    {
        if (!$courseSet || 'published' !== $courseSet['status'] || !empty($courseSet['parentId'])) {
            return false;
        }

        $product = $this->getProductService()->getProductByTargetIdAndType($courseSet['id'], 'course');
        if (!$product) {
            return false;
        }

        $goods = $this->getGoodsService()->getGoodsByProductId($product['id']);

        return !empty($goods['showable']) && 'published' === $goods['status'];
    }

    /**
     * @return ProductService
     */
    protected function getProductService()
    {
        return $this->service('Product:ProductService');
    }

    /**
     * @return GoodsService
     */
    protected function getGoodsService()
    {
        return $this->service('Goods:GoodsService');
    }

    /**
     * @return CourseSetService
     */
    protected function getCourseSetService()
    {
        return $this->service('Course:CourseSetService');
    }

    /**
     * @return MemberService
     */
    protected function getMemberService()
    {
        return $this->service('Course:MemberService');
    }
}
