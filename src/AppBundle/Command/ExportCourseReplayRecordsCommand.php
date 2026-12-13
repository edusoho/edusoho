<?php

namespace AppBundle\Command;

use AppBundle\Common\ArrayToolkit;
use Biz\Course\Service\CourseService;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Topxia\Service\Common\ServiceKernel;

class ExportCourseReplayRecordsCommand extends BaseCommand
{
    /**
     * @var Logger
     */
    private $logger;
    protected function configure()
    {
        $this->setName('export-course-replay-records')
            ->addArgument('course-id', InputArgument::REQUIRED, '课程 ID')
            ->addArgument('csv-file', InputArgument::REQUIRED, '导出 CSV 文件路径')
            ->setDescription('导出课程的回放记录');
    }

    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        $biz = $this->getBiz();
        $logger = new Logger('>');
        $logger->pushHandler(new StreamHandler('php://stdout', Logger::DEBUG));
        $this->logger = $logger;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $courseId = $input->getArgument('course-id');
        $csvFile = $input->getArgument('csv-file');
        $db = $this->getBiz()['db'];

        $course = $this->getCourseService()->getCourse($courseId);
        if (empty($course)) {
            $this->logger->error("课程不存在");
            return ;
        }

        $csvRows = [];
        $items = $this->getCourseService()->findCourseItems($courseId);
        foreach ($items as $item) {
            if (empty($item['tasks'])) {
                continue;
            }
            $tasks = $item['tasks'];
            foreach ($tasks as $task) {
                if (empty($task['activity'])) {
                    continue;
                }
                $activity = $task['activity'];

                $sql = "SELECT * FROM course_lesson_replay WHERE courseId = " . (int) $courseId . " AND lessonId = " . (int) $activity['id'];
                $replayRows = $db->fetchAll($sql);
                if (empty($replayRows)) {
                    $this->logger->warning("课时《{$activity['title']}》没有找到回放记录");
                }
                $replayIds = ArrayToolkit::column($replayRows, 'replayId');
                $csvRows[] = [
                    'setName' => $course['courseSetTitle'],
                    'planName' => $course['title'],
                    'lessonName' => $activity['title'],
                    'replayIds' => implode(';', $replayIds),
                ];
            }
        }

        if (file_exists($csvFile)) {
            $this->logger->error("CSV 文件已存在，拒绝写入: {$csvFile}");
            $output->writeln('<error>CSV 文件已存在，拒绝写入</error>');
            return;
        }

        $fp = fopen($csvFile, 'w');
        if ($fp === false) {
            $this->logger->error("无法打开 CSV 文件进行写入: {$csvFile}");
            $output->writeln('<error>无法打开 CSV 文件进行写入</error>');
            return;
        }

        $headers = [
            '课程名称',
            '计划名称',
            '课程名称',
            '云端回放 ID',
        ];

        fputcsv($fp, $headers);
        foreach ($csvRows as $csvRow) {
            fputcsv($fp, [
                (string) ($csvRow['setName'] ?? ''),
                (string) ($csvRow['planName'] ?? ''),
                (string) ($csvRow['lessonName'] ?? ''),
                (string) ($csvRow['replayIds'] ?? ''),
            ]);
        }
        fclose($fp);

        $output->writeln(sprintf('导出完成，共写入 %d 行', count($csvRows)));
    }

    /**
     * @return CourseService
     */
    protected function getCourseService()
    {
        return ServiceKernel::instance()->createService('Course:CourseService');
    }
}
