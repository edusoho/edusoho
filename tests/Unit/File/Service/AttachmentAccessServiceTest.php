<?php

namespace Tests\Unit\File\Service;

use AppBundle\Component\File\AttachmentSessionSigner;
use AppBundle\Controller\File\AttachmentController;
use AppBundle\Extensions\DataTag\AdminVideoPreviewUseDataTag;
use Biz\BaseTestCase;
use Biz\User\CurrentUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class AttachmentAccessServiceTest extends BaseTestCase
{
    private $access;
    private $use;
    private $member;
    private $thread;
    private $course;

    public function setUp()
    {
        parent::setUp();
        $this->access = $this->createService('File:AttachmentAccessService');
        $this->course = $this->createDao('Course:CourseDao')->create(['courseSetId' => 1, 'title' => 'Course', 'status' => 'published']);
        $this->thread = $this->createDao('Course:ThreadDao')->create(['courseId' => $this->course['id'], 'source' => 'app', 'type' => 'question', 'title' => 'Test', 'courseSetId' => 1]);
        $this->member = $this->createDao('Course:CourseMemberDao')->create(['createdTime' => time(), 'courseSetId' => 1, 'userId' => 6, 'courseId' => $this->course['id'], 'role' => 'student']);
        $this->createDao('File:UploadFileDao')->create([
            'id' => 213, 'targetId' => 0, 'createdTime' => time(), 'createdUserId' => 6, 'filename' => 'test.mp4', 'type' => 'video', 'targetType' => 'attachment',
            'storage' => 'cloud', 'globalId' => 'test-media',
        ]);
        $this->use = $this->addUse('course.thread', $this->thread['id']);
        $this->login(6);
    }

    public function testUserBoundPreviewTokenIsRecheckedBeforePlayback()
    {
        $controller = $this->getMockBuilder(AttachmentController::class)
            ->setMethods(['getBiz', 'generateUrl', 'render'])->getMock();
        $controller->method('getBiz')->willReturn($this->getBiz());
        $controller->method('render')->willReturn(new Response());
        $token = '';
        $controller->method('generateUrl')->willReturnCallback(function ($route, $parameters) use (&$token) {
            $token = $parameters['token'];

            return '/stream';
        });
        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('/preview');
        $request->setSession($session);
        $preview = $controller->directVideoPreviewAction($request, 213);
        $this->assertSame(200, $preview->getStatusCode());
        $this->assertNotEmpty($token);
        $stored = AttachmentSessionSigner::verify($session, 'attachment_video', 6, $token);
        $this->assertEquals($this->use['id'], $stored['useId']);
        $this->assertFalse($stored['admin']);
        $request = Request::create('/stream', 'GET', ['token' => $token]);
        $request->setSession($session);
        $this->login(7);
        $this->assertSame(403, $controller->videoStreamAction($request, 213)->getStatusCode());
        $this->login(6);
        $this->createDao('Course:CourseMemberDao')->delete($this->member['id']);
        $this->assertSame(403, $controller->videoStreamAction($request, 213)->getStatusCode());
    }

    public function testAdminVideoButtonUsesTheDisplayedThreadOrReply()
    {
        $tag = new AdminVideoPreviewUseDataTag();
        $args = ['fileId' => 213, 'targetType' => 'course.thread', 'targetId' => $this->thread['id']];
        $this->assertNull($tag->getData($args));
        $this->login(8, ['admin_v2_cloud_attachment' => true]);
        $other = $this->createDao('Course:ThreadDao')->create(['courseId' => $this->course['id'], 'source' => 'app', 'type' => 'question', 'title' => 'Other', 'courseSetId' => 1]);
        $use = $this->addUse('course.thread', $other['id']);
        $this->assertEquals($this->use['id'], $tag->getData($args));
        $this->assertNull($tag->getData(['targetId' => 0] + $args));
        $args['targetId'] = $other['id'];
        $this->assertEquals($use['id'], $tag->getData($args));
        $post = $this->createDao('Course:ThreadPostDao')->create(['content' => 'Reply', 'createdTime' => time(), 'threadId' => $other['id'], 'courseId' => $this->course['id'], 'source' => 'app']);
        $reply = $this->addUse('course.thread.post', $post['id']);
        $args = ['fileId' => 213, 'targetType' => 'course.thread.post', 'targetId' => $post['id']];
        $this->assertEquals($reply['id'], $tag->getData($args));
        $this->createDao('Course:ThreadDao')->update($other['id'], ['type' => 'discussion']);
        $this->assertNull($tag->getData($args));
    }

    public function testBankVideoRequiresManagementOfThatBank()
    {
        $this->createDao('QuestionBank:QuestionBankDao')->create(['itemBankId' => 123, 'name' => 'Bank']);
        $use = $this->addUse('itemBank', 123);
        $missing = $this->addUse('itemBank', 124);
        $this->assertNull($this->access->getVideoForPreview(213, $use['id']));
        $this->login(7, ['admin_v2_question_bank' => true]);
        $this->assertNotEmpty($this->access->getVideoForPreview(213, $use['id']));
        $this->assertNull($this->access->getVideoForPreview(213, $missing['id']));
    }

    public function testStudentAndTeacherCanViewOnlyTheirCourse()
    {
        $this->assertEquals($this->use['id'], $this->access->getVideoForPreview(213)['id']);
        $this->assertNull($this->access->getVideoForPreview(214, $this->use['id']));
        $this->assertNull($this->access->getVideoForPreview(213, 0));
        $this->login(7);
        $this->assertNull($this->access->getVideoForPreview(213, $this->use['id']));
        $this->createDao('Course:CourseMemberDao')->create(['createdTime' => time(), 'courseSetId' => 1, 'userId' => 7, 'courseId' => $this->course['id'], 'role' => 'teacher']);
        $this->assertNotEmpty($this->access->getVideoForPreview(213, $this->use['id']));
        $this->login(0);
        $this->assertNull($this->access->getVideoForPreview(213));
    }

    public function testPostBelongsToOriginalThreadAndLegacyReferencesMustBeUnique()
    {
        $posts = $this->createDao('Course:ThreadPostDao');
        $post = $posts->create(['content' => 'Reply', 'createdTime' => time(), 'threadId' => $this->thread['id'], 'courseId' => $this->course['id'], 'source' => 'app']);
        $reply = $this->addUse('course.thread.post', $post['id']);
        $this->assertNull($this->access->getVideoForPreview(213));
        $this->assertEquals($reply['id'], $this->access->getVideoForPreview(213, $reply['id'])['id']);
        $posts->update($post['id'], ['courseId' => $this->course['id'] + 1]);
        $this->assertNull($this->access->getVideoForPreview(213, $reply['id']));
        $this->assertNotEmpty($this->access->getVideoForPreview(213, $this->use['id']));
        $this->createDao('Course:ThreadDao')->delete($this->thread['id']);
        $this->assertNull($this->access->getVideoForPreview(213, $this->use['id']));
    }

    public function testExpiredOrLockedMemberCannotPreview()
    {
        $dao = $this->createDao('Course:CourseMemberDao');
        $dao->update($this->member['id'], ['deadline' => time() - 60]);
        $this->assertNull($this->access->getVideoForPreview(213));
        $dao->update($this->member['id'], ['deadline' => 0, 'locked' => 1]);
        $this->assertNull($this->access->getVideoForPreview(213));
    }

    public function testManagementPermissionsDistinguishCloudFilesAndAttachments()
    {
        $this->login(8, ['admin_v2_cloud_file' => true]);
        $this->assertNull($this->access->getVideoForPreview(213, null, true));
        $this->login(8, ['admin_v2_cloud_attachment' => true]);
        $this->assertNotEmpty($this->access->getVideoForPreview(213, null, true));
        $this->assertNull($this->access->getVideoForPreview(213));
        $this->createDao('File:UploadFileDao')->update(213, ['targetType' => 'course']);
        $this->assertNull($this->access->getVideoForPreview(213, null, true));
        $this->login(8, ['admin_v2_cloud_file' => true]);
        $this->assertNotEmpty($this->access->getVideoForPreview(213, null, true));
    }

    public function testNonVideoUnsupportedAndUnboundFilesAreRejected()
    {
        $other = $this->addUse('unavailable', 1);
        $this->assertNull($this->access->getVideoForPreview(213, $other['id']));
        $this->createDao('File:UploadFileDao')->update(213, ['type' => 'audio']);
        $this->assertNull($this->access->getVideoForPreview(213, $this->use['id']));
        $this->createDao('File:FileUsedDao')->delete($this->use['id']);
        $this->assertNull($this->access->getVideoForPreview(213, $this->use['id']));
    }

    public function testDownloadUsesOnlyRequestedReferenceAndChecksPublicationAndMembership()
    {
        $courseUse = $this->addUse('course', $this->course['id']);
        $wrong = $this->addUse('course', $this->course['id'] + 1);
        $unsupported = $this->addUse('other', 1);
        $this->assertEquals(213, $this->download($courseUse)['fileId']);
        $this->assertNotEmpty($this->download($this->use));
        $this->assertNull($this->download($wrong));
        $this->assertNull($this->download($unsupported));
        $this->assertNull($this->access->getAttachmentForDownload(0));

        $this->createDao('Course:CourseDao')->update($this->course['id'], ['status' => 'closed']);
        $this->assertNull($this->download($courseUse));
        $this->createDao('Course:CourseDao')->update($this->course['id'], ['status' => 'published']);
        $this->createDao('Course:CourseMemberDao')->update($this->member['id'], ['locked' => 1]);
        $this->assertNull($this->download($courseUse));
        $this->login(7);
        $this->assertNull($this->download($this->use));
        $this->login(0);
        $this->assertNull($this->download($courseUse));
    }

    public function testFileAndDiscussionChangesRevokeDownload()
    {
        $posts = $this->createDao('Course:ThreadPostDao');
        $post = $posts->create(['threadId' => $this->thread['id'], 'courseId' => $this->course['id'], 'createdTime' => time(), 'content' => 'reply']);
        $reply = $this->addUse('course.thread.post', $post['id']);
        $this->assertNotEmpty($this->download($reply));
        $posts->update($post['id'], ['auditStatus' => 'illegal']);
        $this->assertNull($this->download($reply));
        $this->createDao('File:UploadFileDao')->update(213, ['storage' => 'local', 'globalId' => '']);
        $this->assertNotEmpty($this->download($this->use));
        $this->createDao('File:UploadFileDao')->update(213, ['status' => 'uploading']);
        $this->assertNull($this->download($this->use));
        $this->createDao('File:UploadFileDao')->delete(213);
        $this->assertNull($this->download($this->use));
    }

    public function testAuthorizedPreviewAloneDoesNotPermitDownload()
    {
        $this->login(8, ['admin_v2_cloud_attachment' => true]);
        $this->assertNotEmpty($this->access->getVideoForPreview(213, $this->use['id'], true));
        $this->assertNull($this->download($this->use));
    }

    public function testDownloadCourseMaterialMatchesCourseFileAndSource()
    {
        $materials = $this->createDao('Course:CourseMaterialDao');
        $material = $materials->create(['title' => 'material', 'fileId' => 213, 'courseId' => $this->course['id'], 'lessonId' => 2]);
        $use = $this->addUse('courseMaterial', $material['id']);
        $this->assertEquals($this->course['id'], $this->download($use)['courseId']);
        $this->login(7);
        $this->assertNull($this->download($use));
        $this->login(6);
        $materials->update($material['id'], ['source' => 'courseactivity']);
        $this->assertNull($this->download($use));
        $materials->update($material['id'], ['source' => 'coursematerial', 'fileId' => 215]);
        $this->assertNull($this->download($use));
    }

    public function testOnlyPublishedArticlesHaveDownloads()
    {
        $articles = $this->createDao('Article:ArticleDao');
        $article = $articles->create(['title' => 'news', 'status' => 'published', 'publishedTime' => time()]);
        $use = $this->addUse('article', $article['id']);
        $this->assertNotEmpty($this->download($use));
        $articles->update($article['id'], ['publishedTime' => time() + 3600]);
        $this->assertNull($this->download($use));
        $articles->update($article['id'], ['status' => 'unpublished', 'publishedTime' => 0]);
        $this->assertNull($this->download($use));
    }

    public function testGroupThreadAndReplyRequireOpenGroupAndMembership()
    {
        $group = $this->createDao('Group:GroupDao')->create(['ownerId' => 21, 'title' => 'Group', 'createdTime' => time()]);
        $thread = $this->createDao('Group:ThreadDao')->create(['groupId' => $group['id'], 'userId' => 21, 'title' => 'Test', 'createdTime' => time()]);
        $post = $this->createDao('Group:ThreadPostDao')->create(['threadId' => $thread['id'], 'content' => 'post', 'userId' => 21, 'createdTime' => time()]);
        $groupUse = $this->addUse('group', $group['id']);
        $threadUse = $this->addUse('group.thread', $thread['id']);
        $postUse = $this->addUse('group.thread.post', $post['id']);
        $this->assertNull($this->access->getFileForPreview($threadUse['id']));
        $this->assertNull($this->access->getFileForPreview($postUse['id']));
        $this->login(21);
        $this->assertNotEmpty($this->access->getFileForPreview($threadUse['id']));
        $this->login(6);
        $this->assertNull($this->download($groupUse));
        $this->assertNull($this->download($postUse));
        $this->createDao('Group:MemberDao')->create(['groupId' => $group['id'], 'userId' => 6]);
        $this->assertNotEmpty($this->download($groupUse));
        $this->assertNotEmpty($this->download($threadUse));
        $this->assertNotEmpty($this->download($postUse));
        $this->assertNotEmpty($this->access->getFileForPreview($postUse['id']));
        $this->createDao('Group:GroupDao')->update($group['id'], ['status' => 'close']);
        $this->assertNull($this->download($postUse));
    }

    public function testClassroomDownloadRequiresAnActiveClassroomMember()
    {
        $classroom = $this->createDao('Classroom:ClassroomDao')->create(['title' => 'Classroom', 'status' => 'published']);
        $thread = $this->createDao('Thread:ThreadDao')->create(['title' => 'Test', 'targetType' => 'classroom', 'targetId' => $classroom['id']]);
        $post = $this->createDao('Thread:ThreadPostDao')->create(['threadId' => $thread['id'], 'targetId' => $classroom['id'], 'content' => 'reply']);
        $use = $this->addUse('classroom.thread', $thread['id']);
        $reply = $this->addUse('classroom.thread.post', $post['id']);
        $this->assertNull($this->download($use));
        $members = $this->createDao('Classroom:ClassroomMemberDao');
        $member = $members->create(['classroomId' => $classroom['id'], 'userId' => 6, 'role' => ['student']]);
        $this->assertNotEmpty($this->download($use));
        $this->assertNotEmpty($this->download($reply));
        $members->update($member['id'], ['deadline' => time() - 60]);
        $this->assertNull($this->download($reply));
    }

    /**
     * @dataProvider classroomThreadTypes
     */
    public function testAuditorDownloadFollowsDiscussionRights($type, $canDownload)
    {
        $classrooms = $this->createDao('Classroom:ClassroomDao');
        $classroom = $classrooms->create(['title' => 'Classroom', 'status' => 'published']);
        $threads = $this->createDao('Thread:ThreadDao');
        $thread = $threads->create(['title' => 'Test', 'type' => $type, 'targetType' => 'classroom', 'targetId' => $classroom['id'], 'userId' => 6]);
        $post = $this->createDao('Thread:ThreadPostDao')->create([
            'threadId' => $thread['id'], 'targetType' => 'classroom', 'targetId' => $classroom['id'], 'content' => 'reply', 'userId' => 7,
        ]);
        $use = $this->addUse('classroom.thread', $thread['id']);
        $reply = $this->addUse('classroom.thread.post', $post['id']);
        $members = $this->createDao('Classroom:ClassroomMemberDao');
        $member = $members->create(['classroomId' => $classroom['id'], 'userId' => 6, 'role' => ['auditor']]);
        $this->assertSame($canDownload, (bool) $this->download($use));
        $this->assertSame($canDownload, (bool) $this->download($reply));

        $members->update($member['id'], ['locked' => 1]);
        $this->assertNull($this->download($use));
        $members->update($member['id'], ['locked' => 0, 'deadline' => time() - 60]);
        $this->assertNull($this->download($reply));
        $members->update($member['id'], ['deadline' => 0]);
        $threads->update($thread['id'], ['status' => 'closed']);
        $this->assertNull($this->download($reply));
        $threads->update($thread['id'], ['status' => 'open']);
        $classrooms->update($classroom['id'], ['status' => 'closed']);
        $this->assertNull($this->download($use));
    }

    public function classroomThreadTypes()
    {
        return [['discussion', true], ['question', true], ['event', false]];
    }

    public function testQuestionAndItemBankUseTheirOwnIdDomains()
    {
        $bank = $this->createDao('QuestionBank:QuestionBankDao')->create(['itemBankId' => 555, 'name' => 'Test Bank']);
        $db = $this->getBiz()['db'];
        $db->insert('question', ['bankId' => $bank['id']]);
        $question = $this->addUse('question', $db->lastInsertId());
        $itemBank = $this->addUse('itemBank', 555);
        $this->assertNull($this->download($question));
        $this->assertNull($this->download($itemBank));
        $this->login(7, ['admin_v2_question_bank' => true]);
        $this->assertNotEmpty($this->download($question));
        $this->assertNotEmpty($this->download($itemBank));
        $this->assertNull($this->download($this->addUse('itemBank', 556)));
    }

    public function testLegacyAnswerOwnershipAndAnalysisPublication()
    {
        $db = $this->getBiz()['db'];
        $db->insert('question', ['type' => 'essay']);
        $questionId = $db->lastInsertId();
        $db->insert('testpaper_result_v8', ['courseId' => $this->course['id'], 'userId' => 6, 'testId' => 333, 'status' => 'doing']);
        $resultId = $db->lastInsertId();
        $db->insert('testpaper_item_result_v8', ['questionId' => $questionId, 'testId' => 333, 'resultId' => $resultId, 'userId' => 6]);
        $answer = $this->addUse('question.answer', $db->lastInsertId());
        $stem = $this->addUse('question.stem', $questionId);
        $analysis = $this->addUse('question.analysis', $questionId);
        $this->assertNotEmpty($this->download($stem));
        $this->assertNotEmpty($this->download($answer));
        $this->assertNull($this->download($analysis));
        $db->update('testpaper_result_v8', ['status' => 'finished'], ['id' => $resultId]);
        $this->assertNotEmpty($this->download($analysis));
        $this->createService('System:SettingService')->set('questions', ['testpaper_answers_show_mode' => 'reviewed']);
        $db->insert('testpaper_result_v8', ['courseId' => $this->course['id'], 'userId' => 7, 'testId' => 333, 'status' => 'reviewing']);
        $this->assertNull($this->download($analysis));
        $db->update('testpaper_result_v8', ['status' => 'finished'], ['testId' => 333, 'userId' => 7]);
        $this->assertNotEmpty($this->download($analysis));
        $this->createService('System:SettingService')->set('questions', ['testpaper_answers_show_mode' => 'hide']);
        $this->assertNull($this->download($analysis));
        $this->login(7);
        $this->createDao('Course:CourseMemberDao')->create(['courseId' => $this->course['id'], 'userId' => 7, 'role' => 'student', 'courseSetId' => 1, 'createdTime' => time()]);
        $this->assertNull($this->download($answer));
        $this->assertNull($this->download($stem));
        $this->login(8);
        $this->createDao('Course:CourseMemberDao')->create(['courseId' => $this->course['id'], 'userId' => 8, 'role' => 'teacher', 'courseSetId' => 1, 'createdTime' => time()]);
        $this->assertNotEmpty($this->download($answer));
    }

    public function testLegacyPreviewRechecksMembershipAndStorage()
    {
        $id = $this->use['id'];
        $this->assertSame('test-media', $this->access->getFileForPreview($id)['globalId']);
        $this->assertEquals(213, $this->access->getFileForDisplay('test-media')['id']);
        $this->login(7);
        $this->assertNull($this->access->getFileForPreview($id));
        $this->assertNull($this->access->getFileForDisplay('test-media'));
        $this->login(6);
        $this->addUse('course', $this->course['id']);
        $this->assertNull($this->access->getFileForDisplay('test-media'));
        $this->assertNotEmpty($this->access->getFileForPreview($id));
        $this->createDao('File:UploadFileDao')->update(213, ['storage' => 'local']);
        $this->assertNull($this->access->getFileForPreview($id));
    }

    public function testOnlyUploaderCanDisplayUnboundAttachment()
    {
        $this->createDao('File:FileUsedDao')->delete($this->use['id']);
        $this->assertNotEmpty($this->access->getFileForDisplay('test-media'));
        $this->login(7);
        $this->assertNull($this->access->getFileForDisplay('test-media'));
    }

    private function download(array $use)
    {
        return $this->access->getAttachmentForDownload($use['id']);
    }

    private function login($id, array $permissions = [])
    {
        $user = new CurrentUser();
        $user->fromArray(['id' => $id, 'roles' => ['ROLE_USER'], 'nickname' => 'member', 'currentIp' => '127.0.0.1']);
        $user->setPermissions($permissions);
        $this->getServiceKernel()->setCurrentUser($user);
    }

    private function addUse($type, $id)
    {
        return $this->createDao('File:FileUsedDao')->create(['fileId' => 213, 'targetType' => $type, 'targetId' => $id, 'type' => 'attachment']);
    }
}
