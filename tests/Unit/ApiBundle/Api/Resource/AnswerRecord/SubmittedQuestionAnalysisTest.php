<?php

namespace Tests\Unit\ApiBundle\Api\Resource\AnswerRecord;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AnswerRecord\AnswerRecordSubmitSingleAnswerFilter;
use ApiBundle\Api\Resource\ContinueAnswer\ContinueAnswer;
use ApiBundle\Api\Resource\Exercise\ExerciseResult;
use ApiBundle\Api\Util\AssetHelper;
use Biz\Activity\Service\ActivityService;
use Biz\Activity\Service\ExerciseActivityService;
use Biz\Course\Service\CourseService;
use Biz\Task\Service\TaskService;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\ItemBank\Answer\Service\AnswerQuestionReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRandomSeqService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReviewedQuestionService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerSceneService;
use Codeages\Biz\ItemBank\Answer\Service\Impl\AnswerServiceImpl;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Codeages\Biz\ItemBank\Item\Service\ItemService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class SubmittedQuestionAnalysisTest extends TestCase
{
    private $biz;
    private $container;
    private $previousContainer;

    protected function setUp()
    {
        $property = new \ReflectionProperty(AssetHelper::class, 'container');
        $property->setAccessible(true);
        $this->previousContainer = $property->getValue();
        $this->container = new Container();
        $stack = new RequestStack();
        $stack->push(Request::create('https://school.example/api/continue_answer'));
        $this->container->set('request_stack', $stack);
        AssetHelper::setContainer($this->container);
        $this->biz = new Biz();
        $this->biz['user'] = ['id' => 7, 'roles' => ['ROLE_USER']];
    }

    protected function tearDown()
    {
        $property = new \ReflectionProperty(AssetHelper::class, 'container');
        $property->setAccessible(true);
        $property->setValue(null, $this->previousContainer);
    }

    public function resumePaths()
    {
        return [['exercise'], ['continue']];
    }

    public function testSubmittedQuestionsPreserveExistingImagesAndNonAnalysisFields()
    {
        $formula = '<span data-tex="x" data-img="https://school.example/files/x.png"></span>';
        $questions = [
            ['questionId' => 4, 'analysis' => null],
            ['questionId' => 5, 'analysis' => ''],
            ['questionId' => 7, 'analysis' => '<img src="https://other.example/image.png">'],
            ['questionId' => 8, 'analysis' => $formula, 'response' => [$formula], 'answer' => ['C']],
        ];
        $expected = $questions;
        $expected[3]['analysis'] = '<img src="https://school.example/files/x.png">';
        $filter = new AnswerRecordSubmitSingleAnswerFilter();
        $filter->filterSubmittedQuestions($questions);
        $this->assertSame($expected, $questions);
        $filter->filterSubmittedQuestions($questions);
        $this->assertSame($expected, $questions);
    }

    /**
     * @dataProvider resumePaths
     */
    public function testResumeDisplaysSameFormulaImagesAsSingleSubmission($path)
    {
        $analysis = '<p>公式</p><span data-tex="x" data-display data-img="/files/question/a.png"></span>'
            .'<span data-tex="y" data-img="/files/question/b.png"></span><img src="/files/ordinary.png">';
        $single = ['questionAnalysis' => $analysis, 'itemAnalysis' => ''];
        (new AnswerRecordSubmitSingleAnswerFilter())->filter($single);
        $this->assertSame('<p>公式</p><img src="https://school.example/files/question/a.png">'
            .'<img src="https://school.example/files/question/b.png"><img src="https://school.example/files/ordinary.png">', $single['questionAnalysis']);

        $record = [
            'id' => 12, 'user_id' => 7, 'status' => 'doing', 'exercise_mode' => 1, 'answer_scene_id' => 3,
            'assessment_id' => 5, 'answer_report_id' => 0, 'admission_ticket' => '', 'limited_time' => 0,
            'exam_mode' => 0, 'begin_time' => 10, 'end_time' => 0, 'updated_time' => 12, 'used_time' => 2,
        ];
        $activity = ['mediaType' => 'exercise', 'ext' => ['answerSceneId' => 3]];
        $activities = $this->service('Activity:ActivityService', ActivityService::class);
        $activities->method('getActivity')->willReturn($activity);
        $activities->method('getActivityByAnswerSceneId')->willReturn($activity);
        $records = $this->service('ItemBank:Answer:AnswerRecordService', AnswerRecordService::class);
        $records->method('get')->willReturn($record);
        $records->method('getLatestAnswerRecordByAnswerSceneIdAndUserId')->willReturn($record);
        $this->service('ItemBank:Answer:AnswerSceneService', AnswerSceneService::class)->method('get')->willReturn(['id' => 3]);
        $this->service('ItemBank:Assessment:AssessmentService', AssessmentService::class)->method('showAssessment')
            ->willReturn(['id' => 5, 'name' => '练习', 'description' => '', 'displayable' => 0, 'sections' => []]);

        // 保留题库组件真实的 getSubmittedQuestions 逻辑，模拟续答，不写入答题记录。
        $answers = $this->getMockBuilder(AnswerServiceImpl::class)->setConstructorArgs([$this->biz])
            ->setMethods(['continueAnswer', 'getAssessmentResponseByAnswerRecordId'])->getMock();
        $this->biz['@ItemBank:Answer:AnswerService'] = $answers;
        $answers->method('continueAnswer')->willReturn($record);
        $answers->method('getAssessmentResponseByAnswerRecordId')->willReturn([]);
        $reviewed = $this->service('ItemBank:Answer:AnswerReviewedQuestionService', AnswerReviewedQuestionService::class);
        $reviewed->method('findByAnswerRecordId')->willReturn([['question_id' => 64, 'is_reviewed' => 1]]);
        $reviewed->method('countReviewedByAnswerRecordId')->willReturn(1);
        $this->service('ItemBank:Answer:AnswerQuestionReportService', AnswerQuestionReportService::class)->method('findByAnswerRecordId')
            ->willReturn([['question_id' => 64, 'status' => 'right', 'response' => ['D']]]);
        $this->service('ItemBank:Item:ItemService', ItemService::class)->method('findQuestionsByQuestionIdsIncludeDeleted')
            ->willReturn([64 => ['analysis' => $analysis, 'answer' => ['D']]]);

        if ('exercise' === $path) {
            $this->service('Task:TaskService', TaskService::class)->method('getTask')->willReturn(['courseId' => 1, 'activityId' => 2, 'type' => 'exercise']);
            $courses = $this->service('Course:CourseService', CourseService::class);
            $courses->method('getCourse')->willReturn(['id' => 1]);
            $courses->method('canTakeCourse')->willReturn(true);
            $this->service('Activity:ExerciseActivityService', ExerciseActivityService::class)->method('isExerciseAssessment')->willReturn(true);
            $this->service('ItemBank:Answer:AnswerReportService', AnswerReportService::class)->method('getSimple')->willReturn([]);
            $response = (new ExerciseResult($this->container, $this->biz))->add(new ApiRequest('/exercises/5/results', 'POST', [], ['targetId' => 8]), 5);
        } else {
            $this->service('ItemBank:Answer:AnswerRandomSeqService', AnswerRandomSeqService::class)->method('shuffleItemsAndOptionsIfNecessary')
                ->willReturnArgument(0);
            $response = (new ContinueAnswer($this->container, $this->biz))->add(new ApiRequest('/continue_answer', 'POST', [], ['answer_record_id' => 12]));
        }

        $this->assertSame(1, $response['reviewedCount']);
        $this->assertSame([[
            'questionId' => 64, 'answer' => ['D'], 'analysis' => $single['questionAnalysis'],
            'manualMarking' => 0, 'status' => 'right', 'response' => ['D'],
        ]], $response['submittedQuestions']);
    }

    private function service($name, $class)
    {
        return $this->biz['@'.$name] = $this->createMock($class);
    }
}
