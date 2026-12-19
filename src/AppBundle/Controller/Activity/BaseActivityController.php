<?php

namespace AppBundle\Controller\Activity;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Common\Paginator;
use AppBundle\Component\File\CourseAttachmentPreview;
use AppBundle\Controller\BaseController;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\StudentLearningDataService;
use Symfony\Component\HttpFoundation\Request;

class BaseActivityController extends BaseController
{
    public function learnDataDetailAction(Request $request, $task)
    {
        $memberStatus = $request->query->get('memberStatus', 'all');
        $rosterOnly = $request->query->has('memberStatus');

        $paginator = new Paginator(
            $request,
            $this->getStudentLearningDataService()->countTaskResults($task, $memberStatus, $rosterOnly),
            20
        );

        $taskResults = $this->getStudentLearningDataService()->searchTaskResults(
            $task,
            $memberStatus,
            $paginator->getOffsetCount(),
            $paginator->getPerPageCount(),
            $rosterOnly
        );

        $userIds = ArrayToolkit::column($taskResults, 'userId');
        $users = $this->getUserService()->findUsersByIds($userIds);

        return $this->render('activity/other-learn-data-detail-modal.html.twig', [
            'task' => $task,
            'taskResults' => $taskResults,
            'memberStatus' => $memberStatus,
            'users' => $users,
            'paginator' => $paginator,
        ]);
    }

    protected function getPreviewAttachmentTokens(array $activity, array $assessment)
    {
        $request = $this->get('request_stack')->getCurrentRequest();
        if (empty($assessment['sections']) || !$request || !$request->hasSession()) {
            return [];
        }
        if (!$this->getCurrentUser()->isLogin() || !$this->getCourseService()->hasCourseManagerRole($activity['fromCourseId'])) {
            return [];
        }

        return CourseAttachmentPreview::issue($request->getSession(), $this->getCurrentUser()->getId(), $activity, $assessment);
    }

    protected function getTaskResultService()
    {
        return $this->createService('Task:TaskResultService');
    }

    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }

    /**
     * @return StudentLearningDataService
     */
    protected function getStudentLearningDataService()
    {
        return $this->createService('Course:StudentLearningDataService');
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->createService('Course:CourseService');
    }
}
