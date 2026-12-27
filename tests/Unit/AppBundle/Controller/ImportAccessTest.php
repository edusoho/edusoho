<?php

namespace Tests\Unit\AppBundle\Controller;

use AppBundle\Common\RemoteImage;
use AppBundle\Common\SafeHttpClient;
use AppBundle\Controller\FileChooserController;
use AppBundle\Controller\Question\ManageController as QuestionController;
use AppBundle\Controller\Testpaper\ManageController as TestpaperController;
use Biz\Content\Service\FileService;
use Biz\Course\CourseException;
use Biz\Course\Service\CourseService;
use Biz\OpenCourse\Service\OpenCourseService;
use Biz\Question\QuestionParseClient;
use Biz\Question\Service\QuestionService;
use Biz\QuestionBank\QuestionBankException;
use Biz\QuestionBank\Service\QuestionBankService;
use Biz\User\CurrentUser;
use Biz\User\Service\TokenService;
use Codeages\Biz\ItemBank\Assessment\Service\AssessmentService;
use Codeages\Biz\ItemBank\Item\Service\ItemService;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ControllerResolver;
use Symfony\Component\HttpKernel\HttpKernel;

class ImportAccessTest extends \PHPUnit_Framework_TestCase
{
    const PLAYER = '<iframe src="https://player.youku.com/embed/XNTgxOTA5ODg0"></iframe>';

    /**
     * @dataProvider accessMatrix
     */
    public function testCourseImportPermission($loggedIn, $open, $allowed, $status)
    {
        $controller = $this->getMockBuilder(FileChooserController::class)
            ->setMethods(['getCurrentUser', 'createService'])->getMock();
        $controller->method('getCurrentUser')->willReturn($this->user($loggedIn ? 7 : 0));
        $service = $this->createMock($open ? OpenCourseService::class : CourseService::class);
        $controller->expects($loggedIn ? $this->once() : $this->never())->method('createService')
            ->with($open ? 'OpenCourse:OpenCourseService' : 'Course:CourseService')->willReturn($service);
        if ($loggedIn) {
            $check = $service->expects($this->once())->method($open ? 'tryManageOpenCourse' : 'tryManageCourse')->with(42);
            if (!$allowed) {
                $check->willThrowException(CourseException::FORBIDDEN_MANAGE_COURSE());
            }
        }

        $request = Request::create('/media/'.($open ? 'open-course' : 'course').'/42/import', 'GET', ['url' => self::PLAYER]);
        $request->attributes->set('_controller', [$controller, $open ? 'openCourseImportAction' : 'importAction']);
        $request->attributes->set('courseId', 42);
        $response = $this->dispatch($request);
        $this->assertSame($status, $response->getStatusCode());
        $result = json_decode($response->getContent(), true);
        $this->assertArrayNotHasKey('content', $result);
        if (200 === $status) {
            $this->assertSame('youku', $result['source']);
            $this->assertSame('//player.youku.com/embed/XNTgxOTA5ODg0', $result['files'][0]['url']);
        } else {
            $this->assertArrayNotHasKey('files', $result);
        }
    }

    public function accessMatrix()
    {
        return [
            [false, false, false, 401], [false, true, false, 401],
            [true, false, false, 403], [true, true, false, 403],
            [true, false, true, 200], [true, true, true, 200],
        ];
    }

    /**
     * @dataProvider deniedImports
     */
    public function testImportChecksAccessBeforeProcessing($testpaper, $userId, $owner, $manage, $exists, $expected)
    {
        $controller = $this->importController($testpaper, $userId, $owner, $manage, $exists);
        foreach (['getRemoteImage', 'getQuestionService', 'getQuestionParseClient', 'getFileService',
            $testpaper ? 'getAssessmentService' : 'getItemService'] as $method) {
            $controller->expects($this->never())->method($method);
        }

        try {
            $this->save($controller, '<img src="https://images.example.com/sample"><span data-tex="x"></span>');
            $this->fail('Permission was required');
        } catch (QuestionBankException $e) {
            $this->assertSame($expected, (int) $e->getStatusCode());
        }
    }

    public function deniedImports()
    {
        $cases = [];
        foreach ([false, true] as $testpaper) {
            $cases[] = [$testpaper, 0, 7, true, true, 403];
            $cases[] = [$testpaper, 7, null, true, true, 403];
            $cases[] = [$testpaper, 7, 8, true, true, 403];
            $cases[] = [$testpaper, 7, 7, false, true, 403];
            $cases[] = [$testpaper, 7, 7, true, false, 404];
        }

        return $cases;
    }

    public function testTestpaperImportRetainsDestination()
    {
        $controller = $this->importController(true);
        $assessment = $this->createMock(AssessmentService::class);
        $controller->method('assembleSections')->willReturn([['items' => [['stem' => 'question']]]]);
        $controller->method('getAssessmentService')->willReturn($assessment);
        $assessment->expects($this->once())->method('importAssessment')->with([
            'name' => 'exam', 'bank_id' => 12, 'displayable' => 1,
            'sections' => [['items' => [['stem' => 'question']]]],
        ])->willReturn(['id' => 98]);
        $controller->expects($this->once())->method('generateUrl')->with('question_bank_manage_testpaper_edit',
            ['id' => 9, 'assessmentId' => 98, 'isImport' => 1])->willReturn('/edit');

        $this->assertSame(['goto' => '/edit'], json_decode($this->save($controller, 'question')->getContent(), true));
    }

    public function testQuestionImportReplacesRepeatedImagesInOrder()
    {
        $controller = $this->importController(false);
        $path = tempnam(sys_get_temp_dir(), 'question');
        $images = $this->createMock(RemoteImage::class);
        $images->expects($this->once())->method('download')->with('https://images.example.com/a')->willReturn($path);
        $controller->method('getRemoteImage')->willReturn($images);
        $files = $this->createMock(FileService::class);
        $files->expects($this->once())->method('addFiles')->with('question', [$path])->willReturn([['uri' => 'new.png']]);
        $controller->method('getFileService')->willReturn($files);
        $items = $this->createMock(ItemService::class);
        $items->expects($this->once())->method('importItems')->with([['stem' => '<img src="/files/new.png"> <img src="/files/new.png">']], 12);
        $controller->method('getItemService')->willReturn($items);
        $controller->method('generateUrl')->willReturn('/questions');
        $response = $this->save($controller, '<img src="https://images.example.com/a"> <img src="https://images.example.com/a">');
        $this->assertSame(['goto' => '/questions'], json_decode($response->getContent(), true));
        $this->assertFalse(file_exists($path));
    }

    public function testQuestionWithTransparentImageAndFormulaPersistsConvertedFilesInOrder()
    {
        $controller = $this->importController(false);
        $client = $this->createMock(SafeHttpClient::class);
        $client->expects($this->exactly(2))->method('get')
            ->withConsecutive(['https://images.example.com/diagram', true], ['https://images.example.com/formula', true])
            ->willReturnOnConsecutiveCalls($this->transparentImage('gif'), $this->transparentImage('png'));
        $controller->method('getRemoteImage')->willReturn(new RemoteImage($client));

        $pathList = [];
        $files = $this->createMock(FileService::class);
        $files->expects($this->exactly(2))->method('addFiles')->willReturnCallback(function ($group, $paths) use (&$pathList) {
            $this->assertSame('question', $group);
            $this->assertCount(1, $paths);
            $diagram = empty($pathList);
            $pathList[] = $path = $paths[0];
            $this->assertSame($diagram ? 'gif' : 'png', pathinfo($path, PATHINFO_EXTENSION));
            $image = imagecreatefromstring(file_get_contents($path));
            try {
                $this->assertSame(2, imagesx($image));
                $this->assertSame(1, imagesy($image));
                if ($diagram) {
                    $this->assertSame(imagecolortransparent($image), imagecolorat($image, 0, 0));
                    $this->assertNotSame(imagecolortransparent($image), imagecolorat($image, 1, 0));
                } else {
                    $this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 0, 0))['alpha']);
                    $this->assertSame(0, imagecolorsforindex($image, imagecolorat($image, 1, 0))['alpha']);
                }
            } finally {
                imagedestroy($image);
            }

            return [['uri' => $diagram ? 'diagram.gif' : 'formula.png']];
        });
        $controller->method('getFileService')->willReturn($files);

        $cached = [['formula' => 'y', 'img' => 'cached.png']];
        $converted = [['formula' => 'x', 'formula_hash' => md5('x'), 'img' => 'formula.png']];
        $questions = $this->createMock(QuestionService::class);
        $questions->expects($this->exactly(2))->method('findQuestionFormulaImgRecordsByFormulas')
            ->with(['x', 'y'])->willReturnOnConsecutiveCalls($cached, array_merge($converted, $cached));
        $questions->expects($this->once())->method('createQuestionFormulaImgRecords')->with($converted);
        $controller->method('getQuestionService')->willReturn($questions);
        $converter = $this->createMock(QuestionParseClient::class);
        $converter->expects($this->once())->method('convertLatex2Img')->with(['x'])->willReturn(['https://images.example.com/formula']);
        $controller->method('getQuestionParseClient')->willReturn($converter);

        $expected = '<img src="/files/diagram.gif"><span data-tex="x" data-img="/files/formula.png"></span><span data-tex="y" data-img="/files/cached.png"></span>';
        $items = $this->createMock(ItemService::class);
        $items->expects($this->once())->method('importItems')->with([['stem' => $expected]], 12);
        $controller->method('getItemService')->willReturn($items);
        $controller->method('generateUrl')->willReturn('/questions');
        $response = $this->save($controller, '<img src="https://images.example.com/diagram"><span data-tex="x"></span><span data-tex="y"></span>');
        $this->assertSame(['goto' => '/questions'], json_decode($response->getContent(), true));
        foreach ($pathList as $path) {
            $this->assertFalse(file_exists($path));
        }
    }

    private function transparentImage($format)
    {
        $image = imagecreate(2, 1);
        imagecolortransparent($image, imagecolorallocate($image, 255, 255, 255));
        imagesetpixel($image, 1, 0, imagecolorallocate($image, 0, 0, 0));
        ob_start();
        if ('gif' === $format) {
            imagegif($image);
        } else {
            imagepng($image);
        }
        imagedestroy($image);

        return ob_get_clean();
    }

    public function testGifLimitHasDedicatedMessageBeforeSavingQuestions()
    {
        $controller = $this->importController(false);
        $gif = file_get_contents(__DIR__.'/../../../../app/Resources/static-src/app/img/Jcrop.gif');
        $frame = substr($gif, strpos($gif, "!\xf9\x04"), -1);
        $large = substr($gif, 0, strpos($gif, "!\xf9\x04")).str_repeat($frame, 33).';';
        $client = $this->createMock(SafeHttpClient::class);
        $client->method('get')->willReturn($large);
        $controller->method('getRemoteImage')->willReturn(new RemoteImage($client));
        $controller->expects($this->never())->method('getFileService');
        $controller->expects($this->never())->method('getItemService');
        $this->expectException(QuestionBankException::class);
        $this->expectExceptionMessage('exception.question_bank.gif_import_error');
        $this->save($controller, '<img src="https://images.example.com/diagram.gif">');
    }

    public function testUnsupportedImageSchemeIsRejectedBeforeRegistration()
    {
        $controller = $this->importController(false);
        $controller->method('getRemoteImage')->willReturn(new RemoteImage(new SafeHttpClient()));
        $controller->expects($this->never())->method('getFileService');
        $controller->expects($this->never())->method('getItemService');
        $this->expectException(QuestionBankException::class);
        $this->save($controller, '<img src="ftp://images.example.com/asset">');
    }

    public function testFailedSecondImageCleansTemporaryFile()
    {
        $controller = $this->importController(false);
        $path = tempnam(sys_get_temp_dir(), 'question');
        $images = $this->createMock(RemoteImage::class);
        $images->method('download')->will($this->onConsecutiveCalls($path, $this->throwException(new \RuntimeException())));
        $controller->method('getRemoteImage')->willReturn($images);
        $controller->expects($this->never())->method('getFileService');
        $controller->expects($this->never())->method('getItemService');
        try {
            $this->save($controller, '<img src="https://images.example.com/a"><img src="https://images.example.com/b">');
            $this->fail('Expected failure');
        } catch (QuestionBankException $e) {
            $this->assertFalse(file_exists($path));
        }
    }

    public function testFailedFormulaDownloadRemovesOnlyNewQuestionFiles()
    {
        $controller = $this->importController(false);
        $path = tempnam(sys_get_temp_dir(), 'question');
        $images = $this->createMock(RemoteImage::class);
        $images->expects($this->exactly(2))->method('download')->will($this->onConsecutiveCalls($path, $this->throwException(new \RuntimeException())));
        $controller->method('getRemoteImage')->willReturn($images);
        $files = $this->createMock(FileService::class);
        $files->method('addFiles')->willReturn([['uri' => 'new.png']]);
        $files->expects($this->once())->method('deleteFileByUri')->with('new.png');
        $controller->method('getFileService')->willReturn($files);
        $questions = $this->createMock(QuestionService::class);
        $questions->method('findQuestionFormulaImgRecordsByFormulas')->willReturn([]);
        $questions->expects($this->never())->method('createQuestionFormulaImgRecords');
        $controller->method('getQuestionService')->willReturn($questions);
        $converter = $this->createMock(QuestionParseClient::class);
        $converter->method('convertLatex2Img')->willReturn(['https://images.example.com/formula']);
        $controller->method('getQuestionParseClient')->willReturn($converter);
        $this->expectException(QuestionBankException::class);
        $this->save($controller, '<img src="https://images.example.com/a"><span data-tex="x"></span>');
    }

    private function user($id)
    {
        $user = new CurrentUser();
        $user->id = $id;

        return $user;
    }

    private function importController($testpaper, $userId = 7, $owner = 7, $manage = true, $exists = true)
    {
        $methods = ['getCurrentUser', 'getTokenService', 'getQuestionBankService', 'getRemoteImage', 'getQuestionService',
            'getQuestionParseClient', 'getFileService', 'generateUrl', 'get'];
        $controller = $this->getMockBuilder($testpaper ? TestpaperController::class : QuestionController::class)
            ->setMethods(array_merge($methods, $testpaper ? ['getAssessmentService', 'assembleSections'] : ['getItemService']))->getMock();
        $controller->method('getCurrentUser')->willReturn($this->user($userId));
        $tokens = $this->createMock(TokenService::class);
        $tokens->expects($userId ? $this->once() : $this->never())->method('verifyToken')->with('upload.course_private_file', 'fixture')
            ->willReturn(null === $owner ? false : ['userId' => $owner, 'data' => ['questionBankId' => 9]]);
        $controller->method('getTokenService')->willReturn($tokens);
        $banks = $this->createMock(QuestionBankService::class);
        $banks->method('canManageBank')->willReturn($manage);
        $banks->method('getQuestionBank')->willReturn($exists ? ['id' => 9, 'itemBankId' => 12] : []);
        $controller->method('getQuestionBankService')->willReturn($banks);
        $controller->method('get')->willReturn(new class() {
            public function getFpath($uri)
            {
                return '/files/'.$uri;
            }
        });

        return $controller;
    }

    private function save($controller, $stem)
    {
        $paper = $controller instanceof TestpaperController;
        $body = json_encode(['fileName' => 'exam', 'items' => [['stem' => $stem]]], JSON_UNESCAPED_SLASHES);
        $request = Request::create('/'.($paper ? 'testpaper' : 'questions').'/fixture/import_save', 'POST', [], [], [], [], $body);
        $request->attributes->set('token', 'fixture');
        $request->attributes->set('_controller', [$controller, $paper ? 'saveImportTestpaperAction' : 'saveImportQuestionsAction']);

        return $this->dispatch($request);
    }

    private function dispatch(Request $request)
    {
        return (new HttpKernel(new EventDispatcher(), new ControllerResolver()))->handle($request);
    }
}
