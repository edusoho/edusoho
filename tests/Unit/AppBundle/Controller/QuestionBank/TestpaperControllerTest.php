<?php

namespace Tests\Unit\AppBundle\Controller\QuestionBank;

use AppBundle\Controller\QuestionBank\TestpaperController;
use Codeages\Biz\Framework\Service\Exception\AccessDeniedException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class TestpaperControllerTest extends TestCase
{
    public function testPreviewUsesQuestionBankId()
    {
        $questionBankService = new FakeQuestionBankService([
            101 => ['id' => 101, 'itemBankId' => 501],
        ]);
        $controller = $this->createController($questionBankService, [
            'id' => 1001,
            'bank_id' => 501,
            'status' => 'open',
            'item_count' => 1,
            'type' => 'normal',
        ]);

        $response = $controller->previewAction(Request::create('/'), 101, 1001);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('testpaper/manage/preview.html.twig', $controller->renderedView);
        $this->assertSame([101], $questionBankService->managedBankIds);
        $this->assertSame([], $questionBankService->itemBankLookups);
    }

    public function testPreviewFallsBackToItemBankIdAndChecksResolvedQuestionBankPermission()
    {
        $questionBankService = new FakeQuestionBankService(
            [501 => ['id' => 501, 'itemBankId' => 999]],
            [501 => ['id' => 101, 'itemBankId' => 501]]
        );
        $controller = $this->createController($questionBankService, [
            'id' => 1001,
            'bank_id' => 501,
            'status' => 'open',
            'item_count' => 1,
            'type' => 'normal',
        ]);

        $response = $controller->previewAction(Request::create('/'), 501, 1001);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('testpaper/manage/preview.html.twig', $controller->renderedView);
        $this->assertSame([501], $questionBankService->itemBankLookups);
        $this->assertSame([101], $questionBankService->managedBankIds);
    }

    public function testPreviewRejectsAssessmentFromAnotherItemBank()
    {
        $questionBankService = new FakeQuestionBankService(
            [],
            [501 => ['id' => 101, 'itemBankId' => 501]]
        );
        $controller = $this->createController($questionBankService, [
            'id' => 1001,
            'bank_id' => 888,
            'status' => 'open',
            'item_count' => 1,
            'type' => 'normal',
        ]);

        $response = $controller->previewAction(Request::create('/'), 501, 1001);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('error', $controller->messageType);
        $this->assertSame('试卷不存在', $controller->message);
        $this->assertSame([], $questionBankService->managedBankIds);
    }

    public function testPreviewChecksPermissionAgainstResolvedQuestionBankId()
    {
        $questionBankService = new FakeQuestionBankService(
            [],
            [501 => ['id' => 101, 'itemBankId' => 501]],
            false
        );
        $controller = $this->createController($questionBankService, [
            'id' => 1001,
            'bank_id' => 501,
            'status' => 'open',
            'item_count' => 1,
            'type' => 'normal',
        ]);

        $this->expectException(AccessDeniedException::class);

        try {
            $controller->previewAction(Request::create('/'), 501, 1001);
        } finally {
            $this->assertSame([101], $questionBankService->managedBankIds);
        }
    }

    public function testQuestionSearchExpandsParentCategoryBeforeCountAndSearch()
    {
        $questionBankService = new FakeQuestionBankService([108 => ['id' => 108, 'itemBankId' => 501]]);
        $itemService = new FakeItemService(3, [
            ['id' => 1, 'category_id' => 217],
            ['id' => 2, 'category_id' => 217],
            ['id' => 3, 'category_id' => 216],
        ]);
        $itemCategoryService = new FakeItemCategoryService([216 => [217, 218]]);
        $controller = $this->createSearchController($questionBankService, $itemService, $itemCategoryService);

        $response = $controller->questionSearchAction(
            Request::create('/question_bank/108/question/search', 'GET', ['category_id' => '216', 'page' => 1]),
            108
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([108], $questionBankService->managedBankIds);
        $this->assertEquals([216], $itemCategoryService->childrenLookups);
        $this->assertCount(1, $itemService->countConditions);
        $this->assertCount(1, $itemService->searchConditions);
        $this->assertEquals($itemService->countConditions[0], $itemService->searchConditions[0]);
        $this->assertEquals([217, 218, 216], $itemService->countConditions[0]['category_ids']);
        $this->assertEquals(501, $itemService->countConditions[0]['bank_id']);
        $this->assertArrayNotHasKey('category_id', $itemService->countConditions[0]);
        $this->assertArrayNotHasKey('categoryId', $itemService->countConditions[0]);
        $this->assertSame('question-bank/widgets/question-pick-body.html.twig', $controller->renderedView);
        $this->assertSame(3, $controller->renderedParameters['paginator']->getItemCount());
        $this->assertCount(3, $controller->renderedParameters['items']);
    }

    public function testQuestionSearchUsesSelectedCategoryAndSharedPaginationConditions()
    {
        $questionBankService = new FakeQuestionBankService([108 => ['id' => 108, 'itemBankId' => 501]]);
        $itemService = new FakeItemService(15, [['id' => 11, 'category_id' => 217]]);
        $itemCategoryService = new FakeItemCategoryService([]);
        $controller = $this->createSearchController($questionBankService, $itemService, $itemCategoryService);

        $controller->questionSearchAction(
            Request::create('/question_bank/108/question/search', 'GET', ['category_id' => '217', 'page' => 2]),
            108
        );

        $this->assertEquals([217], $itemService->countConditions[0]['category_ids']);
        $this->assertEquals($itemService->countConditions[0], $itemService->searchConditions[0]);
        $this->assertEquals([217], $itemCategoryService->childrenLookups);
        $this->assertSame(10, $itemService->searchOffsets[0]);
        $this->assertSame(10, $itemService->searchLimits[0]);
        $this->assertSame(15, $controller->renderedParameters['paginator']->getItemCount());
        $this->assertSame(2, $controller->renderedParameters['paginator']->getCurrentPage());
    }

    public function testQuestionSearchKeepsUncategorizedAndAllCategoryFilters()
    {
        $questionBankService = new FakeQuestionBankService([108 => ['id' => 108, 'itemBankId' => 501]]);
        $itemService = new FakeItemService(1, []);
        $itemCategoryService = new FakeItemCategoryService([216 => [217]]);
        $controller = $this->createSearchController($questionBankService, $itemService, $itemCategoryService);

        $controller->questionSearchAction(Request::create('/question_bank/108/question/search', 'GET', ['category_id' => '0']), 108);
        $controller->questionSearchAction(Request::create('/question_bank/108/question/search', 'GET', ['category_id' => '']), 108);
        $controller->questionSearchAction(Request::create('/question_bank/108/question/search', 'GET'), 108);

        $this->assertSame([], $itemCategoryService->childrenLookups);
        $this->assertSame('0', $itemService->countConditions[0]['category_id']);
        $this->assertArrayNotHasKey('category_ids', $itemService->countConditions[0]);
        $this->assertSame('', $itemService->countConditions[1]['category_id']);
        $this->assertArrayNotHasKey('category_ids', $itemService->countConditions[1]);
        $this->assertArrayNotHasKey('category_id', $itemService->countConditions[2]);
        $this->assertArrayNotHasKey('category_ids', $itemService->countConditions[2]);
        foreach ([0, 1, 2] as $index) {
            $this->assertEquals($itemService->countConditions[$index], $itemService->searchConditions[$index]);
        }
    }

    public function testQuestionSearchSupportsLegacyCategoryIdParameter()
    {
        $questionBankService = new FakeQuestionBankService([108 => ['id' => 108, 'itemBankId' => 501]]);
        $itemService = new FakeItemService(1, []);
        $itemCategoryService = new FakeItemCategoryService([216 => [217]]);
        $controller = $this->createSearchController($questionBankService, $itemService, $itemCategoryService);

        $controller->questionSearchAction(Request::create('/question_bank/108/question/search', 'GET', ['categoryId' => '216']), 108);

        $this->assertEquals([217, 216], $itemService->countConditions[0]['category_ids']);
        $this->assertArrayNotHasKey('categoryId', $itemService->countConditions[0]);
        $this->assertArrayNotHasKey('category_id', $itemService->countConditions[0]);
    }

    private function createController(FakeQuestionBankService $questionBankService, array $assessment)
    {
        return new TestableTestpaperController(
            $questionBankService,
            new FakeAssessmentService($assessment)
        );
    }

    private function createSearchController(
        FakeQuestionBankService $questionBankService,
        FakeItemService $itemService,
        FakeItemCategoryService $itemCategoryService
    ) {
        return new TestableTestpaperController(
            $questionBankService,
            new FakeAssessmentService([]),
            $itemService,
            $itemCategoryService,
            new FakeQuestionTagService()
        );
    }
}

class TestableTestpaperController extends TestpaperController
{
    public $renderedView;
    public $renderedParameters = [];
    public $messageType;
    public $message;

    private $questionBankService;
    private $assessmentService;
    private $itemService;
    private $itemCategoryService;
    private $questionTagService;

    public function __construct(
        $questionBankService,
        $assessmentService,
        $itemService = null,
        $itemCategoryService = null,
        $questionTagService = null
    ) {
        $this->questionBankService = $questionBankService;
        $this->assessmentService = $assessmentService;
        $this->itemService = $itemService;
        $this->itemCategoryService = $itemCategoryService;
        $this->questionTagService = $questionTagService;
    }

    public function render($view, array $parameters = [], Response $response = null)
    {
        $this->renderedView = $view;
        $this->renderedParameters = $parameters;

        return new Response('rendered');
    }

    protected function createMessageResponse($type, $message, $title = '', $duration = 0, $goto = null)
    {
        $this->messageType = $type;
        $this->message = $message;

        return new Response($message, 404);
    }

    protected function getQuestionBankService()
    {
        return $this->questionBankService;
    }

    protected function getAssessmentService()
    {
        return $this->assessmentService;
    }

    protected function getItemService()
    {
        return $this->itemService;
    }

    protected function getItemCategoryService()
    {
        return $this->itemCategoryService;
    }

    protected function getQuestionTagService()
    {
        return $this->questionTagService;
    }
}

class FakeQuestionBankService
{
    public $itemBankLookups = [];
    public $managedBankIds = [];

    private $questionBanks;
    private $questionBanksByItemBankId;
    private $canManage;

    public function __construct(array $questionBanks = [], array $questionBanksByItemBankId = [], $canManage = true)
    {
        $this->questionBanks = $questionBanks;
        $this->questionBanksByItemBankId = $questionBanksByItemBankId;
        $this->canManage = $canManage;
    }

    public function getQuestionBank($id)
    {
        return isset($this->questionBanks[$id]) ? $this->questionBanks[$id] : null;
    }

    public function getQuestionBankByItemBankId($itemBankId)
    {
        $this->itemBankLookups[] = $itemBankId;

        return isset($this->questionBanksByItemBankId[$itemBankId]) ? $this->questionBanksByItemBankId[$itemBankId] : null;
    }

    public function canManageBank($bankId)
    {
        $this->managedBankIds[] = $bankId;

        return $this->canManage;
    }
}

class FakeAssessmentService
{
    private $assessment;

    public function __construct(array $assessment)
    {
        $this->assessment = $assessment;
    }

    public function showAssessment($assessmentId)
    {
        return $this->assessment;
    }
}

class FakeItemService
{
    public $countConditions = [];
    public $searchConditions = [];
    public $searchOffsets = [];
    public $searchLimits = [];

    private $total;
    private $items;

    public function __construct($total, array $items)
    {
        $this->total = $total;
        $this->items = $items;
    }

    public function countItems($conditions)
    {
        $this->countConditions[] = $conditions;

        return $this->total;
    }

    public function searchItems($conditions, $orderBy, $offset, $limit)
    {
        $this->searchConditions[] = $conditions;
        $this->searchOffsets[] = $offset;
        $this->searchLimits[] = $limit;

        return $this->items;
    }
}

class FakeItemCategoryService
{
    public $childrenLookups = [];

    private $children;

    public function __construct(array $children)
    {
        $this->children = $children;
    }

    public function findCategoryChildrenIds($id)
    {
        $this->childrenLookups[] = $id;

        return isset($this->children[$id]) ? $this->children[$id] : [];
    }

    public function findItemCategoriesByBankId($bankId)
    {
        return [];
    }
}

class FakeQuestionTagService
{
    public function findTagRelationsByItemIds($itemIds)
    {
        return [];
    }
}
