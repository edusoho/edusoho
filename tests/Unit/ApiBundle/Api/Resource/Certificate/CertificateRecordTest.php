<?php

namespace Tests\Unit\ApiBundle\Api\Resource\Certificate;

use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Exception\ErrorCode;
use ApiBundle\Api\PathParser;
use ApiBundle\Api\Resource\Certificate\CertificateRecord;
use ApiBundle\Api\Resource\FieldFilterFactory;
use ApiBundle\Api\Resource\ResourceProxy;
use Biz\Certificate\CertificateException;
use Biz\Certificate\Strategy\CertificateStrategyContext;
use Biz\User\CurrentUser;
use Codeages\Biz\Framework\Context\Biz;
use Doctrine\Common\Annotations\AnnotationReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

class CertificateRecordTest extends TestCase
{
    const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWPkj9rHwMDAxMDAwMDAAAANTwErLqBdEwAAAABJRU5ErkJggg==';

    private $certificate;
    private $certificateService;
    private $recordService;
    private $userService;
    private $strategy;

    protected function setUp()
    {
        $this->certificate = [
            'id' => '12',
            'name' => '培训结业证书',
            'targetType' => 'course',
            'targetId' => '88',
            'description' => '完成培训后发放',
            'templateId' => '6',
            'code' => 'COURSE2026',
            'status' => 'published',
            'expiryDay' => '0',
            'autoIssue' => '1',
            'creator' => 900,
        ];
        $this->certificateService = $this->mockMethods(['get']);
        $this->certificateService->method('get')->willReturnCallback(function () {
            return $this->certificate;
        });
        $this->recordService = $this->mockMethods(['get', 'search', 'count']);
        $this->userService = $this->mockMethods([
            'findUsersByIds', 'findUserProfilesByIds', 'searchUsers', 'searchUserProfiles',
            'getUser', 'getUserProfile', 'getUserAndProfile',
        ]);
        $this->strategy = $this->mockMethods(['getCertificateImg', 'findTargetsByIds', 'findTargetsByTargetTitle', 'getTarget']);
        $this->userService->expects($this->never())->method('getUser');
        $this->userService->expects($this->never())->method('getUserProfile');
        $this->userService->expects($this->never())->method('getUserAndProfile');
        $this->strategy->expects($this->never())->method('getTarget');
    }

    public function testNestedRoutesResolveToTheAdminRecordResource()
    {
        $parser = new PathParser();
        foreach ([
            ['/api/certificates/12/records', 'search', ['12']],
            ['/api/certificates/12/records/358', 'get', ['12', '358']],
        ] as $route) {
            $meta = $parser->parse(new ApiRequest($route[0], 'GET'));
            $this->assertSame(CertificateRecord::class, $meta->getResourceClassName());
            $this->assertSame($route[1], $meta->getResMethod());
            $this->assertSame($route[2], $meta->getSlugs());
        }
    }

    public function testSearchScopesRecordsToThePathAndLoadsRelatedDataInBatches()
    {
        $records = [
            $this->record(['id' => '359']),
            $this->record(['id' => '358', 'status' => 'expired']),
            $this->record(['id' => '357', 'userId' => '2048', 'targetId' => '99', 'status' => 'cancelled']),
        ];
        $conditions = ['certificateId' => '12', 'statuses' => ['valid', 'expired', 'cancelled']];
        $this->certificateService->expects($this->once())->method('get')->with('12');
        $this->recordService->expects($this->once())->method('search')
            ->with($conditions, ['createdTime' => 'DESC', 'id' => 'DESC'], 10, 20)->willReturn($records);
        $this->recordService->expects($this->once())->method('count')->with($conditions)->willReturn(31);
        $this->userService->expects($this->once())->method('findUsersByIds')->with(['1024', '2048'])->willReturn([
            1024 => ['id' => '1024', 'nickname' => 'zhangsan', 'email' => 'private@example.test', 'verifiedMobile' => '13800000000'],
            2048 => ['id' => '2048', 'nickname' => 'lisi'],
        ]);
        $this->userService->expects($this->once())->method('findUserProfilesByIds')->with(['1024', '2048'])->willReturn([
            1024 => ['id' => '1024', 'truename' => '张三', 'idcard' => 'private-idcard'],
            2048 => ['id' => '2048', 'truename' => '李四'],
        ]);
        $this->strategy->expects($this->once())->method('findTargetsByIds')->with(['88', '99'])->willReturn([
            88 => ['id' => '88', 'title' => '新员工培训'],
            99 => ['id' => '99', 'title' => '安全培训'],
        ]);
        $this->strategy->expects($this->never())->method('getCertificateImg');

        $result = $this->resource()->search($this->request([
            'offset' => '10', 'limit' => '20', 'certificateId' => 999,
            'statuses' => ['none'], 'statusNotIn' => [], 'userIds' => [999],
            'targetIds' => [999], 'sort' => 'id', 'certificateCode' => 'forged',
        ]), '12');

        $this->assertSame(['total' => 31, 'offset' => 10, 'limit' => 20], $result['paging']);
        $this->assertSame([359, 358, 357], array_column($result['data'], 'id'));
        $this->assertSame(['valid', 'expired', 'cancelled'], array_column($result['data'], 'status'));
        $this->assertSame(['id' => 1024, 'nickname' => 'zhangsan', 'truename' => '张三'], $result['data'][0]['user']);
        $this->assertSame(['type' => 'course', 'id' => 88, 'title' => '新员工培训'], $result['data'][0]['target']);
        $this->assertSame(['type' => 'course', 'id' => 99, 'title' => '安全培训'], $result['data'][2]['target']);
        $this->assertNull($result['data'][0]['expiryTime']);
        $this->assertSame(date('c', 1722470400), $result['data'][0]['issueTime']);
        foreach ($result['data'] as $record) {
            $this->assertSame(12, $record['certificateId']);
            $expectedFields = [
                'id', 'certificateId', 'certificateCode', 'user', 'target', 'status',
                'issueTime', 'expiryTime', 'createdTime', 'updatedTime',
            ];
            $actualFields = array_keys($record);
            sort($expectedFields);
            sort($actualFields);
            $this->assertSame($expectedFields, $actualFields);
        }
    }

    /**
     * @dataProvider statuses
     */
    public function testSearchSupportsOnlyThePublishedRecordStates($status)
    {
        $query = null === $status ? [] : ['status' => $status];
        $conditions = ['certificateId' => '12', 'statuses' => ['valid', 'expired', 'cancelled']];
        if (null !== $status && 'all' !== $status) {
            $conditions['status'] = $status;
        }
        $this->expectEmptySearch($conditions);
        $this->userService->expects($this->never())->method('findUsersByIds');
        $this->userService->expects($this->never())->method('findUserProfilesByIds');
        $this->strategy->expects($this->never())->method('findTargetsByIds');
        $this->strategy->expects($this->never())->method('getCertificateImg');

        $result = $this->resource()->search($this->request($query), '12');

        $this->assertSame(['data' => [], 'paging' => ['total' => 0, 'offset' => 0, 'limit' => 10]], $result);
    }

    public function statuses()
    {
        return [[null], ['all'], ['valid'], ['expired'], ['cancelled']];
    }

    /**
     * @dataProvider keywordTypes
     */
    public function testSearchUsesTheExistingKeywordLookupAndTrimsWhitespace($keywordType)
    {
        $conditions = ['certificateId' => '12', 'statuses' => ['valid', 'expired', 'cancelled'], 'status' => 'valid'];
        if ('code' === $keywordType) {
            $conditions['certificateCode'] = 'name';
        } elseif ('batch' === $keywordType) {
            $this->strategy->expects($this->once())->method('findTargetsByTargetTitle')->with('name')->willReturn([['id' => 88]]);
            $conditions['targetIds'] = [88];
        } else {
            $method = 'truename' === $keywordType ? 'searchUserProfiles' : 'searchUsers';
            $this->userService->expects($this->once())->method($method)
                ->with([$keywordType => 'name'], [], 0, PHP_INT_MAX, ['id'])->willReturn([['id' => 1024], ['id' => 2048]]);
            $conditions['userIds'] = [1024, 2048];
        }
        $this->expectEmptySearch($conditions);

        $this->resource()->search($this->request(['status' => 'valid', 'keywordType' => $keywordType, 'keyword' => " \tname\n"]), '12');
    }

    public function keywordTypes()
    {
        return [['truename'], ['nickname'], ['verifiedMobile'], ['email'], ['batch'], ['code']];
    }

    /**
     * @dataProvider lookupTypes
     */
    public function testUnmatchedKeywordCannotReturnAllCertificateRecords($keywordType)
    {
        $conditions = ['certificateId' => '12', 'statuses' => ['valid', 'expired', 'cancelled']];
        if ('batch' === $keywordType) {
            $this->strategy->method('findTargetsByTargetTitle')->willReturn([]);
            $conditions['targetIds'] = [-1];
        } else {
            $this->userService->method('truename' === $keywordType ? 'searchUserProfiles' : 'searchUsers')->willReturn([]);
            $conditions['userIds'] = [-1];
        }
        $this->expectEmptySearch($conditions);

        $this->resource()->search($this->request(['keywordType' => $keywordType, 'keyword' => 'missing']), '12');
    }

    public function lookupTypes()
    {
        return [['truename'], ['nickname'], ['batch']];
    }

    public function testZeroKeywordIsNotTreatedAsMissing()
    {
        $this->expectEmptySearch([
            'certificateId' => '12', 'statuses' => ['valid', 'expired', 'cancelled'], 'certificateCode' => '0',
        ]);

        $this->resource()->search($this->request(['keywordType' => 'code', 'keyword' => ' 0 ']), '12');
    }

    public function testWhitespaceOnlyKeywordWithoutTypeIsIgnored()
    {
        $this->expectEmptySearch(['certificateId' => '12', 'statuses' => ['valid', 'expired', 'cancelled']]);

        $this->resource()->search($this->request(['keyword' => " \t\r\n"]), '12');
    }

    public function testMaximumPageSizeIsAccepted()
    {
        $this->expectEmptySearch(['certificateId' => '12', 'statuses' => ['valid', 'expired', 'cancelled']], 3, 100);

        $result = $this->resource()->search($this->request(['offset' => '3', 'limit' => '100']), '12');

        $this->assertSame(['total' => 0, 'offset' => 3, 'limit' => 100], $result['paging']);
    }

    public function testSearchHandlesDeletedTargetsAndMissingProfiles()
    {
        $this->recordService->method('search')->willReturn([
            $this->record(),
            $this->record(['id' => '359', 'userId' => '2048']),
        ]);
        $this->recordService->method('count')->willReturn(2);
        $this->userService->method('findUsersByIds')->willReturn([
            1024 => ['id' => '1024', 'nickname' => 'old-name', 'destroyed' => 1],
        ]);
        $this->userService->method('findUserProfilesByIds')->willReturn([]);
        $this->strategy->method('findTargetsByIds')->willReturn([]);
        $this->strategy->expects($this->never())->method('getCertificateImg');

        $result = $this->resource()->search($this->request(), '12');

        $this->assertSame(['id' => 1024, 'nickname' => '账号已注销', 'truename' => ''], $result['data'][0]['user']);
        $this->assertSame(['id' => 2048, 'nickname' => '', 'truename' => ''], $result['data'][1]['user']);
        $this->assertSame(['type' => 'course', 'id' => 88, 'title' => ''], $result['data'][0]['target']);
    }

    /**
     * @dataProvider invalidQueries
     */
    public function testInvalidQueryReturnsBadRequestBeforeReadingStudentData(array $query)
    {
        $this->recordService->expects($this->never())->method('search');
        $this->recordService->expects($this->never())->method('count');
        $this->userService->expects($this->never())->method('searchUsers');
        $this->userService->expects($this->never())->method('searchUserProfiles');
        $this->userService->expects($this->never())->method('findUsersByIds');

        $this->assertHttpError(400, ErrorCode::INVALID_ARGUMENT, function () use ($query) {
            $this->resource()->search($this->request($query), '12');
        });
    }

    public function invalidQueries()
    {
        return [
            'unreviewed status' => [['status' => 'none']],
            'rejected status' => [['status' => 'reject']],
            'unknown status' => [['status' => 'unknown']],
            'array status' => [['status' => ['valid']]],
            'missing keyword' => [['keywordType' => 'truename']],
            'missing keyword type' => [['keyword' => 'name']],
            'whitespace keyword with type' => [['keywordType' => 'truename', 'keyword' => '  ']],
            'unsupported keyword type' => [['keywordType' => 'idcard', 'keyword' => 'name']],
            'array keyword type' => [['keywordType' => ['truename'], 'keyword' => 'name']],
            'array keyword' => [['keywordType' => 'truename', 'keyword' => ['name']]],
            'negative offset' => [['offset' => '-1']],
            'fractional offset' => [['offset' => '1.5']],
            'text offset' => [['offset' => 'garbage']],
            'array offset' => [['offset' => ['1']]],
            'overflowing offset' => [['offset' => '99999999999999999999999999']],
            'zero limit' => [['limit' => '0']],
            'negative limit' => [['limit' => '-1']],
            'oversized limit' => [['limit' => '101']],
            'fractional limit' => [['limit' => '2.5']],
            'text limit' => [['limit' => '20records']],
            'exponential limit' => [['limit' => '1e1']],
            'array limit' => [['limit' => ['10']]],
        ];
    }

    /**
     * @dataProvider resourceMethods
     */
    public function testMissingCertificateIsNotFoundBeforeReadingRecords($method)
    {
        $this->certificate = null;
        $this->recordService->expects($this->never())->method('get');
        $this->recordService->expects($this->never())->method('search');
        $this->strategy->expects($this->never())->method('getCertificateImg');

        $this->assertHttpError(404, CertificateException::NOTFOUND_CERTIFICATE, function () use ($method) {
            call_user_func_array([$this->resource(), $method], [$this->request(), '12', '358']);
        });
    }

    public function resourceMethods()
    {
        return [['search'], ['get']];
    }

    /**
     * @dataProvider invalidIds
     */
    public function testInvalidCertificateIdsAreNotQueried($id)
    {
        $this->certificateService->expects($this->never())->method('get');
        $this->recordService->expects($this->never())->method('search');
        $this->recordService->expects($this->never())->method('get');
        foreach (['search', 'get'] as $method) {
            $this->assertHttpError(404, CertificateException::NOTFOUND_CERTIFICATE, function () use ($method, $id) {
                call_user_func_array([$this->resource(), $method], [$this->request(), $id, '358']);
            });
        }
    }

    /**
     * @dataProvider invalidIds
     */
    public function testInvalidRecordIdsCannotReachTheImageRenderer($recordId)
    {
        $this->recordService->expects($this->never())->method('get');
        $this->strategy->expects($this->never())->method('getCertificateImg');

        $this->assertHttpError(404, CertificateException::NOTFOUND_RECORD, function () use ($recordId) {
            $this->resource()->get($this->request(), '12', $recordId);
        });
    }

    public function invalidIds()
    {
        return [['0'], ['-1'], ['1.5'], ['1e1'], ['invalid'], ['99999999999999999999999999']];
    }

    /**
     * @dataProvider inaccessibleRecords
     */
    public function testInaccessibleRecordIsNotFoundBeforeRenderingOrLoadingItsUser($record)
    {
        $this->recordService->expects($this->once())->method('get')->with('358')->willReturn($record);
        $this->strategy->expects($this->never())->method('getCertificateImg');
        $this->userService->expects($this->never())->method('findUsersByIds');
        $this->userService->expects($this->never())->method('findUserProfilesByIds');

        $this->assertHttpError(404, CertificateException::NOTFOUND_RECORD, function () {
            $this->resource()->get($this->request(), '12', '358');
        });
    }

    public function inaccessibleRecords()
    {
        return [
            'missing' => [null],
            'other certificate' => [['id' => 358, 'certificateId' => 99, 'status' => 'valid']],
            'unreviewed' => [['id' => 358, 'certificateId' => 12, 'status' => 'none']],
            'rejected' => [['id' => 358, 'certificateId' => 12, 'status' => 'reject']],
            'unknown state' => [['id' => 358, 'certificateId' => 12, 'status' => 'future-state']],
        ];
    }

    /**
     * @dataProvider detailVariants
     */
    public function testDetailReturnsCurrentCertificateAndPngForEverySupportedState($targetType, $status)
    {
        $this->certificate['targetType'] = $targetType;
        $record = $this->record(['targetType' => $targetType, 'status' => $status]);
        $this->recordService->expects($this->once())->method('get')->with('358')->willReturn($record);
        $this->stubRelatedData();
        $this->strategy->expects($this->once())->method('getCertificateImg')
            ->with($this->callback(function ($actual) use ($record) {
                return $record === array_intersect_key($actual, $record);
            }))->willReturn(self::PNG);

        $result = $this->resource()->get($this->request(), '12', '358');

        $this->assertSame(358, $result['id']);
        $this->assertSame($status, $result['status']);
        $this->assertSame(['id' => 1024, 'nickname' => 'zhangsan', 'truename' => '张三'], $result['user']);
        $this->assertSame(['type' => $targetType, 'id' => 88, 'title' => '培训'], $result['target']);
        $this->assertSame(12, $result['certificate']['id']);
        $this->assertSame($targetType, $result['certificate']['targetType']);
        $this->assertTrue($result['certificate']['autoIssue']);
        $this->assertSame(0, $result['certificate']['expiryDay']);
        $this->assertArrayNotHasKey('creator', $result['certificate']);
        $this->assertSame([
            'mimeType' => 'image/png', 'encoding' => 'base64', 'data' => self::PNG, 'fileName' => '培训结业证书.png',
        ], $result['image']);
        $image = base64_decode($result['image']['data'], true);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($image, 0, 8));
        $this->assertSame('image/png', getimagesizefromstring($image)['mime']);
        $decoded = imagecreatefromstring($image);
        $this->assertNotFalse($decoded);
        $this->assertSame(2, imagesx($decoded));
        $this->assertSame(2, imagesy($decoded));
        imagedestroy($decoded);
        $this->assertSame('https', parse_url($result['qrcodeUrl'], PHP_URL_SCHEME));
        $this->assertSame('school.example', parse_url($result['qrcodeUrl'], PHP_URL_HOST));
        parse_str(parse_url($result['qrcodeUrl'], PHP_URL_QUERY), $query);
        $this->assertSame('https://school.example/certificate/record/358?code=COURSE2026104832', $query['text']);
        $this->assertArrayNotHasKey('auditUserId', $result);
        $this->assertArrayNotHasKey('rejectReason', $result);
    }

    public function detailVariants()
    {
        return [
            ['course', 'valid'], ['course', 'expired'], ['course', 'cancelled'],
            ['classroom', 'valid'], ['classroom', 'expired'], ['classroom', 'cancelled'],
        ];
    }

    public function testDetailRendersOnEveryRequestAndSanitizesTheDownloadFilename()
    {
        $this->certificate['name'] = "培训/证书\\\"'\r\n\x00";
        $this->recordService->method('get')->willReturn($this->record());
        $this->stubRelatedData(2);
        $this->strategy->expects($this->exactly(2))->method('getCertificateImg')->willReturn(self::PNG);
        $resource = $this->resource();

        for ($i = 0; $i < 2; ++$i) {
            $result = $resource->get($this->request(), '12', '358');
            $this->assertSame(0, preg_match('/[\x00-\x1f\x7f"\'\/\\\\]/', $result['image']['fileName']));
            $this->assertSame('.png', substr($result['image']['fileName'], -4));
            $this->assertGreaterThan(4, strlen($result['image']['fileName']));
        }
    }

    /**
     * @dataProvider invalidImages
     */
    public function testInvalidRenderedImageReturnsServerError($image)
    {
        $this->recordService->method('get')->willReturn($this->record());
        $this->stubRelatedData();
        $this->strategy->expects($this->once())->method('getCertificateImg')->willReturn($image);

        $this->assertHttpError(500, null, function () {
            $this->resource()->get($this->request(), '12', '358');
        });
    }

    public function invalidImages()
    {
        return [
            'empty image' => [''],
            'null image' => [null],
            'array image' => [[]],
            'invalid base64' => ['not base64 !'],
            'non-image base64' => [base64_encode('not a PNG')],
            'gif image' => ['R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'],
            'data URL instead of base64' => ['data:image/png;base64,'.self::PNG],
            'truncated PNG without header checksum' => [base64_encode(substr(base64_decode(self::PNG), 0, 29))],
            'truncated PNG with only its header' => [base64_encode(substr(base64_decode(self::PNG), 0, 33))],
            'PNG with invalid IDAT checksum' => ['iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jv7sAAAAASUVORK5CYII='],
        ];
    }

    /**
     * @dataProvider imageErrors
     */
    public function testRenderingExceptionsReturnAnExplicitServerError($error)
    {
        $this->recordService->method('get')->willReturn($this->record());
        $this->stubRelatedData();
        $this->strategy->expects($this->once())->method('getCertificateImg')->willReturnCallback(function () use ($error) {
            throw $error;
        });

        $this->assertHttpError(500, null, function () {
            $this->resource()->get($this->request(), '12', '358');
        });
    }

    public function imageErrors()
    {
        return [[new \RuntimeException('rendering failed')], [new \Error('image builder failed')]];
    }

    private function request(array $query = [])
    {
        return new ApiRequest('/api/certificates/12/records', 'GET', $query);
    }

    private function resource()
    {
        $biz = new Biz();
        $biz['user'] = (new CurrentUser())->fromArray(['id' => 1, 'roles' => ['ROLE_ADMIN']]);
        $biz['@Certificate:CertificateService'] = $this->certificateService;
        $biz['@Certificate:RecordService'] = $this->recordService;
        $biz['@User:UserService'] = $this->userService;
        $biz['certificate.strategy_context'] = new CertificateStrategyContext($biz);
        $biz['certificate.course_strategy'] = $this->strategy;
        $biz['certificate.classroom_strategy'] = $this->strategy;
        $routes = new RouteCollection();
        $routes->add('certificate_record', new Route('/certificate/record/{recordId}'));
        $routes->add('common_qrcode', new Route('/common/qrcode'));
        $container = new Container();
        $container->set('router', new UrlGenerator($routes, new RequestContext('', 'GET', 'school.example', 'https')));

        return new ResourceProxy(new FieldFilterFactory(new AnnotationReader()), new CertificateRecord($container, $biz));
    }

    private function expectEmptySearch(array $conditions, $offset = 0, $limit = 10)
    {
        $this->recordService->expects($this->once())->method('search')
            ->with($conditions, ['createdTime' => 'DESC', 'id' => 'DESC'], $offset, $limit)->willReturn([]);
        $this->recordService->expects($this->once())->method('count')->with($conditions)->willReturn(0);
    }

    private function stubRelatedData($times = 1)
    {
        $this->userService->expects($this->exactly($times))->method('findUsersByIds')->with(['1024'])->willReturn([
            1024 => ['id' => '1024', 'nickname' => 'zhangsan'],
        ]);
        $this->userService->expects($this->exactly($times))->method('findUserProfilesByIds')->with(['1024'])->willReturn([
            1024 => ['id' => '1024', 'truename' => '张三'],
        ]);
        $this->strategy->expects($this->exactly($times))->method('findTargetsByIds')->with(['88'])->willReturn([
            88 => ['id' => '88', 'title' => '培训'],
        ]);
    }

    private function record(array $overrides = [])
    {
        return array_replace([
            'id' => '358', 'certificateId' => '12', 'certificateCode' => 'COURSE2026104832',
            'userId' => '1024', 'targetType' => 'course', 'targetId' => '88', 'status' => 'valid',
            'issueTime' => '1722470400', 'expiryTime' => '0',
            'createdTime' => '1722470400', 'updatedTime' => '1722470400',
            'auditUserId' => 999, 'auditTime' => 1722470400, 'rejectReason' => 'internal-only',
        ], $overrides);
    }

    private function mockMethods(array $methods)
    {
        return $this->getMockBuilder(\stdClass::class)->setMethods($methods)->getMock();
    }

    private function assertHttpError($status, $code, callable $callback)
    {
        $caught = null;
        try {
            $callback();
        } catch (\Exception $exception) {
            $caught = $exception;
        }
        $this->assertInstanceOf(HttpExceptionInterface::class, $caught);
        $this->assertSame($status, (int) $caught->getStatusCode());
        if (null !== $code) {
            $this->assertSame($code, $caught->getCode());
        }
    }
}
