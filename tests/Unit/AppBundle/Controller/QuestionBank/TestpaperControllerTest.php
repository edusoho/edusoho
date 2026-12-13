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

    private function createController(FakeQuestionBankService $questionBankService, array $assessment)
    {
        return new TestableTestpaperController(
            $questionBankService,
            new FakeAssessmentService($assessment)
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

    public function __construct($questionBankService, $assessmentService)
    {
        $this->questionBankService = $questionBankService;
        $this->assessmentService = $assessmentService;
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
