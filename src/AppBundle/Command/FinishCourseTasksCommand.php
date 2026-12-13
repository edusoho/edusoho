<?php

namespace AppBundle\Command;

use AppBundle\Common\ArrayToolkit;
use Biz\Course\Service\CourseService;
use Biz\Course\Service\MemberService;
use Biz\Task\Service\TaskResultService;
use Biz\Task\Service\TaskService;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class FinishCourseTasksCommand extends BaseCommand
{
    protected function configure()
    {
        $this
            ->setName('course:finish-members-tasks')
            ->setDescription('将指定课程内所有学员的任务标记为已完成')
            ->addArgument('courseId', InputArgument::REQUIRED, '课程ID')
            ->addOption('real', null, InputOption::VALUE_NONE, '确认执行实际写入');
    }
    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $courseId = (int) $input->getArgument('courseId');
        $isReal = (bool) $input->getOption('real');

        if ($courseId <= 0) {
            $output->writeln('<error>课程ID不能为空或小于等于0。</error>');

            return 1;
        }

        $course = $this->getCourseService()->getCourse($courseId);
        if (empty($course)) {
            $output->writeln(sprintf('<error>未找到ID为 %d 的课程。</error>', $courseId));

            return 1;
        }

        $tasks = $this->getTaskService()->findTasksByCourseId($courseId);
        $tasks = array_filter($tasks, function ($task) {
            return 'published' === ($task['status'] ?? null);
        });

        if (empty($tasks)) {
            $output->writeln(sprintf('<comment>课程（ID: %d）暂未发布任何任务，无需处理。</comment>', $courseId));

            return 0;
        }

        $taskMap = ArrayToolkit::index($tasks, 'id');
        $taskIds = array_keys($taskMap);

        $members = $this->getMemberService()->searchMembers(
            ['courseId' => $courseId, 'role' => 'student'],
            [],
            0,
            PHP_INT_MAX,
            ['id', 'userId', 'lastLearnTime']
        );

        if (empty($members)) {
            $output->writeln(sprintf('<comment>课程（ID: %d）没有任何学生成员，无需处理。</comment>', $courseId));

            return 0;
        }

        $members = ArrayToolkit::index($members, 'userId');

        $statistics = [
            'created' => 0,
            'updated' => 0,
            'members' => count($members),
        ];

        $now = time();

        foreach ($members as $member) {
            $userId = $member['userId'];
            $results = $this->getTaskResultService()->searchTaskResults(
                ['courseId' => $courseId, 'userId' => $userId],
                [],
                0,
                PHP_INT_MAX
            );
            $resultMap = ArrayToolkit::index($results, 'courseTaskId');

            $missingTaskIds = array_diff($taskIds, array_keys($resultMap));
            if (!empty($missingTaskIds)) {
                $statistics['created'] += count($missingTaskIds);
            }

            if ($isReal && !empty($missingTaskIds)) {
                foreach ($missingTaskIds as $taskId) {
                    $created = $this->getTaskResultService()->createTaskResult([
                        'activityId' => $taskMap[$taskId]['activityId'],
                        'courseId' => $courseId,
                        'courseTaskId' => $taskId,
                        'userId' => $userId,
                    ]);
                    $resultMap[$taskId] = $created;
                }
            }

            foreach ($resultMap as $taskId => $result) {
                $needUpdate = 'finish' !== ($result['status'] ?? '') || empty($result['finishedTime']);
                if (!$needUpdate) {
                    continue;
                }

                ++$statistics['updated'];

                if ($isReal) {
                    $this->getTaskResultService()->updateTaskResult($result['id'], [
                        'status' => 'finish',
                        'finishedTime' => $now,
                        'updatedTime' => $now,
                    ]);
                }
            }
        }

        if ($isReal) {
            $this->getMemberService()->refreshCourseMembersFinishData($courseId);

            $output->writeln(sprintf(
                '<info>已更新课程(ID: %d) 学员任务：新增 %d 条任务记录，更新 %d 条任务结果。</info>',
                $courseId,
                $statistics['created'],
                $statistics['updated']
            ));
            $output->writeln('<info>课程成员完成数据已刷新。</info>');
        } else {
            $output->writeln(sprintf(
                '<comment>预览：课程(ID: %d) 将新增 %d 条任务记录，更新 %d 条任务结果，涉及 %d 位学员。</comment>',
                $courseId,
                $statistics['created'],
                $statistics['updated'],
                $statistics['members']
            ));
            $output->writeln('<comment>添加 --real 选项即可执行实际写入。</comment>');
        }

        return 0;
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return $this->createService('Course:CourseService');
    }

    /**
     * @return TaskService
     */
    protected function getTaskService()
    {
        return $this->createService('Task:TaskService');
    }

    /**
     * @return TaskResultService
     */
    protected function getTaskResultService()
    {
        return $this->createService('Task:TaskResultService');
    }

    /**
     * @return MemberService
     */
    protected function getMemberService()
    {
        return $this->createService('Course:MemberService');
    }
}


