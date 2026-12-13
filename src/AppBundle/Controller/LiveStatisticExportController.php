<?php

namespace AppBundle\Controller;

use Biz\Classroom\ClassroomException;
use Biz\Classroom\Service\ClassroomService;
use Biz\Course\CourseException;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\MemberService;
use Biz\Course\Service\ReportService;
use Biz\Exporter\ClassroomLiveStatisticExporter;
use Biz\Exporter\ClassroomTodayLearnTimeExporter;
use Biz\Exporter\CourseLiveStatisticExporter;
use Biz\Exporter\TaskLiveStatisticMemberExporter;
use Biz\Exporter\TaskRolCallExporter;
use Biz\Task\Service\TaskService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LiveStatisticExportController extends BaseController
{
    public function classroomLiveStatisticExportAction(Request $request, $classroomId)
    {
        if (!$this->getClassroomService()->canManageClassroom($classroomId)) {
            throw ClassroomException::FORBIDDEN_MANAGE_CLASSROOM();
        }

        $exporter = new ClassroomLiveStatisticExporter($this->getBiz());
        $objWriter = $exporter->exporter([
            'classroomId' => $classroomId,
            'courseId' => $request->query->get('courseId', ''),
            'title' => $request->query->get('title', ''),
        ], 0);

        return $this->buildExportResponse($exporter, $objWriter);
    }

    public function classroomTodayLearnTimeExportAction($classroomId)
    {
        if (!$this->getClassroomService()->canManageClassroom($classroomId)) {
            throw ClassroomException::FORBIDDEN_MANAGE_CLASSROOM();
        }

        $exporter = new ClassroomTodayLearnTimeExporter($this->getBiz());
        $objWriter = $exporter->exporter(['classroomId' => $classroomId], 0);
        $response = $this->buildExportResponse($exporter, $objWriter);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    public function courseLiveStatisticExportAction(Request $request, $courseId)
    {
        if (!$this->getCourseService()->hasCourseManagerRole($courseId)) {
            throw CourseException::FORBIDDEN_MANAGE_COURSE();
        }

        $exporter = (new CourseLiveStatisticExporter($this->getBiz()));
        $objWriter = $exporter->exporter([
            'courseId' => $courseId,
            'title' => $request->query->get('title', ''),
        ], 0);

        return $this->buildExportResponse($exporter, $objWriter);
    }

    public function taskLiveStatisticExportAction(Request $request, $taskId)
    {
        $task = $this->getTaskService()->getTask($taskId);
        if (!$task || 'live' !== $task['type']) {
            throw $this->createNotFoundException();
        }
        if (!$this->getCourseService()->hasCourseManagerRole($task['courseId'])) {
            throw CourseException::FORBIDDEN_MANAGE_COURSE();
        }

        $exporter = (new TaskLiveStatisticMemberExporter($this->getBiz()));
        $objWriter = $exporter->exporter([
            'taskId' => $task['id'],
            'nameOrMobile' => $request->query->get('nameOrMobile', ''),
            'memberStatus' => $request->query->get('memberStatus', 'all'),
        ], 0);

        return $this->buildExportResponse($exporter, $objWriter);
    }

    public function rollCallExportAction(Request $request, $taskId)
    {
        $task = $this->getTaskService()->getTask($taskId);
        if (!$this->getCourseService()->hasCourseManagerRole($task['courseId'])) {
            throw CourseException::FORBIDDEN_MANAGE_COURSE();
        }

        $exporter = (new TaskRolCallExporter($this->getBiz()));
        $objWriter = $exporter->exporter([
            'taskId' => $task['id'],
            'status' => $request->query->get('status', ''),
        ], 0);

        return $this->buildExportResponse($exporter, $objWriter);
    }

    protected function buildExportResponse($exporter, $objWriter)
    {
        $response = $this->createStreamedResponse($objWriter);
        $dispositionHeader = $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $exporter->getExportFileName(),
            '-'
        );
        $response->headers->set('Content-Type', 'text/vnd.ms-excel; charset=utf-8');
        $response->headers->set('Pragma', 'public');
        $response->headers->set('Cache-Control', 'maxage=1');
        $response->headers->set('Content-Disposition', $dispositionHeader);

        return $response;
    }

    protected function createStreamedResponse(\PHPExcel_Writer_IWriter $writer, $status = 200, $headers = [])
    {
        return new StreamedResponse(
            function () use ($writer) {
                $writer->save('php://output');
            },
            $status,
            $headers
        );
    }

    /**
     * @return TaskService
     */
    protected function getTaskService()
    {
        return $this->createService('Task:TaskService');
    }

    protected function getActivityConfig($type)
    {
        $config = $this->get('extension.manager')->getActivities();

        return $config[$type];
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->createService('Course:CourseService');
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }

    /**
     * @return ReportService
     */
    protected function getReportService()
    {
        return $this->createService('Course:ReportService');
    }

    /**
     * @return MemberService
     */
    protected function getCourseMemberService()
    {
        return $this->createService('Course:MemberService');
    }
}
