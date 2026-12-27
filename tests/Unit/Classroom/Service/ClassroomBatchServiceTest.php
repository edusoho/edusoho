<?php

namespace Tests\Unit\Classroom\Service;

use Biz\BaseTestCase;
use Biz\Classroom\ClassroomException;
use Biz\Classroom\Service\ClassroomService;
use Biz\Common\CommonException;
use Biz\Goods\Service\GoodsService;
use Biz\Org\OrgException;
use Biz\Org\Service\OrgService;
use Biz\Product\Service\ProductService;
use Biz\System\Service\SettingService;
use Biz\Taxonomy\CategoryException;
use Biz\Taxonomy\Service\CategoryService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class ClassroomBatchServiceTest extends BaseTestCase
{
    public function testCreateClassroomWithDefaultValues()
    {
        $result = $this->getClassroomBatchService()->createClassroom([
            'title' => '默认创建班级',
        ]);

        $this->assertSame([
            'id',
            'title',
            'status',
            'about',
            'description',
            'categoryId',
            'orgCode',
            'price',
            'expiryMode',
            'createdTime',
            'updatedTime',
        ], array_keys($result));
        $this->assertInternalType('int', $result['id']);
        $this->assertSame('默认创建班级', $result['title']);
        $this->assertSame('draft', $result['status']);
        $this->assertSame('', $result['about']);
        $this->assertSame('', $result['description']);
        $this->assertSame(0, $result['categoryId']);
        $this->assertSame('1.', $result['orgCode']);
        $this->assertSame('0.00', $result['price']);
        $this->assertSame('forever', $result['expiryMode']);
        $this->assertRegExp('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $result['createdTime']);
        $this->assertRegExp('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $result['updatedTime']);

        $classroom = $this->getClassroomDao()->get($result['id']);
        $this->assertSame('默认创建班级', $classroom['title']);
        $this->assertSame('draft', $classroom['status']);
        $this->assertSame('0.00', number_format((float) $classroom['price'], 2, '.', ''));
        $this->assertSame('forever', $classroom['expiryMode']);
        $this->assertSame(0, (int) $classroom['expiryValue']);
        $this->assertSame(0, (int) $classroom['categoryId']);
        $this->assertSame('1.', $classroom['orgCode']);
        $this->assertSame(1, (int) $classroom['orgId']);
        $this->assertSame((int) $this->getCurrentUser()->getId(), (int) $classroom['creator']);

        $product = $this->getProductService()->getProductByTargetIdAndType($result['id'], 'classroom');
        $this->assertNotEmpty($product);
        $this->assertSame('默认创建班级', $product['title']);

        $goods = $this->getGoodsService()->getGoodsByProductId($product['id']);
        $this->assertNotEmpty($goods);
        $this->assertSame('默认创建班级', $goods['title']);
        $this->assertSame('classroom', $goods['type']);
        $this->assertSame('', $goods['subtitle']);
        $this->assertSame(1, (int) $goods['orgId']);
        $this->assertSame('1.', $goods['orgCode']);

        $goodsSpecs = $this->getGoodsService()->getGoodsSpecsByGoodsIdAndTargetId($goods['id'], $result['id']);
        $this->assertNotEmpty($goodsSpecs);
        $this->assertSame('默认创建班级', $goodsSpecs['title']);
        $this->assertSame('forever', $goodsSpecs['usageMode']);

        $this->assertSame(1, $this->countTable('classroom'));
        $this->assertSame(1, $this->countTable('product'));
        $this->assertSame(1, $this->countTable('goods'));
        $this->assertSame(1, $this->countTable('goods_specs'));
    }

    public function testCreateClassroomNormalizesTextFields()
    {
        $result = $this->getClassroomBatchService()->createClassroom([
            'title' => '  带标签的班级  ',
            'about' => '  <p>班级<strong>简介</strong></p>  ',
            'description' => '  <div>第一行</div>  ',
        ]);

        $this->assertSame('带标签的班级', $result['title']);
        $this->assertSame('班级简介', $result['about']);
        $this->assertSame('第一行', $result['description']);

        $classroom = $this->getClassroomDao()->get($result['id']);
        $this->assertSame('带标签的班级', $classroom['title']);
        $this->assertSame('班级简介', $classroom['about']);
        $this->assertSame('第一行', $classroom['description']);
    }

    public function testCreateClassroomRequiresTitle()
    {
        foreach ([[], ['title' => null]] as $item) {
            try {
                $this->getClassroomBatchService()->createClassroom($item);
                $this->fail('缺少标题时应抛出参数缺失异常');
            } catch (CommonException $e) {
                $this->assertSame(CommonException::ERROR_PARAMETER_MISSING, (int) $e->getCode());
            }
        }

        $this->assertSame(0, $this->countTable('classroom'));
    }

    public function testCreateClassroomRejectsEmptyTitle()
    {
        try {
            $this->getClassroomBatchService()->createClassroom([
                'title' => " \t\n ",
            ]);
            $this->fail('空白标题应抛出空标题异常');
        } catch (ClassroomException $e) {
            $this->assertSame(ClassroomException::EMPTY_TITLE, (int) $e->getCode());
        }

        $this->assertSame(0, $this->countTable('classroom'));
    }

    public function testCreateClassroomValidatesTitleLength()
    {
        $result = $this->getClassroomBatchService()->createClassroom([
            'title' => str_repeat('a', 255),
        ]);
        $this->assertSame(255, mb_strlen($result['title'], 'UTF-8'));

        try {
            $this->getClassroomBatchService()->createClassroom([
                'title' => str_repeat('b', 256),
            ]);
            $this->fail('标题超过255个字符时应抛出参数错误');
        } catch (BadRequestHttpException $e) {
            $this->assertSame(9, (int) $e->getCode());
            $this->assertSame('班级标题不能超过255个字符。', $e->getMessage());
        }

        $this->assertSame(1, $this->countTable('classroom'));
    }

    public function testCreateClassroomRejectsDuplicateTitle()
    {
        $this->getClassroomService()->addClassroom([
            'title' => '已有班级',
        ]);

        try {
            $this->getClassroomBatchService()->createClassroom([
                'title' => '  已有班级  ',
            ]);
            $this->fail('与已有班级重名时应抛出参数错误');
        } catch (BadRequestHttpException $e) {
            $this->assertSame(9, (int) $e->getCode());
            $this->assertSame('班级标题已存在。', $e->getMessage());
        }
        $this->assertSame(1, $this->countTable('classroom'));

        $this->getClassroomBatchService()->createClassroom([
            'title' => '连续创建班级',
        ]);
        try {
            $this->getClassroomBatchService()->createClassroom([
                'title' => '连续创建班级',
            ]);
            $this->fail('连续创建同名班级时应抛出参数错误');
        } catch (BadRequestHttpException $e) {
            $this->assertSame(9, (int) $e->getCode());
            $this->assertSame('班级标题已存在。', $e->getMessage());
        }

        $this->assertSame(2, $this->countTable('classroom'));
    }

    public function testCreateClassroomNormalizesSpecialCharactersBeforeDuplicateCheck()
    {
        $result = $this->getClassroomBatchService()->createClassroom([
            'title' => '  R&D < 班级  ',
        ]);

        $this->assertSame('R&amp;D &lt; 班级', $result['title']);
        $this->assertSame($result['title'], $this->getClassroomDao()->get($result['id'])['title']);

        try {
            $this->getClassroomBatchService()->createClassroom([
                'title' => 'R&D < 班级',
            ]);
            $this->fail('净化后标题相同时应判定为重名');
        } catch (BadRequestHttpException $e) {
            $this->assertSame(9, (int) $e->getCode());
            $this->assertSame('班级标题已存在。', $e->getMessage());
        }

        $this->assertSame(1, $this->countTable('classroom'));
    }

    public function testCreateClassroomChecksTitleLengthAfterNormalization()
    {
        $result = $this->getClassroomBatchService()->createClassroom([
            'title' => str_repeat('&', 51),
        ]);

        $this->assertSame(255, mb_strlen($result['title'], 'UTF-8'));

        try {
            $this->getClassroomBatchService()->createClassroom([
                'title' => str_repeat('&', 52),
            ]);
            $this->fail('净化后超过255个字符时应抛出参数错误');
        } catch (BadRequestHttpException $e) {
            $this->assertSame(9, (int) $e->getCode());
            $this->assertSame('班级标题不能超过255个字符。', $e->getMessage());
        }

        $this->assertSame(1, $this->countTable('classroom'));
    }

    public function testCreateClassroomRejectsInvalidFieldTypesAndUnknownFields()
    {
        $invalidItems = [
            ['title' => 123],
            ['title' => '非法简介', 'about' => ['简介']],
            ['title' => '非法说明', 'description' => 123],
            ['title' => '非法分类类型', 'categoryId' => '1'],
            ['title' => '负数分类', 'categoryId' => -1],
            ['title' => '非法机构类型', 'orgCode' => 1],
            ['title' => '未知字段', 'status' => 'published'],
        ];

        foreach ($invalidItems as $item) {
            try {
                $this->getClassroomBatchService()->createClassroom($item);
                $this->fail('字段类型错误或包含未知字段时应抛出参数错误');
            } catch (BadRequestHttpException $e) {
                $this->assertSame(9, (int) $e->getCode());
                $this->assertSame('请求参数不正确。', $e->getMessage());
            }
        }

        $this->assertSame(0, $this->countTable('classroom'));
    }

    public function testCreateClassroomWithInvalidCategory()
    {
        try {
            $this->getClassroomBatchService()->createClassroom([
                'title' => '分类不存在班级',
                'categoryId' => 999999,
            ]);
            $this->fail('分类不存在时应抛出分类不存在异常');
        } catch (CategoryException $e) {
            $this->assertSame(CategoryException::NOTFOUND_CATEGORY, (int) $e->getCode());
        }

        $this->assertSame(0, $this->countTable('classroom'));
    }

    public function testCreateClassroomWithValidCategory()
    {
        $category = $this->createCategory();

        $result = $this->getClassroomBatchService()->createClassroom([
            'title' => '有效分类班级',
            'categoryId' => (int) $category['id'],
        ]);

        $this->assertSame((int) $category['id'], $result['categoryId']);
        $classroom = $this->getClassroomDao()->get($result['id']);
        $this->assertSame((int) $category['id'], (int) $classroom['categoryId']);
    }

    public function testCreateClassroomWithInvalidOrgCode()
    {
        try {
            $this->getClassroomBatchService()->createClassroom([
                'title' => '机构不存在班级',
                'orgCode' => '999.',
            ]);
            $this->fail('机构不存在时应抛出机构不存在异常');
        } catch (OrgException $e) {
            $this->assertSame(OrgException::NOTFOUND_ORG, (int) $e->getCode());
        }

        $this->assertSame(0, $this->countTable('classroom'));
    }

    public function testCreateClassroomWithExplicitOrgCodeWhenOrgDisabled()
    {
        $org = $this->getOrgService()->createOrg([
            'name' => '关闭机构开关测试机构',
            'code' => 'org_batch_disabled',
        ]);
        $this->getSettingService()->set('magic', ['enable_org' => 0]);

        $result = $this->getClassroomBatchService()->createClassroom([
            'title' => '关闭机构开关创建班级',
            'orgCode' => $org['orgCode'],
        ]);

        $this->assertSame($org['orgCode'], $result['orgCode']);
        $classroom = $this->getClassroomDao()->get($result['id']);
        $this->assertSame((int) $org['id'], (int) $classroom['orgId']);
        $this->assertSame($org['orgCode'], $classroom['orgCode']);

        $product = $this->getProductService()->getProductByTargetIdAndType($result['id'], 'classroom');
        $goods = $this->getGoodsService()->getGoodsByProductId($product['id']);
        $this->assertSame((int) $org['id'], (int) $goods['orgId']);
        $this->assertSame($org['orgCode'], $goods['orgCode']);
    }

    public function testCreateClassroomWithExplicitOrgCodeWhenOrgEnabled()
    {
        $org = $this->getOrgService()->createOrg([
            'name' => '开启机构开关测试机构',
            'code' => 'org_batch_enabled',
        ]);
        $this->getSettingService()->set('magic', ['enable_org' => 1]);

        $result = $this->getClassroomBatchService()->createClassroom([
            'title' => '开启机构开关创建班级',
            'orgCode' => $org['orgCode'],
        ]);

        $this->assertSame($org['orgCode'], $result['orgCode']);
        $classroom = $this->getClassroomDao()->get($result['id']);
        $this->assertSame((int) $org['id'], (int) $classroom['orgId']);
        $this->assertSame($org['orgCode'], $classroom['orgCode']);

        $product = $this->getProductService()->getProductByTargetIdAndType($result['id'], 'classroom');
        $goods = $this->getGoodsService()->getGoodsByProductId($product['id']);
        $this->assertSame((int) $org['id'], (int) $goods['orgId']);
        $this->assertSame($org['orgCode'], $goods['orgCode']);
    }

    public function testCreateClassroomRollsBackOnFailureAndAllowsSubsequentCreation()
    {
        $connection = $this->getBiz()['db'];
        $previousSavepoints = $connection->getNestTransactionsWithSavepoints();
        $previousNestingLevel = $connection->getTransactionNestingLevel();

        $this->mockBiz('Goods:GoodsSpecsDao', [
            [
                'functionName' => 'create',
                'throwException' => new \RuntimeException('创建班级商品规格失败'),
                'runTimes' => 1,
            ],
        ]);

        try {
            $this->getClassroomBatchService()->createClassroom([
                'title' => '失败回滚后可创建班级',
            ]);
            $this->fail('商品规格创建失败时应抛出异常');
        } catch (\RuntimeException $e) {
            $this->assertSame('创建班级商品规格失败', $e->getMessage());
        }

        $this->assertSame(0, $this->countTable('classroom'));
        $this->assertSame(0, $this->countTable('product'));
        $this->assertSame(0, $this->countTable('goods'));
        $this->assertSame(0, $this->countTable('goods_specs'));
        $this->assertSame($previousSavepoints, $connection->getNestTransactionsWithSavepoints());
        $this->assertSame($previousNestingLevel, $connection->getTransactionNestingLevel());

        $biz = $this->getBiz();
        unset($biz['@Goods:GoodsSpecsDao']);

        $result = $this->getClassroomBatchService()->createClassroom([
            'title' => '失败回滚后可创建班级',
        ]);

        $this->assertGreaterThan(0, $result['id']);
        $this->assertSame(1, $this->countTable('classroom'));
        $this->assertSame(1, $this->countTable('product'));
        $this->assertSame(1, $this->countTable('goods'));
        $this->assertSame(1, $this->countTable('goods_specs'));
        $this->assertSame($previousSavepoints, $connection->getNestTransactionsWithSavepoints());
        $this->assertSame($previousNestingLevel, $connection->getTransactionNestingLevel());
    }

    private function createCategory()
    {
        $categoryService = $this->getCategoryService();
        $group = $categoryService->addGroup([
            'code' => 'classroom_batch_group',
            'name' => '班级批量分类',
            'depth' => 1,
        ]);

        return $categoryService->createCategory([
            'name' => '班级批量分类项',
            'code' => 'classroom_batch_category',
            'groupId' => (int) $group['id'],
            'parentId' => 0,
        ]);
    }

    private function countTable($table)
    {
        return (int) $this->getBiz()['db']->fetchColumn("SELECT COUNT(*) FROM `{$table}`");
    }

    private function getClassroomBatchService()
    {
        return $this->createService('Classroom:ClassroomBatchService');
    }

    /**
     * @return ClassroomService
     */
    private function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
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
     * @return SettingService
     */
    private function getSettingService()
    {
        return $this->createService('System:SettingService');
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

    private function getClassroomDao()
    {
        return $this->createDao('Classroom:ClassroomDao');
    }
}
