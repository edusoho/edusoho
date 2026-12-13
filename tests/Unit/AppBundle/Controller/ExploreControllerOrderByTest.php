<?php

namespace Tests\Unit\AppBundle\Controller;

use AppBundle\Controller\ExploreController;
use Biz\Classroom\Service\Impl\ClassroomServiceImpl;
use Biz\System\Service\SettingService;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class ExploreControllerOrderByTest extends TestCase
{
    /**
     * @dataProvider classroomOrderModes
     */
    public function testNormalizesPageSortingWithoutChangingFilters($query, $setting, $expectedMode, $expectedOrderBy)
    {
        $settings = $this->getMockBuilder(SettingService::class)->getMock();
        $settings->method('get')->with('classroom')->willReturn($setting);
        $controller = $this->getMockBuilder(ExploreController::class)
            ->setMethods(['getSettingService'])->getMock();
        $controller->method('getSettingService')->willReturn($settings);
        $filters = ['lastDays' => '7', 'categoryId' => '2', 'tags' => ['3'], 'filter' => ['price' => 'free'], 'page' => '2'];
        $request = Request::create('/classroom/explore', 'GET', array_merge($filters, $query));
        $method = new \ReflectionMethod(ExploreController::class, 'getClassroomSearchOrderBy');
        $method->setAccessible(true);

        list($conditions, $mode) = $method->invoke($controller, $request->query->all());

        $this->assertSame($filters, $conditions);
        $this->assertSame($expectedMode, $mode);
        $this->assertSame($expectedOrderBy, $this->mapServiceOrderBy($mode));
    }

    public function classroomOrderModes()
    {
        $orders = [
            'createdTime' => ['createdTime' => 'DESC'],
            'hitNum' => ['hitNum' => 'DESC'],
            'rating' => ['rating' => 'DESC'],
            'studentNum' => ['studentNum' => 'DESC'],
            'recommendedSeq' => ['recommendedSeq' => 'ASC', 'recommendedTime' => 'DESC', 'createdTime' => 'DESC'],
            'hotSeq' => ['hotSeq' => 'DESC', 'studentNum' => 'DESC', 'id' => 'DESC'],
        ];
        $cases = [];
        foreach ($orders as $mode => $orderBy) {
            $cases['request '.$mode] = [['orderBy' => $mode], ['explore_default_orderBy' => 'recommendedSeq'], $mode, $orderBy];
            $cases['default '.$mode] = [[], ['explore_default_orderBy' => $mode], $mode, $orderBy];
        }
        foreach (['array' => ['studentNum' => ';SELECT 1'], 'nested array' => ['rating' => ['DESC']], 'valid array' => ['studentNum' => 'DESC'], 'unknown' => 'unknown', 'integer' => 12, 'boolean' => true] as $label => $value) {
            $cases['invalid request '.$label] = [['orderBy' => $value], ['explore_default_orderBy' => 'hotSeq'], 'createdTime', ['createdTime' => 'DESC']];
            $cases['invalid default '.$label] = [[], ['explore_default_orderBy' => $value], 'createdTime', ['createdTime' => 'DESC']];
        }
        foreach (['missing' => [], 'empty string' => ['orderBy' => ''], 'empty array' => ['orderBy' => []], 'null' => ['orderBy' => null]] as $label => $query) {
            $cases['use default '.$label] = [$query, ['explore_default_orderBy' => 'hotSeq'], 'hotSeq', ['hotSeq' => 'DESC', 'studentNum' => 'DESC', 'id' => 'DESC']];
        }
        $cases['no configuration'] = [[], [], 'createdTime', ['createdTime' => 'DESC']];
        $cases['valid request overrides invalid default'] = [['orderBy' => 'rating'], ['explore_default_orderBy' => ['studentNum' => 'DESC']], 'rating', ['rating' => 'DESC']];

        return $cases;
    }

    public function testPreservesInternalServiceArraySorting()
    {
        $orderBy = ['studentNum' => 'desc', 'id' => 'ASC'];

        $this->assertSame($orderBy, $this->mapServiceOrderBy($orderBy));
    }

    private function mapServiceOrderBy($orderBy)
    {
        $service = new ClassroomServiceImpl(new Biz());
        $method = new \ReflectionMethod(ClassroomServiceImpl::class, 'getOrderBys');
        $method->setAccessible(true);

        return $method->invoke($service, $orderBy);
    }
}
