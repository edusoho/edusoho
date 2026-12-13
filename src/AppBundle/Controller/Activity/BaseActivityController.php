<?php

namespace AppBundle\Controller\Activity;

use AppBundle\Common\ArrayToolkit;
use AppBundle\Common\Paginator;
use AppBundle\Controller\BaseController;
use Symfony\Component\HttpFoundation\Request;

class BaseActivityController extends BaseController
{
    public function learnDataDetailAction(Request $request, $task)
    {
        $memberStatus = $request->query->get('memberStatus', 'all');
        $rosterOnly = $request->query->has('memberStatus');
        $studentData = $this->createService('Course:StudentLearningDataService');

        $paginator = new Paginator(
            $request,
            $studentData->countTaskResults($task, $memberStatus, $rosterOnly),
            20
        );

        $taskResults = $studentData->searchTaskResults(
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

    protected function getTaskResultService()
    {
        return $this->createService('Task:TaskResultService');
    }

    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }
}
