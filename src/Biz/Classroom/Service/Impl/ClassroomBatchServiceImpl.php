<?php

namespace Biz\Classroom\Service\Impl;

use Biz\BaseService;
use Biz\Classroom\ClassroomException;
use Biz\Classroom\Dao\ClassroomDao;
use Biz\Classroom\Service\ClassroomBatchService;
use Biz\Classroom\Service\ClassroomService;
use Biz\Common\BatchTransaction;
use Biz\Common\CommonException;
use Biz\Goods\Service\GoodsService;
use Biz\Org\OrgException;
use Biz\Org\Service\OrgService;
use Biz\Product\Service\ProductService;
use Biz\Taxonomy\CategoryException;
use Biz\Taxonomy\Service\CategoryService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class ClassroomBatchServiceImpl extends BaseService implements ClassroomBatchService
{
    private $allowedFields = ['title', 'about', 'description', 'categoryId', 'orgCode'];

    public function createClassroom(array $item)
    {
        return (new BatchTransaction($this->biz))->run(function () use ($item) {
            $fields = $this->validateAndNormalizeItem($item);
            $org = $this->resolveOrg($fields['orgCode']);

            if ($fields['categoryId'] > 0 && empty($this->getCategoryService()->getCategory($fields['categoryId']))) {
                $this->createNewException(CategoryException::NOTFOUND_CATEGORY());
            }

            if (!empty($this->getClassroomService()->findClassroomByTitle($fields['title']))) {
                throw new BadRequestHttpException('班级标题已存在。', null, 9);
            }

            $classroom = $this->getClassroomService()->addClassroom([
                'title' => $fields['title'],
                'about' => $fields['about'],
                'description' => $fields['description'],
                'categoryId' => $fields['categoryId'],
                'status' => 'draft',
                'price' => '0.00',
                'subtitle' => '',
                'orgId' => $org['id'],
                'orgCode' => $org['orgCode'],
                'creator' => $this->getCurrentUser()->getId(),
            ]);

            if ((int) $classroom['orgId'] !== $org['id'] || (string) $classroom['orgCode'] !== $org['orgCode']) {
                $this->getClassroomDao()->update($classroom['id'], [
                    'orgId' => $org['id'],
                    'orgCode' => $org['orgCode'],
                ]);
            }

            $product = $this->getProductService()->getProductByTargetIdAndType($classroom['id'], 'classroom');
            $goods = $this->getGoodsService()->getGoodsByProductId($product['id']);
            if ((int) $goods['orgId'] !== $org['id'] || (string) $goods['orgCode'] !== $org['orgCode']) {
                $this->getGoodsService()->updateGoods($goods['id'], [
                    'orgId' => $org['id'],
                    'orgCode' => $org['orgCode'],
                ]);
            }

            return $this->formatClassroom($this->getClassroomService()->getClassroom($classroom['id']));
        });
    }

    private function validateAndNormalizeItem(array $item)
    {
        if (!empty(array_diff(array_keys($item), $this->allowedFields))) {
            throw new BadRequestHttpException('请求参数不正确。', null, 9);
        }

        if (!array_key_exists('title', $item) || null === $item['title']) {
            $this->createNewException(CommonException::ERROR_PARAMETER_MISSING());
        }

        if (!is_string($item['title'])) {
            throw new BadRequestHttpException('请求参数不正确。', null, 9);
        }

        $title = trim($item['title']);
        if ('' === $title) {
            $this->createNewException(ClassroomException::EMPTY_TITLE());
        }

        $title = $this->purifyHtml($title, true);
        if ('' === $title) {
            $this->createNewException(ClassroomException::EMPTY_TITLE());
        }

        if (mb_strlen($title, 'UTF-8') > 255) {
            throw new BadRequestHttpException('班级标题不能超过255个字符。', null, 9);
        }

        $about = array_key_exists('about', $item) ? $item['about'] : '';
        if (!is_string($about)) {
            throw new BadRequestHttpException('请求参数不正确。', null, 9);
        }
        $about = strip_tags(trim($about));

        $description = array_key_exists('description', $item) ? $item['description'] : '';
        if (!is_string($description)) {
            throw new BadRequestHttpException('请求参数不正确。', null, 9);
        }
        $description = strip_tags(trim($description));

        $categoryId = array_key_exists('categoryId', $item) ? $item['categoryId'] : 0;
        if (!is_int($categoryId) || $categoryId < 0) {
            throw new BadRequestHttpException('请求参数不正确。', null, 9);
        }

        $orgCode = null;
        if (array_key_exists('orgCode', $item) && '' !== $item['orgCode']) {
            if (!is_string($item['orgCode'])) {
                throw new BadRequestHttpException('请求参数不正确。', null, 9);
            }
            $orgCode = $item['orgCode'];
        }

        return [
            'title' => $title,
            'about' => $about,
            'description' => $description,
            'categoryId' => $categoryId,
            'orgCode' => $orgCode,
        ];
    }

    private function resolveOrg($orgCode)
    {
        if (null !== $orgCode) {
            $org = $this->getOrgService()->getOrgByOrgCode($orgCode);
            if (empty($org)) {
                $this->createNewException(OrgException::NOTFOUND_ORG());
            }

            return [
                'id' => (int) $org['id'],
                'orgCode' => (string) $org['orgCode'],
            ];
        }

        try {
            $selectOrg = $this->getCurrentUser()->getSelectOrg();
        } catch (\Throwable $e) {
            $selectOrg = [];
        }

        if (!empty($selectOrg['id']) && !empty($selectOrg['orgCode'])) {
            return [
                'id' => (int) $selectOrg['id'],
                'orgCode' => (string) $selectOrg['orgCode'],
            ];
        }

        return [
            'id' => 1,
            'orgCode' => '1.',
        ];
    }

    private function formatClassroom($classroom)
    {
        return [
            'id' => (int) $classroom['id'],
            'title' => (string) $classroom['title'],
            'status' => (string) $classroom['status'],
            'about' => isset($classroom['about']) ? (string) $classroom['about'] : '',
            'description' => isset($classroom['description']) ? (string) $classroom['description'] : '',
            'categoryId' => (int) $classroom['categoryId'],
            'orgCode' => isset($classroom['orgCode']) ? (string) $classroom['orgCode'] : '',
            'price' => number_format((float) $classroom['price'], 2, '.', ''),
            'expiryMode' => isset($classroom['expiryMode']) ? (string) $classroom['expiryMode'] : 'forever',
            'createdTime' => date('c', (int) $classroom['createdTime']),
            'updatedTime' => date(
                'c',
                (int) (isset($classroom['updatedTime']) ? $classroom['updatedTime'] : $classroom['createdTime'])
            ),
        ];
    }

    /**
     * @return ClassroomService
     */
    private function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }

    /**
     * @return ClassroomDao
     */
    private function getClassroomDao()
    {
        return $this->createDao('Classroom:ClassroomDao');
    }

    /**
     * @return CategoryService
     */
    private function getCategoryService()
    {
        return $this->createService('Taxonomy:CategoryService');
    }

    /**
     * @return OrgService
     */
    private function getOrgService()
    {
        return $this->createService('Org:OrgService');
    }

    /**
     * @return ProductService
     */
    private function getProductService()
    {
        return $this->createService('Product:ProductService');
    }

    /**
     * @return GoodsService
     */
    private function getGoodsService()
    {
        return $this->createService('Goods:GoodsService');
    }
}
