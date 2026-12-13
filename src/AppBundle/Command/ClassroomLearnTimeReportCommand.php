<?php

namespace AppBundle\Command;

use Biz\Classroom\Service\ClassroomService;
use Biz\Task\Service\TaskResultService;
use Biz\Task\Service\TaskService;
use Biz\User\Service\UserService;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ClassroomLearnTimeReportCommand extends BaseCommand
{
    const BATCH_SIZE = 500;

    protected function configure()
    {
        $this
            ->setName('classroom:learn-time-report')
            ->setDescription('导出班级内学员音视频学习时长报告（Excel，每课程一个工作表）')
            ->addArgument('classroomId', InputArgument::REQUIRED, '班级ID')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Excel输出路径', 'classroom_learn_time_report.xls')
            ->addOption('completed-only', null, InputOption::VALUE_NONE, '仅导出已完成课程的学员');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $classroomId = (int) $input->getArgument('classroomId');
        $excelPath = $input->getOption('output');
        $completedOnly = (bool) $input->getOption('completed-only');

        if ($classroomId <= 0) {
            $output->writeln('<error>班级ID不能为空或小于等于0。</error>');

            return 1;
        }

        $classroom = $this->getClassroomService()->getClassroom($classroomId);
        if (empty($classroom)) {
            $output->writeln(sprintf('<error>未找到ID为 %d 的班级。</error>', $classroomId));

            return 1;
        }

        $output->writeln(sprintf('<info>正在处理班级: %s (ID: %d)</info>', $classroom['title'], $classroomId));

        $courses = $this->getClassroomService()->findActiveCoursesByClassroomId($classroomId);
        if (empty($courses)) {
            $output->writeln('<error>该班级下没有任何启用的课程。</error>');

            return 1;
        }

        $output->writeln(sprintf('<info>班级内共有 %d 门课程，%s</info>', count($courses), $completedOnly ? '仅导出已完成学员' : '导出全部学员'));

        // 创建PHPExcel对象
        $objPHPExcel = new \PHPExcel();
        // 删除默认的Sheet
        $objPHPExcel->removeSheetByIndex(0);

        $sheetIndex = 0;

        foreach ($courses as $course) {
            $courseId = $course['id'];
            $courseTitle = $course['title'] ?? "课程{$courseId}";

            $output->writeln(sprintf('<info>处理课程: %s (ID: %d)</info>', $courseTitle, $courseId));

            // 获取该课程下的音视频任务
            $tasks = $this->getTaskService()->findTasksByCourseId($courseId);
            $mediaTasks = array_filter($tasks, function ($task) {
                return in_array($task['type'], ['video', 'audio'])
                    && $task['status'] === 'published';
            });
            $mediaTasks = array_values($mediaTasks);

            if (empty($mediaTasks)) {
                $output->writeln(sprintf('<comment>  课程 %s 无音视频任务，跳过。</comment>', $courseTitle));
                continue;
            }

            $output->writeln(sprintf('<comment>  共 %d 个音视频任务</comment>', count($mediaTasks)));

            // 获取该课程的学员总数
            $memberConditions = ['courseId' => $courseId, 'role' => 'student'];
            if ($completedOnly) {
                $memberConditions['isLearned'] = 1;
            }
            $totalMembers = $this->getCourseMemberService()->countMembers($memberConditions);

            if ($totalMembers <= 0) {
                $output->writeln(sprintf('<comment>  课程 %s 无%s学员，跳过。</comment>', $courseTitle, $completedOnly ? '已完成' : ''));
                continue;
            }

            $output->writeln(sprintf('<comment>  共 %d 位学员</comment>', $totalMembers));

            // 创建工作表
            $sheet = new \PHPExcel_Worksheet($objPHPExcel, mb_substr($courseTitle, 0, 31));
            $objPHPExcel->addSheet($sheet);
            $objPHPExcel->setActiveSheetIndex($sheetIndex);

            // 写入表头
            $header = $this->buildHeader($mediaTasks);
            $col = 0;
            foreach ($header as $headerCell) {
                $sheet->setCellValueByColumnAndRow($col, 1, $headerCell);
                ++$col;
            }

            // 设置表头样式
            $lastCol = \PHPExcel_Cell::stringFromColumnIndex(count($header) - 1);
            $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);

            // 分批处理学员
            $processedCount = 0;
            $batchIndex = 0;
            $rowNum = 2;

            while ($processedCount < $totalMembers) {
                $batchIndex++;
                $members = $this->getCourseMemberService()->searchMembers(
                    $memberConditions,
                    [],
                    $processedCount,
                    self::BATCH_SIZE,
                    ['userId', 'startLearnTime', 'finishedTime']
                );

                if (empty($members)) {
                    break;
                }

                $userIds = array_column($members, 'userId');
                $users = $this->getUserService()->findUsersByIds($userIds);
                $profiles = $this->getUserService()->findUserProfilesByIds($userIds);

                $output->writeln(sprintf(
                    '<comment>  批次 %d: 第 %d - %d 位学员</comment>',
                    $batchIndex,
                    $processedCount + 1,
                    $processedCount + count($members)
                ));

                foreach ($members as $member) {
                    $userId = $member['userId'];
                    $user = $users[$userId] ?? [];
                    $profile = $profiles[$userId] ?? [];

                    // 用户信息
                    $row = [
                        $userId,
                        $user['nickname'] ?? '',
                        $profile['truename'] ?? '',
                        $user['verifiedMobile'] ?? '',
                        $profile['company'] ?? '',
                    ];

                    // 获取该学员在该课程所有任务的学习结果
                    $taskResults = $this->getTaskResultService()->searchTaskResults(
                        ['courseId' => $courseId, 'userId' => $userId],
                        [],
                        0,
                        PHP_INT_MAX
                    );
                    $taskResultMap = [];
                    foreach ($taskResults as $tr) {
                        $taskResultMap[$tr['courseTaskId']] = $tr;
                    }

                    $totalRequiredSeconds = 0;
                    $totalLearnedSeconds = 0;

                    // 每个任务的详细数据
                    $taskRows = [];
                    foreach ($mediaTasks as $task) {
                        $taskLength = (int) ($task['length'] ?? 0);
                        $totalRequiredSeconds += $taskLength;

                        $tr = $taskResultMap[$task['id']] ?? null;
                        $watchTime = (int) ($tr['watchTime'] ?? 0);
                        $totalLearnedSeconds += $watchTime;

                        $taskRows[] = $taskLength;
                        $taskRows[] = $watchTime;
                        $taskRows[] = !empty($tr['createdTime']) ? date('Y-m-d H:i', $tr['createdTime']) : '';
                        $taskRows[] = !empty($tr['finishedTime']) ? date('Y-m-d H:i', $tr['finishedTime']) : '';
                    }

                    // 总学习时长, 应学总时长
                    $row[] = round($totalLearnedSeconds / 60, 2);
                    $row[] = round($totalRequiredSeconds / 60, 2);

                    // 课程开始时间, 课程完成时间
                    $row[] = !empty($member['startLearnTime']) ? date('Y-m-d H:i', $member['startLearnTime']) : '';
                    $row[] = !empty($member['finishedTime']) ? date('Y-m-d H:i', $member['finishedTime']) : '';

                    // 合并任务数据
                    $row = array_merge($row, $taskRows);

                    // 写入Excel行
                    $col = 0;
                    foreach ($row as $cellValue) {
                        $sheet->setCellValueByColumnAndRow($col, $rowNum, $cellValue);
                        ++$col;
                    }
                    ++$rowNum;
                }

                $processedCount += count($members);
                unset($members, $users, $profiles, $taskResults);
            }

            // 自动列宽
            $colCount = count($header);
            for ($i = 0; $i < $colCount; ++$i) {
                $colLetter = \PHPExcel_Cell::stringFromColumnIndex($i);
                $sheet->getColumnDimension($colLetter)->setWidth(18);
            }
            // 用户名列宽小一些
            $sheet->getColumnDimension('A')->setWidth(10);

            $output->writeln(sprintf('<comment>  课程 %s 完成，共 %d 行数据</comment>', $courseTitle, $processedCount));

            ++$sheetIndex;
        }

        if ($sheetIndex === 0) {
            $output->writeln('<error>没有任何课程包含音视频任务或学员数据。</error>');

            return 1;
        }

        // 保存Excel文件
        $objWriter = new \PHPExcel_Writer_Excel5($objPHPExcel);
        $objWriter->save($excelPath);

        $output->writeln(sprintf('<info>报告已导出到: %s</info>', $excelPath));
        $output->writeln(sprintf('<info>共 %d 个工作表。</info>', $sheetIndex));

        return 0;
    }

    /**
     * 构建表头.
     */
    protected function buildHeader(array $mediaTasks)
    {
        $header = [
            '用户ID',
            '用户名',
            '真实姓名',
            '手机号',
            '公司名称',
            '已学总时长(分钟)',
            '应学总时长(分钟)',
            '课程开始时间',
            '课程完成时间',
        ];

        foreach ($mediaTasks as $task) {
            $title = $task['title'];
            $header[] = "{$title}(应学/秒)";
            $header[] = "{$title}(已学/秒)";
            $header[] = "{$title}(开始时间)";
            $header[] = "{$title}(完成时间)";
        }

        return $header;
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }

    /**
     * @return \Biz\Course\Service\MemberService
     */
    protected function getCourseMemberService()
    {
        return $this->createService('Course:MemberService');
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
     * @return UserService
     */
    protected function getUserService()
    {
        return $this->createService('User:UserService');
    }
}
