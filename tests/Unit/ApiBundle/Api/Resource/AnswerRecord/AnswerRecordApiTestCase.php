<?php

namespace Tests\Unit\ApiBundle\Api\Resource\AnswerRecord;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\PathParser;
use ApiBundle\Api\Resource\FieldFilterFactory;
use ApiBundle\Api\Resource\ResourceManager;
use ApiBundle\Api\ResourceKernel;
use ApiBundle\Api\Util\ExceptionUtil;
use ApiBundle\Security\Authentication\DefaultResourceAuthenticationProvider;
use Biz\Activity\Service\ActivityService;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use Codeages\Biz\ItemBank\Answer\Service\AnswerRecordService;
use Codeages\Biz\ItemBank\Answer\Service\AnswerReportService;
use Codeages\RateLimiter\RateLimiter;
use Doctrine\Common\Annotations\AnnotationReader;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

abstract class AnswerRecordApiTestCase extends TestCase
{
    protected $biz;
    protected $records;
    protected $reports;
    protected $activity;
    protected $limiter;
    protected $record = ['id' => 12, 'user_id' => 7, 'answer_scene_id' => 42, 'assessment_id' => 15, 'status' => 'finished', 'answer_report_id' => 8];

    protected function setUp()
    {
        $this->biz = new Biz();
        $this->biz['user'] = (new CurrentUser())->fromArray(['id' => 7, 'roles' => ['ROLE_USER']]);
        $this->biz['logger'] = new NullLogger();
        $this->limiter = $this->createMock(RateLimiter::class);
        $this->biz['ratelimiter.factory'] = $this->biz->protect(function () {
            return $this->limiter;
        });
        $this->records = $this->mockService('ItemBank:Answer:AnswerRecordService', AnswerRecordService::class);
        $this->reports = $this->mockService('ItemBank:Answer:AnswerReportService', AnswerReportService::class);
        $this->activity = $this->mockService('Activity:ActivityService', ActivityService::class);
    }

    public function mismatchedReports()
    {
        $report = ['answer_record_id' => 12, 'user_id' => 7, 'answer_scene_id' => 42, 'assessment_id' => 15];

        return [
            'record' => [['answer_record_id' => 13] + $report],
            'owner' => [['user_id' => 9] + $report],
            'scene' => [['answer_scene_id' => 43] + $report],
            'assessment' => [['assessment_id' => 16] + $report],
        ];
    }

    protected function getResponse($path, $expectedStatus = 200)
    {
        $container = new Container();
        $container->set('biz', $this->biz);
        $reader = new AnnotationReader();
        $container->set('annotation_reader', $reader);
        $container->set('api.field.filter.factory', new FieldFilterFactory($reader));
        $container->set('api.path.parser', new PathParser());
        $container->set('api.resource.manager', new ResourceManager($container));
        $storage = new TokenStorage();
        if ($this->biz['user']->isLogin()) {
            $storage->setToken($this->createMock(TokenInterface::class));
        }
        $container->set('security.token_storage', $storage);
        $container->set('api_authentication_manager', new DefaultResourceAuthenticationProvider($container));
        try {
            $result = (new ResourceKernel($container))->handleApiRequest(new ApiRequest($path, 'GET'));
            $this->assertEquals($expectedStatus, 200);

            return $result;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            list($error, $status) = ExceptionUtil::getErrorAndHttpCodeFromException($exception, false);
            $this->assertEquals($expectedStatus, $status, $exception->getMessage());
            $this->assertEquals(['message', 'code'], array_keys($error));

            return $error;
        }
    }

    protected function mockService($alias, $type)
    {
        return $this->biz['@'.$alias] = $this->createMock($type);
    }
}
