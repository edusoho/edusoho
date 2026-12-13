<?php

namespace AppBundle\Command;

use AppBundle\Common\ArrayToolkit;
use Biz\Classroom\Service\ClassroomService;
use Biz\Exporter\ClassroomTodayLearnTimeExporter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ExportClassroomTodayLearnTimeCommand extends BaseCommand
{
    protected function configure()
    {
        $this
            ->setName('classroom:export-today-learn-time')
            ->setDescription('刷新今日学习统计并导出班级学员的实时累加学习时长')
            ->addArgument('classroomId', InputArgument::REQUIRED, '班级ID')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Excel输出路径')
            ->addOption('force', 'f', InputOption::VALUE_NONE, '覆盖已存在的导出文件');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();

        $classroomId = (int) $input->getArgument('classroomId');
        if ($classroomId <= 0) {
            $output->writeln('<error>班级ID必须为正整数。</error>');

            return 1;
        }

        $classroom = $this->getClassroomService()->getClassroom($classroomId);
        if (empty($classroom)) {
            $output->writeln(sprintf('<error>未找到ID为 %d 的班级。</error>', $classroomId));

            return 1;
        }

        $filePath = $this->resolveOutputPath($input->getOption('output'), $classroomId);
        if (file_exists($filePath) && !$input->getOption('force')) {
            $output->writeln(sprintf('<error>文件已存在：%s；如需覆盖请添加 --force。</error>', $filePath));

            return 1;
        }

        $directory = dirname($filePath);
        if (!is_dir($directory) || !is_writable($directory)) {
            $output->writeln(sprintf('<error>输出目录不存在或不可写：%s</error>', $directory));

            return 1;
        }

        $today = strtotime(date('Y-m-d'));
        $output->writeln(sprintf('<info>正在刷新 %s 的学习时长统计……</info>', date('Y-m-d', $today)));
        $exporter = $this->createExporter();
        $exporter->setProgressCallback(function ($processedCount, $memberCount) use ($output) {
            $output->writeln(sprintf('<comment>已处理 %d/%d 名学员。</comment>', $processedCount, $memberCount));
        });
        $writer = $exporter->exporter(['classroomId' => $classroomId], 0);
        $writer->save($filePath);

        $output->writeln(sprintf('<info>导出完成：%s（%d 名正式学员，数据截至 %s）</info>', $filePath, $exporter->getProcessedCount(), date('Y-m-d H:i:s')));

        return 0;
    }

    protected function resolveOutputPath($filePath, $classroomId)
    {
        if (!empty($filePath)) {
            return $filePath;
        }

        return sprintf('classroom_%d_learn_time_%s.xls', $classroomId, date('Ymd_His'));
    }

    protected function createExporter()
    {
        return new ClassroomTodayLearnTimeExporter($this->getBiz());
    }

    /**
     * @return ClassroomService
     */
    protected function getClassroomService()
    {
        return $this->createService('Classroom:ClassroomService');
    }
}
